<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('ext_virtpanel_servers', function (Blueprint $table) {
            $table->unsignedInteger('stock_cores')->nullable()->after('ips');
            $table->unsignedBigInteger('stock_memory')->nullable()->after('stock_cores');
            $table->unsignedBigInteger('stock_disk')->nullable()->after('stock_memory');
        });
    }

    public function down(): void
    {
        Schema::table('ext_virtpanel_servers', function (Blueprint $table) {
            $table->dropColumn(['stock_cores', 'stock_memory', 'stock_disk']);
        });
    }
};
