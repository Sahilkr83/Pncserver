<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Console relay: PVE authenticates the `vncwebsocket` handshake itself and
     * the vncticket alone is not a credential — the handshake must carry
     * `Authorization: PVEAPIToken=…` (or a matching PVEAuthCookie), neither of
     * which a browser can set. Point this at a reverse-proxy prefix that adds
     * that header upstream (see README → Console relay) and the console works
     * from any customer browser.
     */
    public function up(): void
    {
        if (!Schema::hasTable('ext_virtpanel_clusters') || Schema::hasColumn('ext_virtpanel_clusters', 'console_relay_url')) {
            return;
        }

        Schema::table('ext_virtpanel_clusters', function (Blueprint $table) {
            $table->string('console_relay_url')->nullable()->after('console_enabled');
        });
    }

    public function down(): void
    {
        if (!Schema::hasTable('ext_virtpanel_clusters') || !Schema::hasColumn('ext_virtpanel_clusters', 'console_relay_url')) {
            return;
        }

        Schema::table('ext_virtpanel_clusters', function (Blueprint $table) {
            $table->dropColumn('console_relay_url');
        });
    }
};
