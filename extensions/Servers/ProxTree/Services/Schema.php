<?php

namespace Paymenter\Extensions\Servers\ProxTree\Services;

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schema as DbSchema;
use Throwable;

/**
 * Runs this addon's own migrations (additive, idempotent) and tells callers
 * whether the 1.7 tables exist so every 1.7 feature can degrade safely.
 */
final class Schema
{
    private static ?bool $ready = null;

    public static function ready(): bool
    {
        if (self::$ready === true) {
            return true;
        }

        try {
            return self::$ready = DbSchema::hasTable('proxtree_audit_logs')
                && DbSchema::hasTable('proxtree_node_checks')
                && DbSchema::hasTable('proxtree_api_errors');
        } catch (Throwable $e) {
            return false;
        }
    }

    /**
     * @return bool true when the tables exist afterwards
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

        self::$ready = null;

        return self::ready();
    }
}
