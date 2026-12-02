<?php

namespace Paymenter\Extensions\Others\ControlX\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Paymenter\Extensions\Others\ControlX\Models\MonitoredVps;
use Paymenter\Extensions\Others\ControlX\Models\VpsMetric;
use Paymenter\Extensions\Others\ControlX\Support\Settings;

class MetricsService
{
    private const MAX = 1_125_899_906_842_624; // 1 PiB, sanity limit for byte values

    public function rules(): array
    {
        return [
            'collected_at' => 'required|integer|min:1700000000|max:4102444800',
            'cpu_percent' => 'required|numeric|min:0|max:100',
            'cpu_cores' => 'required|integer|min:1|max:4096',
            'ram_used_bytes' => 'required|integer|min:0|max:' . self::MAX,
            'ram_total_bytes' => 'required|integer|min:1|max:' . self::MAX,
            'disk_used_bytes' => 'nullable|integer|min:0|max:' . self::MAX . '|required_with:disk_total_bytes',
            'disk_total_bytes' => 'nullable|integer|min:1|max:' . self::MAX . '|required_with:disk_used_bytes',
            'disk_type' => 'nullable|string|in:SSD,NVMe,Unknown',
            'net_rx_bytes' => 'required|integer|min:0',
            'net_tx_bytes' => 'required|integer|min:0',
            'net_interfaces' => 'nullable|array|max:32',
            'net_interfaces.*' => ['string', 'max:32', 'regex:/^[A-Za-z0-9._:@-]+$/'],
            'uptime_seconds' => 'required|integer|min:0|max:3153600000',
            'agent_version' => ['required', 'string', 'regex:/^[0-9A-Za-z.+-]{1,32}$/'],
            'boot_id' => ['nullable', 'string', 'max:64', 'regex:/^[0-9A-Za-z-]+$/'],
        ];
    }

    /**
     * Validate and store one sample.
     *
     * @return array{ok:bool,status:int,body:array}
     */
    public function ingest(MonitoredVps $vps, array $input): array
    {
        $validator = Validator::make($input, $this->rules());
        if ($validator->fails()) {
            return ['ok' => false, 'status' => 422, 'body' => ['error' => 'invalid_payload', 'fields' => array_keys($validator->errors()->toArray())]];
        }
        $d = $validator->validated();

        if ($d['ram_used_bytes'] > $d['ram_total_bytes'] * 1.01
            || (isset($d['disk_used_bytes']) && $d['disk_used_bytes'] > $d['disk_total_bytes'] * 1.01)) {
            return ['ok' => false, 'status' => 422, 'body' => ['error' => 'invalid_payload', 'fields' => ['used_exceeds_total']]];
        }

        $now = time();
        if ($d['collected_at'] < $now - 600 || $d['collected_at'] > $now + 60) {
            return ['ok' => false, 'status' => 422, 'body' => ['error' => 'timestamp_out_of_range', 'server_time' => $now]];
        }

        $ifaceKey = ThroughputCalculator::ifaceKey($d['net_interfaces'] ?? []);

        return DB::transaction(function () use ($vps, $d, $ifaceKey) {
            // Serialize samples of one VPS so the previous counters are always the true previous sample.
            $row = MonitoredVps::whereKey($vps->id)->lockForUpdate()->first();
            if (! $row || $row->status !== MonitoredVps::STATUS_ACTIVE) {
                return ['ok' => false, 'status' => 401, 'body' => ['error' => 'revoked']];
            }

            if ($row->last_sample_ts !== null && $d['collected_at'] <= $row->last_sample_ts) {
                // Duplicate or older than what we already have: harmless, nothing to store.
                return ['ok' => true, 'status' => 202, 'body' => ['ok' => true, 'ignored' => true]];
            }

            $prev = $row->last_sample_ts === null ? null : [
                'ts' => (int) $row->last_sample_ts,
                'rx' => (int) $row->last_rx_bytes,
                'tx' => (int) $row->last_tx_bytes,
                'iface' => (string) $row->last_iface_key,
                'uptime' => (int) $row->last_uptime,
            ];
            $speed = ThroughputCalculator::compute($prev, [
                'ts' => $d['collected_at'],
                'rx' => $d['net_rx_bytes'],
                'tx' => $d['net_tx_bytes'],
                'iface' => $ifaceKey,
                'uptime' => $d['uptime_seconds'],
            ]);

            VpsMetric::create([
                'vps_id' => $row->id,
                'ts' => $d['collected_at'],
                'cpu_percent' => round($d['cpu_percent'], 2),
                'cpu_cores' => $d['cpu_cores'],
                'ram_used' => $d['ram_used_bytes'],
                'ram_total' => $d['ram_total_bytes'],
                'disk_used' => $d['disk_used_bytes'] ?? null,
                'disk_total' => $d['disk_total_bytes'] ?? null,
                'rx_bytes' => $d['net_rx_bytes'],
                'tx_bytes' => $d['net_tx_bytes'],
                'rx_bps' => $speed['rx_bps'],
                'tx_bps' => $speed['tx_bps'],
                'uptime' => $d['uptime_seconds'],
            ]);

            $latest = $row->latest ?? [];
            $latest = array_merge($latest, [
                'collected_at' => $d['collected_at'],
                'cpu_percent' => round($d['cpu_percent'], 2),
                'cpu_cores' => $d['cpu_cores'],
                'ram_used' => $d['ram_used_bytes'],
                'ram_total' => $d['ram_total_bytes'],
                'rx_bytes' => $d['net_rx_bytes'],
                'tx_bytes' => $d['net_tx_bytes'],
                'rx_bps' => $speed['rx_bps'],
                'tx_bps' => $speed['tx_bps'],
                'uptime' => $d['uptime_seconds'],
            ]);
            if (isset($d['disk_used_bytes'])) {
                // Disk is only sent every ~60 s: keep the last known value in between.
                $latest['disk_used'] = $d['disk_used_bytes'];
                $latest['disk_total'] = $d['disk_total_bytes'];
            }

            $rebooted = $row->boot_id !== null && isset($d['boot_id']) && $d['boot_id'] !== $row->boot_id;

            $row->forceFill([
                'last_sample_ts' => $d['collected_at'],
                'last_rx_bytes' => $d['net_rx_bytes'],
                'last_tx_bytes' => $d['net_tx_bytes'],
                'last_uptime' => $d['uptime_seconds'],
                'last_iface_key' => $ifaceKey,
                'boot_id' => $d['boot_id'] ?? $row->boot_id,
                'agent_version' => $d['agent_version'],
                'disk_type' => $d['disk_type'] ?? $row->disk_type,
                'last_heartbeat_at' => now(),
                'latest' => $latest,
            ])->save();

            if ($rebooted) {
                app(CommandService::class)->confirmRebootObserved($row);
            }

            return ['ok' => true, 'status' => 202, 'body' => ['ok' => true]];
        });
    }

    /** Heartbeat: liveness plus basic facts. Returns the intervals the agent should use. */
    public function heartbeat(MonitoredVps $vps, array $input): array
    {
        $v = Validator::make($input, [
            'agent_version' => ['nullable', 'string', 'regex:/^[0-9A-Za-z.+-]{1,32}$/'],
            'hostname' => 'nullable|string|max:255',
            'os' => 'nullable|string|max:120',
            'boot_id' => ['nullable', 'string', 'max:64', 'regex:/^[0-9A-Za-z-]+$/'],
            'uptime_seconds' => 'nullable|integer|min:0|max:3153600000',
        ]);
        $d = $v->fails() ? [] : $v->validated();

        $update = ['last_heartbeat_at' => now()];
        foreach (['agent_version', 'hostname', 'os'] as $field) {
            if (! empty($d[$field])) {
                $update[$field] = $d[$field];
            }
        }

        $rebooted = false;
        if (! empty($d['boot_id'])) {
            $rebooted = $vps->boot_id !== null && $vps->boot_id !== $d['boot_id'];
            $update['boot_id'] = $d['boot_id'];
        }

        $vps->forceFill($update)->save();

        if ($rebooted) {
            app(CommandService::class)->confirmRebootObserved($vps);
        }

        return ['ok' => true, 'server_time' => time(), 'config' => Settings::agentConfig()];
    }
}
