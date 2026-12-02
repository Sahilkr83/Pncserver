<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('kyc_suspensions')) {
            Schema::create('kyc_suspensions', function (Blueprint $t) {
                $t->id();
                $t->unsignedBigInteger('service_id')->unique();
                $t->unsignedBigInteger('user_id')->index();
                $t->string('previous_status', 20)->nullable();
                $t->string('state', 20)->default('suspended'); // suspended|restored
                $t->timestamp('suspended_at')->nullable();
                $t->timestamp('restored_at')->nullable();
                $t->timestamps();
            });
        }
    }

    public function down(): void {}
};
