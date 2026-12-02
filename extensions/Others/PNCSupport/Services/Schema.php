<?php

namespace Paymenter\Extensions\Others\PNCSupport\Services;

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schema as DbSchema;
use Throwable;

final class Schema
{
    private static bool $known = false;

    public static function ready(): bool
    {
        if (self::$known) {
            return true;
        }

        try {
            return self::$known = DbSchema::hasTable('pncsupport_tickets')
                && DbSchema::hasTable('pncsupport_departments')
                && DbSchema::hasTable('pncsupport_reads')
                && DbSchema::hasTable('pncsupport_ratings');
        } catch (Throwable $e) {
            return false;
        }
    }

    /**
     * Runs this extension's own migrations only (idempotent).
     */
    public static function migrate(): bool
    {
        try {
            Artisan::call('migrate', [
                '--path' => dirname(__DIR__) . '/database/migrations',
                '--realpath' => true,
                '--force' => true,
            ]);
        } catch (Throwable $e) {
            report($e);
        }

        return self::ready();
    }
}
