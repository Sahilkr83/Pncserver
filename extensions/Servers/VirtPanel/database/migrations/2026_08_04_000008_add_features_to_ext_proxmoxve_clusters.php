<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Add the per-cluster client-area feature toggles (B1).
     */
    public function up(): void
    {
        if (!Schema::hasTable('ext_virtpanel_clusters') || Schema::hasColumn('ext_virtpanel_clusters', 'features')) {
            return;
        }

        Schema::table('ext_virtpanel_clusters', function (Blueprint $table) {
            $table->json('features')->nullable()->after('active');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        if (!Schema::hasTable('ext_virtpanel_clusters') || !Schema::hasColumn('ext_virtpanel_clusters', 'features')) {
            return;
        }

        Schema::table('ext_virtpanel_clusters', function (Blueprint $table) {
            $table->dropColumn('features');
        });
    }
};
