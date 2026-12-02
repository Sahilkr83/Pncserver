<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * 2.5.0 — traffic accounting, DDoS auto-protect and alert state live on the
     * managed-server row so the per-minute monitor never needs extra lookups.
     */
    public function up(): void
    {
        if (!Schema::hasTable('ext_virtpanel_servers')) {
            return;
        }

        Schema::table('ext_virtpanel_servers', function (Blueprint $table) {
            $has = fn (string $column) => Schema::hasColumn('ext_virtpanel_servers', $column);

            // Traffic accounting
            if (!$has('traffic_cycle_start')) {
                $table->timestamp('traffic_cycle_start')->nullable();
            }
            if (!$has('traffic_in_bytes')) {
                $table->unsignedBigInteger('traffic_in_bytes')->default(0);
            }
            if (!$has('traffic_out_bytes')) {
                $table->unsignedBigInteger('traffic_out_bytes')->default(0);
            }
            if (!$has('last_netin')) {
                $table->unsignedBigInteger('last_netin')->nullable();
            }
            if (!$has('last_netout')) {
                $table->unsignedBigInteger('last_netout')->nullable();
            }
            if (!$has('last_polled_at')) {
                $table->timestamp('last_polled_at')->nullable();
            }
            if (!$has('traffic_state')) {
                $table->string('traffic_state', 20)->default('ok');
            }
            if (!$has('traffic_limit_override_gb')) {
                // null = follow product/global limit, 0 = unlimited, >0 = fixed limit in GB
                $table->unsignedInteger('traffic_limit_override_gb')->nullable();
            }

            // DDoS auto-protect
            if (!$has('ddos_state')) {
                $table->string('ddos_state', 20)->nullable();
            }
            if (!$has('ddos_until')) {
                $table->timestamp('ddos_until')->nullable();
            }
            if (!$has('ddos_strikes')) {
                $table->unsignedTinyInteger('ddos_strikes')->default(0);
            }
            if (!$has('ddos_last_at')) {
                $table->timestamp('ddos_last_at')->nullable();
            }
            if (!$has('ddos_over_count')) {
                $table->unsignedSmallInteger('ddos_over_count')->default(0);
            }
            if (!$has('ddos_whitelisted')) {
                $table->boolean('ddos_whitelisted')->default(false);
            }

            // Alerts + misc monitor state (cooldowns, counters, expected power state)
            if (!$has('alert_settings')) {
                $table->json('alert_settings')->nullable();
            }
            if (!$has('monitor_meta')) {
                $table->json('monitor_meta')->nullable();
            }
        });
    }

    public function down(): void
    {
        if (!Schema::hasTable('ext_virtpanel_servers')) {
            return;
        }

        Schema::table('ext_virtpanel_servers', function (Blueprint $table) {
            foreach ([
                'traffic_cycle_start', 'traffic_in_bytes', 'traffic_out_bytes', 'last_netin', 'last_netout',
                'last_polled_at', 'traffic_state', 'traffic_limit_override_gb', 'ddos_state', 'ddos_until',
                'ddos_strikes', 'ddos_last_at', 'ddos_over_count', 'ddos_whitelisted', 'alert_settings', 'monitor_meta',
            ] as $column) {
                if (Schema::hasColumn('ext_virtpanel_servers', $column)) {
                    $table->dropColumn($column);
                }
            }
        });
    }
};
