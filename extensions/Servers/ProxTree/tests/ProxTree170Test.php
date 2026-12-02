<?php

// NOT EXECUTED in the build sandbox (no PHP available). Run inside a Paymenter checkout:
//   php artisan test extensions/Servers/ProxTree/tests
// Pure-logic tests for the 1.7.0 services; they need the Laravel app only for Str::.

namespace Paymenter\Extensions\Servers\ProxTree\Tests;

use Paymenter\Extensions\Servers\ProxTree\Services\AuditLog;
use Paymenter\Extensions\Servers\ProxTree\Services\IpImport;
use Paymenter\Extensions\Servers\ProxTree\Services\IpRange;
use Paymenter\Extensions\Servers\ProxTree\Services\NodeHealth;
use Tests\TestCase;

class ProxTree170Test extends TestCase
{
    public function test_node_needs_threshold_consecutive_failures_to_go_offline(): void
    {
        $this->assertSame(['state' => 'degraded', 'failures' => 1], NodeHealth::evaluate('offline', 0, 3));
        $this->assertSame(['state' => 'degraded', 'failures' => 2], NodeHealth::evaluate('offline', 1, 3));
        $this->assertSame(['state' => 'offline', 'failures' => 3], NodeHealth::evaluate('offline', 2, 3));
        $this->assertSame(['state' => 'online', 'failures' => 0], NodeHealth::evaluate('online', 5, 3));
    }

    public function test_import_validation_flags_invalid_duplicate_and_existing(): void
    {
        $text = "address,label\n10.0.0.1\n10.0.0.1\n10.0.0.2\nnot-an-ip\n2001:db8::1\n2001:0db8:0:0:0:0:0:1\n";
        $rows = IpImport::validate(IpImport::parse($text)['rows'], ['10.0.0.2']);
        $status = array_column($rows, 'status', 'line');

        $this->assertSame('ok', $status[2]);
        $this->assertSame('duplicate', $status[3]);
        $this->assertSame('conflict', $status[4]);
        $this->assertSame('invalid', $status[5]);
        $this->assertSame('ok', $status[6]);
        $this->assertSame('duplicate', $status[7]); // same IPv6 in a different notation
    }

    public function test_csv_report_defuses_formulas(): void
    {
        $csv = IpImport::failureReport([['line' => 1, 'address' => '=cmd', 'status' => 'invalid', 'message' => 'x']]);
        $this->assertStringContainsString("'=cmd", $csv);
    }

    public function test_audit_redaction(): void
    {
        $out = AuditLog::redact(['api_token' => 'abc', 'nested' => ['password' => 'p', 'ip' => '1.2.3.4']]);
        $this->assertSame('[redacted]', $out['api_token']);
        $this->assertSame('[redacted]', $out['nested']['password']);
        $this->assertSame('1.2.3.4', $out['nested']['ip']);
    }

    public function test_ip_range_expands_first_to_last(): void
    {
        $full = IpRange::expand('203.0.113.10-203.0.113.13');
        $this->assertTrue($full['ok']);
        $this->assertSame(['203.0.113.10', '203.0.113.11', '203.0.113.12', '203.0.113.13'], $full['addresses']);

        $short = IpRange::expand('203.0.113.10 - 12');
        $this->assertSame(['203.0.113.10', '203.0.113.11', '203.0.113.12'], $short['addresses']);

        $this->assertFalse(IpRange::expand('203.0.113.50-203.0.113.10')['ok']);
        $this->assertFalse(IpRange::expand('10.0.0.0-10.0.10.0')['ok']); // > 1024
        $this->assertFalse(IpRange::looksLikeRange('203.0.113.0/29'));
        $this->assertTrue(IpRange::looksLikeRange('203.0.113.1 to 203.0.113.5'));
    }

    public function test_import_parses_range_line(): void
    {
        $rows = IpImport::parse("10.0.0.1-10.0.0.3,mylabel\n10.0.0.9\n")['rows'];
        $this->assertSame(['10.0.0.1', '10.0.0.2', '10.0.0.3', '10.0.0.9'], array_column($rows, 'address'));
        $this->assertSame('mylabel', $rows[2]['label']);
    }
}
