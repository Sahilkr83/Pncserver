<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Admin-chosen fallback disk storages (priority order) used when the default storage is full.
 */
return new class extends Migration
{
    private const TABLE = 'ext_virtpanel_clusters';

    public function up(): void
    {
        if (Schema::hasTable(self::TABLE) && !Schema::hasColumn(self::TABLE, 'fallback_storages')) {
            Schema::table(self::TABLE, function (Blueprint $table) {
                $table->json('fallback_storages')->nullable();
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable(self::TABLE) && Schema::hasColumn(self::TABLE, 'fallback_storages')) {
            Schema::table(self::TABLE, fn (Blueprint $table) => $table->dropColumn('fallback_storages'));
        }
    }
};
