<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Extra bandwidth an admin adds to one server (bought by the customer), on top of its normal monthly limit.
 * Also: the old "suspend" traffic action becomes "review".
 */
return new class extends Migration
{
    private const TABLE = 'ext_virtpanel_servers';

    public function up(): void
    {
        if (!Schema::hasTable(self::TABLE)) {
            return;
        }

        Schema::table(self::TABLE, function (Blueprint $table) {
            if (!Schema::hasColumn(self::TABLE, 'traffic_extra_gb')) {
                $table->unsignedInteger('traffic_extra_gb')->default(0);
            }
            if (!Schema::hasColumn(self::TABLE, 'traffic_extra_permanent')) {
                $table->boolean('traffic_extra_permanent')->default(false);
            }
        });

        if (Schema::hasTable('ext_virtpanel_settings')) {
            DB::table('ext_virtpanel_settings')
                ->where('key', 'traffic_default_action')
                ->where('value', 'suspend')
                ->update(['value' => 'review']);
        }
    }

    public function down(): void
    {
        if (!Schema::hasTable(self::TABLE)) {
            return;
        }

        Schema::table(self::TABLE, function (Blueprint $table) {
            foreach (['traffic_extra_gb', 'traffic_extra_permanent'] as $column) {
                if (Schema::hasColumn(self::TABLE, $column)) {
                    $table->dropColumn($column);
                }
            }
        });
    }
};
