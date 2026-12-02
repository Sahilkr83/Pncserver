<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Outbound traffic protection: its own over-limit counter on the server and the
     * direction (in / out) of each recorded event.
     */
    public function up(): void
    {
        if (Schema::hasTable('ext_virtpanel_servers') && !Schema::hasColumn('ext_virtpanel_servers', 'ddos_out_over_count')) {
            Schema::table('ext_virtpanel_servers', function (Blueprint $table) {
                $table->unsignedSmallInteger('ddos_out_over_count')->default(0);
            });
        }

        if (Schema::hasTable('ext_virtpanel_ddos_events') && !Schema::hasColumn('ext_virtpanel_ddos_events', 'direction')) {
            Schema::table('ext_virtpanel_ddos_events', function (Blueprint $table) {
                $table->string('direction', 3)->default('in');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('ext_virtpanel_servers') && Schema::hasColumn('ext_virtpanel_servers', 'ddos_out_over_count')) {
            Schema::table('ext_virtpanel_servers', function (Blueprint $table) {
                $table->dropColumn('ddos_out_over_count');
            });
        }

        if (Schema::hasTable('ext_virtpanel_ddos_events') && Schema::hasColumn('ext_virtpanel_ddos_events', 'direction')) {
            Schema::table('ext_virtpanel_ddos_events', function (Blueprint $table) {
                $table->dropColumn('direction');
            });
        }
    }
};
