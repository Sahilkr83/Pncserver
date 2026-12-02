<?php

namespace Paymenter\Extensions\Others\ControlX\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Paymenter\Extensions\Others\ControlX\Models\AuditLog;
use Paymenter\Extensions\Others\ControlX\Models\MonitoredVps;
use Paymenter\Extensions\Others\ControlX\Models\VpsCommand;
use Paymenter\Extensions\Others\ControlX\Support\Settings;

class PairingService
{
    /**
     * Create a short-lived, single-use pairing token bound to this registration.
     * Only the SHA-256 hash is stored; the plain token is returned once.
     */
    public function issue(MonitoredVps $vps, $admin = null): string
    {
        $token = 'cxp_' . Str::random(40);

        $vps->forceFill([
            'pairing_token_hash' => hash('sha256', $token),
            'pairing_expires_at' => now()->addMinutes(Settings::pairingTtlMinutes()),
            'pairing_used_at' => null,
        ])->save();

        AuditLog::record('pairing_token_issued', $vps, [
            'expires_at' => $vps->pairing_expires_at->toIso8601String(),
        ], $admin);

        return $token;
    }

    /**
     * Exchange a valid pairing token for a per-agent credential.
     *
     * @return array{vps:MonitoredVps,credential:string}|null  null for unknown, expired, reused or revoked tokens
     */
    public function redeem(string $token, array $info, ?string $ip): ?array
    {
        $hash = hash('sha256', $token);

        $result = DB::transaction(function () use ($hash, $info, $ip) {
            $vps = MonitoredVps::where('pairing_token_hash', $hash)->lockForUpdate()->first();

            if (! $vps) {
                return ['fail' => 'unknown_token', 'vps' => null];
            }
            if ($vps->pairing_used_at !== null) {
                return ['fail' => 'token_reused', 'vps' => $vps];
            }
            if ($vps->pairing_expires_at === null || $vps->pairing_expires_at->isPast()) {
                return ['fail' => 'token_expired', 'vps' => $vps];
            }

            $secret = Str::random(48);

            $vps->forceFill([
                'credential_hash' => hash('sha256', $secret),
                'pairing_used_at' => now(),
                'status' => MonitoredVps::STATUS_ACTIVE,
                'registered_at' => $vps->registered_at ?? now(),
                'revoked_at' => null,
                'hostname' => $info['hostname'] ?? $vps->hostname,
                'os' => $info['os'] ?? $vps->os,
                'arch' => $info['arch'] ?? $vps->arch,
                'agent_version' => $info['agent_version'] ?? $vps->agent_version,
                'ip_address' => $ip,
                'last_heartbeat_at' => now(),
                // A fresh registration starts a new measurement series.
                'last_sample_ts' => null,
                'last_rx_bytes' => null,
                'last_tx_bytes' => null,
                'last_uptime' => null,
                'last_iface_key' => null,
                'boot_id' => null,
                'latest' => null,
            ])->save();

            // Anything queued for the previous agent instance must not reach the new one.
            VpsCommand::where('vps_id', $vps->id)
                ->whereIn('status', [VpsCommand::STATUS_PENDING, VpsCommand::STATUS_DISPATCHED, VpsCommand::STATUS_RUNNING])
                ->update([
                    'status' => VpsCommand::STATUS_FAILED,
                    'result' => 'Cancelled: agent was re-registered',
                    'completed_at' => now(),
                ]);

            return ['fail' => null, 'vps' => $vps, 'credential' => $vps->id . '.' . $secret];
        });

        if ($result['fail'] !== null) {
            AuditLog::record('pairing_rejected', $result['vps'], ['reason' => $result['fail']], null, $ip);

            return null;
        }

        AuditLog::record('agent_paired', $result['vps'], [
            'hostname' => $info['hostname'] ?? null,
            'os' => $info['os'] ?? null,
            'agent_version' => $info['agent_version'] ?? null,
        ], null, $ip);

        return ['vps' => $result['vps'], 'credential' => $result['credential']];
    }

    /** Revoke the agent credential and any outstanding pairing token. */
    public function revoke(MonitoredVps $vps, $admin = null): void
    {
        $vps->forceFill([
            'status' => MonitoredVps::STATUS_REVOKED,
            'revoked_at' => now(),
            'pairing_token_hash' => null,
            'pairing_expires_at' => null,
        ])->save();

        VpsCommand::where('vps_id', $vps->id)
            ->whereIn('status', [VpsCommand::STATUS_PENDING, VpsCommand::STATUS_DISPATCHED, VpsCommand::STATUS_RUNNING])
            ->update([
                'status' => VpsCommand::STATUS_FAILED,
                'result' => 'Cancelled: credentials revoked',
                'completed_at' => now(),
            ]);

        AuditLog::record('credentials_revoked', $vps, [], $admin);
    }
}
