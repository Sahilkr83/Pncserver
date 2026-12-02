<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('ext_virtpanel_nodes', function (Blueprint $table) {
            $table->boolean('stock_enabled')->default(false)->after('enabled');
            $table->unsignedInteger('stock_max_vms')->nullable()->after('stock_enabled');
            $table->unsignedBigInteger('stock_max_memory_mib')->nullable()->after('stock_max_vms');
            $table->unsignedBigInteger('stock_max_disk_gb')->nullable()->after('stock_max_memory_mib');
            $table->unsignedInteger('stock_max_cpu_cores')->nullable()->after('stock_max_disk_gb');
        });
    }

    public function down(): void
    {
        Schema::table('ext_virtpanel_nodes', function (Blueprint $table) {
            $table->dropColumn([
                'stock_enabled',
                'stock_max_vms',
                'stock_max_memory_mib',
                'stock_max_disk_gb',
                'stock_max_cpu_cores',
            ]);
        });
    }
};
