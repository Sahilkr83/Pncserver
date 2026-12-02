<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('controlx_access')) {
            Schema::create('controlx_access', function (Blueprint $table) {
                $table->id();
                $table->foreignId('vps_id')->constrained('controlx_vps')->cascadeOnDelete();
                $table->unsignedBigInteger('user_id');
                $table->boolean('can_restart')->default(false);
                $table->boolean('can_password')->default(false);
                $table->unsignedBigInteger('granted_by')->nullable();
                $table->timestamps();

                $table->unique(['vps_id', 'user_id']);
                $table->index('user_id');
            });
        }

        // Short-lived, encrypted one-time secret for password-change commands (wiped as soon as the agent fetched it).
        if (Schema::hasTable('controlx_commands') && ! Schema::hasColumn('controlx_commands', 'secret')) {
            Schema::table('controlx_commands', function (Blueprint $table) {
                $table->text('secret')->nullable();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('controlx_access');
    }
};
