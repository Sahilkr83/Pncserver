<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Paymenter\Extensions\Servers\VirtPanel\Models\Cluster;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        if (Schema::hasTable('ext_virtpanel_nodes')) {
            return;
        }

        Schema::create('ext_virtpanel_nodes', function (Blueprint $table) {
            $table->id();
            $table->foreignIdFor(Cluster::class)->constrained()->cascadeOnDelete();
            $table->string('name');
            $table->string('status')->default('unknown');
            $table->unsignedBigInteger('maxcpu')->default(0);
            $table->unsignedBigInteger('maxmem')->default(0);
            $table->unsignedBigInteger('maxdisk')->default(0);
            $table->json('storage')->nullable();
            $table->unsignedInteger('vm_count')->default(0);
            $table->boolean('enabled')->default(true);
            $table->timestamp('last_synced_at')->nullable();
            $table->timestamps();

            $table->unique(['cluster_id', 'name']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('ext_virtpanel_nodes');
    }
};
