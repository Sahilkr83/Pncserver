<?php

namespace Paymenter\Extensions\Servers\ProxTree\Services;

/**
 * Expands "first-last" IPv4 ranges into single addresses.
 *
 * Accepted forms (spaces around the separator are optional):
 *   203.0.113.10-203.0.113.50      full first and last address
 *   203.0.113.10 - 203.0.113.50
 *   203.0.113.10 to 203.0.113.50
 *   203.0.113.10-50                shorthand: only the last octet of the end
 *
 * IPv6 ranges are refused on purpose (far too many addresses); use a CIDR block.
 */
final class IpRange
{
    /** Hard cap so a typo cannot queue tens of thousands of control-plane calls. */
    public const MAX_ADDRESSES = 1024;

    /**
     * Does the input look like a range (as opposed to a single address or CIDR)?
     */
    public static function looksLikeRange(string $input): bool
    {
        $input = trim($input);

        return !str_contains($input, '/') && self::split($input) !== null;
    }

    /**
     * @return array{ok: bool, addresses: list<string>, error: string}
     */
    public static function expand(string $input, int $max = self::MAX_ADDRESSES): array
    {
        $parts = self::split(trim($input));
        if ($parts === null) {
            return self::fail('Not a valid range. Use first-last, e.g. 203.0.113.10-203.0.113.50.');
        }

        [$first, $last] = $parts;

        if (str_contains($first, ':') || str_contains($last, ':')) {
            return self::fail('IPv6 ranges are not supported; use a CIDR block instead.');
        }

        // Shorthand: "203.0.113.10-50" -> last = 203.0.113.50
        if (preg_match('/^\d{1,3}$/', $last) === 1) {
            $octets = explode('.', $first);
            if (count($octets) !== 4) {
                return self::fail('Start of the range is not a valid IPv4 address.');
            }
            $octets[3] = $last;
            $last = implode('.', $octets);
        }

        if (filter_var($first, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4) === false) {
            return self::fail('Start of the range is not a valid IPv4 address.');
        }
        if (filter_var($last, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4) === false) {
            return self::fail('End of the range is not a valid IPv4 address.');
        }

        $start = (int) sprintf('%u', ip2long($first));
        $end = (int) sprintf('%u', ip2long($last));

        if ($start > $end) {
            return self::fail('The first IP must be lower than the last IP.');
        }

        $count = $end - $start + 1;
        if ($count > $max) {
            return self::fail("Range has {$count} addresses; the maximum per range is {$max}. Split it or use a CIDR block.");
        }

        $addresses = [];
        for ($n = $start; $n <= $end; $n++) {
            $addresses[] = long2ip($n);
        }

        return ['ok' => true, 'addresses' => $addresses, 'error' => ''];
    }

    /**
     * Compact "A - B" / "A to B" into "A-B" at the start of an import line so the
     * comma/space column splitter keeps the range in one column.
     */
    public static function compactLeadingRange(string $line): string
    {
        return (string) preg_replace(
            '/^(\d{1,3}(?:\.\d{1,3}){3})\s*(?:-|–|\bto\b)\s*(\d{1,3}(?:\.\d{1,3}){0,3})(?=[\s,;]|$)/i',
            '$1-$2',
            $line
        );
    }

    /**
     * @return array{0: string, 1: string}|null
     */
    private static function split(string $input): ?array
    {
        if ($input === '') {
            return null;
        }

        if (preg_match('/^([0-9a-f:.]+)\s*(?:-|–|\bto\b)\s*([0-9a-f:.]+)$/i', $input, $m) !== 1) {
            return null;
        }

        return [$m[1], $m[2]];
    }

    /**
     * @return array{ok: bool, addresses: list<string>, error: string}
     */
    private static function fail(string $message): array
    {
        return ['ok' => false, 'addresses' => [], 'error' => $message];
    }
}
