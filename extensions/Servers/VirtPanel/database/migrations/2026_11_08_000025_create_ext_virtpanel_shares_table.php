<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Shared access: an owner invites another user to one of their VPS with a
     * separate permission tick per feature.
     */
    public function up(): void
    {
        if (Schema::hasTable('ext_virtpanel_shares') || !Schema::hasTable('ext_virtpanel_servers')) {
            return;
        }

        Schema::create('ext_virtpanel_shares', function (Blueprint $table) {
            $table->id();
            $table->foreignId('server_id')->constrained('ext_virtpanel_servers')->cascadeOnDelete();
            $table->unsignedBigInteger('service_id')->index();
            // The owner at invite time. If the service changes hands, old shares stop working.
            $table->unsignedBigInteger('owner_user_id')->index();
            $table->unsignedBigInteger('user_id')->nullable()->index();
            $table->string('email', 190);
            $table->string('token_hash', 64)->nullable()->unique();
            $table->json('permissions');
            $table->string('status', 10)->default('pending'); // pending | active
            $table->timestamp('expires_at')->nullable();
            $table->timestamp('accepted_at')->nullable();
            $table->timestamps();

            $table->unique(['server_id', 'email']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ext_virtpanel_shares');
    }
};
