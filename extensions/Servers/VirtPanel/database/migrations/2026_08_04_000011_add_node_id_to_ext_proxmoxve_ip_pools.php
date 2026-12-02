<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Paymenter\Extensions\Servers\VirtPanel\Models\Node;

return new class extends Migration
{
    /**
     * Optionally restrict an IP pool to a single node (null = any node in the cluster).
     */
    public function up(): void
    {
        if (!Schema::hasTable('ext_virtpanel_ip_pools') || Schema::hasColumn('ext_virtpanel_ip_pools', 'node_id')) {
            return;
        }

        Schema::table('ext_virtpanel_ip_pools', function (Blueprint $table) {
            $table->foreignIdFor(Node::class, 'node_id')->nullable()->after('cluster_id')->constrained()->nullOnDelete();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        if (!Schema::hasTable('ext_virtpanel_ip_pools') || !Schema::hasColumn('ext_virtpanel_ip_pools', 'node_id')) {
            return;
        }

        Schema::table('ext_virtpanel_ip_pools', function (Blueprint $table) {
            $table->dropConstrainedForeignId('node_id');
        });
    }
};
