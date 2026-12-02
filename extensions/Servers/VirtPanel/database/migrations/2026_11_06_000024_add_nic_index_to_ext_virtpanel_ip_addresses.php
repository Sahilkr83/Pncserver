<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Multiple IPs per VPS: remember which VM NIC (net0, net1, …) carries an
     * address and whether it was added on top of the product's included IPs.
     */
    public function up(): void
    {
        if (!Schema::hasTable('ext_virtpanel_ip_addresses')) {
            return;
        }

        Schema::table('ext_virtpanel_ip_addresses', function (Blueprint $table) {
            if (!Schema::hasColumn('ext_virtpanel_ip_addresses', 'nic_index')) {
                $table->unsignedTinyInteger('nic_index')->nullable();
            }
            if (!Schema::hasColumn('ext_virtpanel_ip_addresses', 'is_extra')) {
                $table->boolean('is_extra')->default(false);
            }
        });
    }

    public function down(): void
    {
        if (!Schema::hasTable('ext_virtpanel_ip_addresses')) {
            return;
        }

        Schema::table('ext_virtpanel_ip_addresses', function (Blueprint $table) {
            foreach (['nic_index', 'is_extra'] as $column) {
                if (Schema::hasColumn('ext_virtpanel_ip_addresses', $column)) {
                    $table->dropColumn($column);
                }
            }
        });
    }
};
