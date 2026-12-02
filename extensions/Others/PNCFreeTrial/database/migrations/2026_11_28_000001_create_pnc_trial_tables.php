<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('pnc_trial_settings')) {
            Schema::create('pnc_trial_settings', function (Blueprint $t) {
                $t->id();
                $t->string('key')->unique();
                $t->text('value')->nullable();
                $t->timestamps();
            });
        }

        if (!Schema::hasTable('pnc_trial_products')) {
            Schema::create('pnc_trial_products', function (Blueprint $t) {
                $t->id();
                $t->foreignId('product_id')->nullable()->constrained('products')->nullOnDelete();
                $t->unique('product_id');
                $t->boolean('enabled')->default(false);
                $t->string('mode', 10)->default('free');                // free | paid
                $t->decimal('price', 10, 2)->default(0);
                $t->string('currency_code', 3)->default('INR');
                $t->unsignedInteger('duration_minutes')->nullable();    // null = global default
                $t->unsignedInteger('max_requests')->nullable();        // total requests for this product
                $t->unsignedInteger('max_per_customer')->default(1);
                $t->json('allowed_plan_ids')->nullable();              // available configurations
                $t->boolean('manual_approval')->default(true);
                $t->string('adapter', 30)->default('auto');             // auto | virtpanel | proxtree | manual
                $t->string('expiry_action', 20)->default('delete');     // delete | suspend | none
                $t->string('deletion_policy', 20)->default('inherit');  // inherit | immediate | delay | manual
                $t->unsignedInteger('deletion_delay_minutes')->nullable();
                $t->timestamps();
            });
        }

        if (!Schema::hasTable('pnc_trial_requests')) {
            Schema::create('pnc_trial_requests', function (Blueprint $t) {
                $t->id();
                $t->uuid('uuid')->unique();
                $t->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
                $t->string('user_email')->nullable();                   // snapshot, survives user deletion
                $t->foreignId('product_id')->nullable()->constrained('products')->nullOnDelete();
                $t->string('product_name')->nullable();                 // snapshot
                $t->unsignedBigInteger('plan_id')->nullable();
                $t->string('status', 30)->default('pending')->index();
                $t->string('mode', 10)->default('free');
                $t->decimal('price', 10, 2)->default(0);
                $t->string('currency_code', 3)->default('INR');
                $t->unsignedInteger('duration_minutes');
                $t->string('hostname')->nullable();
                $t->string('os')->nullable();
                $t->json('config')->nullable();                         // fields chosen by the customer
                $t->text('reason')->nullable();
                $t->timestamp('terms_accepted_at')->nullable();
                $t->unsignedSmallInteger('risk_score')->default(0);
                $t->json('risk_flags')->nullable();
                $t->string('ip_address', 45)->nullable();
                $t->text('admin_notes')->nullable();
                $t->text('info_request')->nullable();
                $t->foreignId('decided_by')->nullable()->constrained('users')->nullOnDelete();
                $t->timestamp('decided_at')->nullable();
                $t->foreignId('invoice_id')->nullable()->constrained('invoices')->nullOnDelete();
                $t->timestamp('paid_at')->nullable();
                $t->timestamps();
                $t->index(['user_id', 'product_id']);
            });
        }

        if (!Schema::hasTable('pnc_trials')) {
            Schema::create('pnc_trials', function (Blueprint $t) {
                $t->id();
                $t->foreignId('request_id')->unique()->constrained('pnc_trial_requests')->restrictOnDelete();
                $t->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
                $t->foreignId('product_id')->nullable()->constrained('products')->nullOnDelete();
                $t->foreignId('service_id')->nullable()->constrained('services')->nullOnDelete();
                $t->string('adapter', 30)->default('manual');
                $t->string('status', 30)->default('provisioning');
                $t->timestamp('provisioning_started_at')->nullable();
                $t->timestamp('provisioned_at')->nullable();
                $t->timestamp('started_at')->nullable();                // set only after successful provisioning
                $t->timestamp('expires_at')->nullable();
                $t->timestamp('delete_after')->nullable();
                $t->timestamp('deletion_verified_at')->nullable();      // set only with provider confirmation
                $t->unsignedSmallInteger('provision_attempts')->default(0);
                $t->unsignedSmallInteger('deletion_attempts')->default(0);
                $t->timestamp('next_retry_at')->nullable();
                $t->text('last_error')->nullable();
                $t->json('provider_refs')->nullable();                  // ids captured BEFORE deletion, for verification
                $t->timestamps();
                $t->index(['status', 'expires_at']);
                $t->index(['status', 'delete_after']);
            });
        }

        if (!Schema::hasTable('pnc_trial_logs')) {
            Schema::create('pnc_trial_logs', function (Blueprint $t) {
                $t->id();
                $t->unsignedBigInteger('request_id')->nullable()->index();
                $t->unsignedBigInteger('trial_id')->nullable()->index();
                $t->string('actor_type', 12)->default('system');        // admin | customer | system
                $t->unsignedBigInteger('actor_id')->nullable();
                $t->string('action', 60)->index();
                $t->text('message')->nullable();
                $t->json('context')->nullable();
                $t->string('ip_address', 45)->nullable();
                $t->timestamp('created_at')->useCurrent();
            });
        }

        if (!Schema::hasTable('pnc_trial_notifications')) {
            Schema::create('pnc_trial_notifications', function (Blueprint $t) {
                $t->id();
                $t->unsignedBigInteger('request_id')->nullable()->index();
                $t->unsignedBigInteger('trial_id')->nullable()->index();
                $t->unsignedBigInteger('user_id')->nullable();
                $t->string('event', 60);
                $t->string('channel', 12)->default('mail');
                $t->string('dedupe_key')->unique();                     // one send per event per trial/request
                $t->string('status', 12)->default('sent');
                $t->text('error')->nullable();
                $t->timestamp('sent_at')->nullable();
                $t->timestamps();
            });
        }

        if (!Schema::hasTable('pnc_trial_signals')) {
            Schema::create('pnc_trial_signals', function (Blueprint $t) {
                $t->id();
                $t->unsignedBigInteger('request_id')->index();
                $t->unsignedBigInteger('user_id')->nullable()->index();
                $t->string('type', 20);                                 // email | phone | ip | fingerprint
                $t->string('value_hash', 64);                           // keyed hash, never the raw value
                $t->timestamps();
                $t->index(['type', 'value_hash']);
            });
        }

        if (!Schema::hasTable('pnc_trial_exceptions')) {
            Schema::create('pnc_trial_exceptions', function (Blueprint $t) {
                $t->id();
                $t->foreignId('user_id')->constrained('users')->cascadeOnDelete();
                $t->foreignId('product_id')->nullable()->constrained('products')->cascadeOnDelete();
                $t->unsignedSmallInteger('extra_trials')->default(1);
                $t->boolean('bypass_signals')->default(false);
                $t->string('reason')->nullable();
                $t->unsignedBigInteger('created_by')->nullable();
                $t->timestamp('expires_at')->nullable();
                $t->timestamps();
            });
        }
    }

    // Drops only this extension's tables. This destroys all trial history, so it must be run on purpose.
    public function down(): void
    {
        foreach (['pnc_trial_exceptions', 'pnc_trial_signals', 'pnc_trial_notifications', 'pnc_trial_logs', 'pnc_trials', 'pnc_trial_requests', 'pnc_trial_products', 'pnc_trial_settings'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
