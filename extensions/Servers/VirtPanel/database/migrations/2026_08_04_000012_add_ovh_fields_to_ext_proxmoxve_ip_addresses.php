<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * OVH virtual MAC + reverse DNS bookkeeping on pool addresses.
     */
    public function up(): void
    {
        if (!Schema::hasTable('ext_virtpanel_ip_addresses')) {
            return;
        }

        Schema::table('ext_virtpanel_ip_addresses', function (Blueprint $table) {
            if (!Schema::hasColumn('ext_virtpanel_ip_addresses', 'mac')) {
                $table->string('mac')->nullable()->after('gateway');
            }
            if (!Schema::hasColumn('ext_virtpanel_ip_addresses', 'rdns')) {
                $table->string('rdns')->nullable()->after('mac');
            }
            if (!Schema::hasColumn('ext_virtpanel_ip_addresses', 'ovh_managed')) {
                $table->boolean('ovh_managed')->default(false)->after('rdns');
            }
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        if (!Schema::hasTable('ext_virtpanel_ip_addresses')) {
            return;
        }

        Schema::table('ext_virtpanel_ip_addresses', function (Blueprint $table) {
            foreach (['mac', 'rdns', 'ovh_managed'] as $column) {
                if (Schema::hasColumn('ext_virtpanel_ip_addresses', $column)) {
                    $table->dropColumn($column);
                }
            }
        });
    }
};
