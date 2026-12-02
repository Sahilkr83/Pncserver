<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ProxTree 2.6.4 — additive only. Display names for nodes, kept in Paymenter
 * (the control plane keeps its own node name). down() drops only this table.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('proxtree_node_names')) {
            Schema::create('proxtree_node_names', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('server_id');
                $table->string('node_id', 80);
                $table->string('display_name', 120);
                $table->timestamp('updated_at')->nullable();
                $table->unique(['server_id', 'node_id']);
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('proxtree_node_names');
    }
};
