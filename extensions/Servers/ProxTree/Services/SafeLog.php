<?php

namespace Paymenter\Extensions\Servers\ProxTree\Services;

use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Logging that can never take a job or a page down.
 *
 * Laravel's file logger throws when the log file is not writable (for example
 * after the container's root-run scheduler creates a log file the queue worker
 * cannot append to). A missing log line must not fail provisioning, stock sync
 * or reconciliation, so every call is best-effort.
 */
final class SafeLog
{
    public static function info(string $message, array $context = []): void
    {
        try {
            Log::info($message, $context);
        } catch (Throwable $e) {
            // nothing we can do; never propagate a logging failure
        }
    }

    public static function warning(string $message, array $context = []): void
    {
        try {
            Log::warning($message, $context);
        } catch (Throwable $e) {
        }
    }

    public static function error(string $message, array $context = []): void
    {
        try {
            Log::error($message, $context);
        } catch (Throwable $e) {
        }
    }
}
