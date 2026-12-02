<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Paymenter\Extensions\Servers\VirtPanel\Models\IpAddress;

/**
 * IP series (IPv4 /24, IPv6 /64) of every address, so IP Storage can list the series separately.
 */
return new class extends Migration
{
    private const TABLE = 'ext_virtpanel_ip_addresses';

    public function up(): void
    {
        if (!Schema::hasTable(self::TABLE)) {
            return;
        }

        if (!Schema::hasColumn(self::TABLE, 'series')) {
            Schema::table(self::TABLE, function (Blueprint $table) {
                $table->string('series', 64)->nullable()->after('address');
                $table->index('series');
            });
        }

        // Fill the existing rows (the model hook only covers new ones).
        DB::table(self::TABLE)->whereNull('series')->orderBy('id')->chunkById(500, function ($rows) {
            foreach ($rows as $row) {
                DB::table(self::TABLE)->where('id', $row->id)->update(['series' => IpAddress::seriesFor((string) $row->address)]);
            }
        });
    }

    public function down(): void
    {
        if (Schema::hasColumn(self::TABLE, 'series')) {
            Schema::table(self::TABLE, function (Blueprint $table) {
                $table->dropIndex(['series']);
                $table->dropColumn('series');
            });
        }
    }
};
