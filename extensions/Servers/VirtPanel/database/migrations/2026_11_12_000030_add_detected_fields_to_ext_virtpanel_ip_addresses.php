<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * "Detect from clusters": remember on which cluster VM an IP was found and the MAC the VM
 * really uses for it (the stored `mac` column is not touched, so both can be compared).
 */
return new class extends Migration
{
    private const TABLE = 'ext_virtpanel_ip_addresses';

    public function up(): void
    {
        if (!Schema::hasTable(self::TABLE)) {
            return;
        }

        Schema::table(self::TABLE, function (Blueprint $table) {
            if (!Schema::hasColumn(self::TABLE, 'detected_cluster_id')) {
                $table->unsignedBigInteger('detected_cluster_id')->nullable();
            }
            if (!Schema::hasColumn(self::TABLE, 'detected_vmid')) {
                $table->unsignedInteger('detected_vmid')->nullable();
            }
            if (!Schema::hasColumn(self::TABLE, 'detected_vm')) {
                $table->string('detected_vm', 191)->nullable();
            }
            if (!Schema::hasColumn(self::TABLE, 'detected_mac')) {
                $table->string('detected_mac', 17)->nullable();
            }
            if (!Schema::hasColumn(self::TABLE, 'detected_at')) {
                $table->timestamp('detected_at')->nullable();
            }
        });
    }

    public function down(): void
    {
        if (!Schema::hasTable(self::TABLE)) {
            return;
        }

        foreach (['detected_cluster_id', 'detected_vmid', 'detected_vm', 'detected_mac', 'detected_at'] as $column) {
            if (Schema::hasColumn(self::TABLE, $column)) {
                Schema::table(self::TABLE, fn (Blueprint $table) => $table->dropColumn($column));
            }
        }
    }
};
