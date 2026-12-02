<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ProxTree 2.6.9 — additive only. Settings of the ProxTree → Settings page, one row per
 * ProxTree server and key. down() drops only this table.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('proxtree_settings')) {
            Schema::create('proxtree_settings', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('server_id');
                $table->string('key', 64);
                $table->text('value')->nullable();
                $table->timestamp('updated_at')->nullable();
                $table->unique(['server_id', 'key']);
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('proxtree_settings');
    }
};
