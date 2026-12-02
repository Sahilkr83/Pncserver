<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('kyc_verifications')) {
            Schema::create('kyc_verifications', function (Blueprint $t) {
                $t->id();
                $t->unsignedBigInteger('user_id')->unique();
                $t->string('status', 20)->default('unverified'); // unverified|pending|approved|rejected|waived
                $t->text('reason')->nullable();
                $t->unsignedBigInteger('reviewed_by')->nullable();
                $t->timestamp('submitted_at')->nullable();
                $t->timestamp('reviewed_at')->nullable();
                $t->timestamp('deadline_at')->nullable();
                $t->timestamp('last_reminder_at')->nullable();
                $t->unsignedSmallInteger('reminders_sent')->default(0);
                $t->boolean('deadline_notified')->default(false);
                $t->timestamps();
            });
        }
        if (!Schema::hasTable('kyc_documents')) {
            Schema::create('kyc_documents', function (Blueprint $t) {
                $t->id();
                $t->unsignedBigInteger('verification_id')->index();
                $t->unsignedBigInteger('user_id')->index();
                $t->string('type', 40);
                $t->string('original_name');
                $t->string('path');
                $t->string('mime', 100);
                $t->unsignedBigInteger('size');
                $t->char('sha256', 64);
                $t->timestamps();
            });
        }
        if (!Schema::hasTable('kyc_holds')) {
            Schema::create('kyc_holds', function (Blueprint $t) {
                $t->id();
                $t->unsignedBigInteger('service_id')->unique();
                $t->unsignedBigInteger('user_id')->index();
                $t->string('previous_status', 20)->nullable();
                $t->boolean('send_notification')->default(true);
                $t->string('state', 20)->default('held'); // held|released
                $t->string('release_reason', 20)->nullable(); // verified|waived|bypass
                $t->unsignedBigInteger('released_by')->nullable();
                $t->timestamp('released_at')->nullable();
                $t->timestamps();
            });
        }
        if (!Schema::hasTable('kyc_audit_logs')) {
            Schema::create('kyc_audit_logs', function (Blueprint $t) {
                $t->id();
                $t->unsignedBigInteger('user_id')->nullable()->index(); // subject
                $t->unsignedBigInteger('actor_id')->nullable()->index();
                $t->string('action', 40)->index();
                $t->unsignedBigInteger('document_id')->nullable();
                $t->string('ip', 45)->nullable();
                $t->string('user_agent', 255)->nullable();
                $t->json('meta')->nullable();
                $t->timestamp('created_at')->nullable();
            });
        }
        if (!Schema::hasTable('kyc_meta')) {
            Schema::create('kyc_meta', function (Blueprint $t) {
                $t->string('key')->primary();
                $t->text('value')->nullable();
            });
            DB::table('kyc_meta')->insert(['key' => 'installed_at', 'value' => now()->toDateTimeString()]);
        }
    }

    public function down(): void {}
};
