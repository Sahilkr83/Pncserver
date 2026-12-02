<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * PNC Support 0.2.0: per-user "last read" marker, used for the unread-reply indicator.
 * Additive only.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('pncsupport_reads')) {
            Schema::create('pncsupport_reads', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('ticket_id');
                $table->unsignedBigInteger('user_id');
                $table->timestamp('read_at');
                $table->unique(['ticket_id', 'user_id']);
                $table->index('user_id');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('pncsupport_reads');
    }
};
