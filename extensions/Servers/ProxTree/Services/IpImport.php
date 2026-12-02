<?php

namespace Paymenter\Extensions\Servers\ProxTree\Services;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use Throwable;

/**
 * Bulk IP import into the ProxTree control plane's IP inventory.
 *
 * IMPORTANT: this only registers addresses with the control plane
 * (POST /v1/nodes/{id}/ips — the same call the IP manager uses). It does NOT
 * configure the address on the server's network interface. An IP that is not
 * present on the host stays unsellable until the host reports it.
 */
final class IpImport
{
    public const MAX_ROWS = 2000;

    public const MAX_BYTES = 1048576; // 1 MiB

    /**
     * Parse CSV / TXT text into candidate rows. One entry per line:
     *   address-or-cidr-or-first-last[,label[,mode[,max_instances]]]   (comma, semicolon, tab or space separated)
     * A header line ("address,...") and blank / # comment lines are ignored.
     *
     * @return array{rows: list<array<string, mixed>>, truncated: bool}
     */
    public static function parse(string $text, string $defaultMode = 'oversell', ?int $defaultMax = null): array
    {
        $lines = preg_split('/\r\n|\r|\n/', $text) ?: [];
        $rows = [];
        $truncated = false;

        foreach ($lines as $i => $line) {
            $line = trim($line, " \t\xEF\xBB\xBF");
            if ($line === '' || str_starts_with($line, '#')) {
                continue;
            }

            $line = IpRange::compactLeadingRange($line);
            $cols = array_map('trim', preg_split('/[,;\t ]+/', $line, 4) ?: []);
            if ($i === 0 || $rows === []) {
                if (in_array(strtolower($cols[0]), ['address', 'ip', 'ip_address', 'cidr'], true)) {
                    continue;
                }
            }

            if (count($rows) >= self::MAX_ROWS) {
                $truncated = true;
                break;
            }

            $mode = strtolower($cols[2] ?? '');
            $max = $cols[3] ?? '';

            // first-last range on one line: expand to one row per address
            if (IpRange::looksLikeRange($cols[0] ?? '')) {
                $range = IpRange::expand($cols[0], self::MAX_ROWS);
                $base = [
                    'line' => $i + 1,
                    'label' => Str::limit(strip_tags($cols[1] ?? ''), 100, ''),
                    'mode' => in_array($mode, ['dedicated', 'oversell'], true) ? $mode : $defaultMode,
                    'max_instances' => ctype_digit($max) && (int) $max > 0 ? (int) $max : $defaultMax,
                    'mode_invalid' => $mode !== '' && !in_array($mode, ['dedicated', 'oversell'], true),
                ];
                if (!$range['ok']) {
                    $rows[] = $base + ['address' => $cols[0], 'range_error' => $range['error']];

                    continue;
                }
                foreach ($range['addresses'] as $address) {
                    if (count($rows) >= self::MAX_ROWS) {
                        $truncated = true;
                        break 2;
                    }
                    $rows[] = $base + ['address' => $address];
                }

                continue;
            }

            $rows[] = [
                'line' => $i + 1,
                'address' => $cols[0] ?? '',
                'label' => Str::limit(strip_tags($cols[1] ?? ''), 100, ''),
                'mode' => in_array($mode, ['dedicated', 'oversell'], true) ? $mode : $defaultMode,
                'max_instances' => ctype_digit($max) && (int) $max > 0 ? (int) $max : $defaultMax,
                'mode_invalid' => $mode !== '' && !in_array($mode, ['dedicated', 'oversell'], true),
            ];
        }

        return ['rows' => $rows, 'truncated' => $truncated];
    }

    /**
     * Classify rows. status: ok | invalid | duplicate | conflict.
     * `$existing` is the list of addresses already registered on ANY node of
     * the control plane (normalized or not).
     *
     * @param  list<array<string, mixed>>  $rows
     * @param  list<string>  $existing
     * @return list<array<string, mixed>>
     */
    public static function validate(array $rows, array $existing): array
    {
        $existingSet = [];
        foreach ($existing as $address) {
            $existingSet[self::normalize((string) $address)] = true;
        }

        $seen = [];
        foreach ($rows as &$row) {
            $address = trim((string) $row['address']);
            $row['status'] = 'ok';
            $row['message'] = '';

            if (!empty($row['range_error'])) {
                $row['status'] = 'invalid';
                $row['message'] = $row['range_error'];

                continue;
            }

            $isCidr = str_contains($address, '/');
            if ($isCidr ? !IpPools::isCidr($address) : filter_var($address, FILTER_VALIDATE_IP) === false) {
                $row['status'] = 'invalid';
                $row['message'] = $isCidr ? 'Not a valid CIDR block.' : 'Not a valid IPv4 / IPv6 address.';

                continue;
            }

            if (!$isCidr && filter_var($address, FILTER_VALIDATE_IP, FILTER_FLAG_NO_RES_RANGE) === false) {
                $row['status'] = 'invalid';
                $row['message'] = 'Reserved / unusable address range.';

                continue;
            }

            if (!empty($row['mode_invalid'])) {
                $row['status'] = 'invalid';
                $row['message'] = 'Mode must be "dedicated" or "oversell".';

                continue;
            }

            $key = $isCidr ? self::normalizeCidr($address) : self::normalize($address);
            $row['normalized'] = $key;

            if (isset($seen[$key])) {
                $row['status'] = 'duplicate';
                $row['message'] = 'Duplicate of line ' . $seen[$key] . ' in this file.';

                continue;
            }
            $seen[$key] = $row['line'];

            if (!$isCidr && isset($existingSet[$key])) {
                $row['status'] = 'conflict';
                $row['message'] = 'Already registered on the control plane.';

                continue;
            }

            if ($isCidr) {
                foreach (array_keys($existingSet) as $existingAddress) {
                    if (IpPools::contains($address, $existingAddress)) {
                        $row['status'] = 'conflict';
                        $row['message'] = 'Block contains an address that is already registered (' . $existingAddress . ').';
                        break;
                    }
                }
            }
        }
        unset($row);

        return $rows;
    }

    /**
     * Submit the rows marked `ok` to one node. Per-node lock prevents two
     * admins importing into the same node at once. A 409 from the control
     * plane is reported as "conflict", never as success.
     *
     * @param  list<array<string, mixed>>  $rows  already validated
     * @return list<array<string, mixed>> rows with final `status` (imported | failed | skipped | …)
     */
    public static function execute(ControlPlaneClient $client, string $nodeId, array $rows): array
    {
        $lock = null;
        try {
            $lock = Cache::lock('proxtree-ipimport-' . md5($nodeId), 600);
            if (!$lock->get()) {
                throw new \RuntimeException('Another import into this node is already running.');
            }
        } catch (\RuntimeException $e) {
            throw $e;
        } catch (Throwable $e) {
            report($e); // cache without locks: continue unlocked
            $lock = null;
        }

        try {
            foreach ($rows as &$row) {
                if (($row['status'] ?? '') !== 'ok') {
                    $row['status'] = $row['status'] ?? 'skipped';

                    continue;
                }

                $address = (string) $row['address'];
                $payload = [
                    str_contains($address, '/') ? 'cidr' : 'address' => $address,
                    'label' => (string) ($row['label'] ?? ''),
                    'mode' => $row['mode'] ?? 'oversell',
                ];
                if (($row['mode'] ?? 'oversell') === 'oversell' && !empty($row['max_instances'])) {
                    $payload['max_instances'] = (int) $row['max_instances'];
                }

                try {
                    $client->addIps($nodeId, $payload);
                    $row['status'] = 'imported';
                } catch (ControlPlaneException $e) {
                    $row['status'] = $e->isConflict() ? 'conflict' : 'failed';
                    $row['message'] = $e->getMessage();
                    if ($e->status === 0) {
                        // Transport failure: stop instead of hammering a dead control plane.
                        $row['status'] = 'failed';
                        break;
                    }
                }
            }
            unset($row);

            // Rows after an aborted run were never sent: say so instead of leaving them "ok".
            foreach ($rows as &$left) {
                if (($left['status'] ?? '') === 'ok') {
                    $left['status'] = 'skipped';
                    $left['message'] = 'Not sent: the import stopped after a control-plane connection failure.';
                }
            }
            unset($left);
        } finally {
            try {
                $lock?->release();
            } catch (Throwable $e) {
            }
        }

        return $rows;
    }

    /**
     * CSV of the rows that were not imported, with the reason per row.
     * Cells starting with = + - @ are prefixed to defuse spreadsheet formula injection.
     *
     * @param  list<array<string, mixed>>  $rows
     */
    public static function failureReport(array $rows): string
    {
        $out = fopen('php://temp', 'r+');
        fputcsv($out, ['line', 'address', 'status', 'message']);
        foreach ($rows as $row) {
            if (($row['status'] ?? '') === 'imported') {
                continue;
            }
            fputcsv($out, array_map([self::class, 'csvSafe'], [
                (string) ($row['line'] ?? ''), (string) ($row['address'] ?? ''), (string) ($row['status'] ?? ''), (string) ($row['message'] ?? ''),
            ]));
        }
        rewind($out);
        $csv = stream_get_contents($out);
        fclose($out);

        return (string) $csv;
    }

    public static function csvSafe(string $cell): string
    {
        return $cell !== '' && in_array($cell[0], ['=', '+', '-', '@', "\t", "\r"], true) ? "'" . $cell : $cell;
    }

    public static function normalize(string $address): string
    {
        $binary = @inet_pton(trim($address));

        return $binary === false ? strtolower(trim($address)) : (string) inet_ntop($binary);
    }

    private static function normalizeCidr(string $cidr): string
    {
        [$network, $prefix] = explode('/', $cidr, 2);

        return self::normalize($network) . '/' . (int) $prefix;
    }
}
