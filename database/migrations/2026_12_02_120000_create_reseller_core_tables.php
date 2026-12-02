<?php

use App\ResellerCore\FormSchema;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('reseller_form_versions', function (Blueprint $table) {
            $table->id();
            $table->json('fields');
            $table->foreignId('published_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('published_at');
        });

        Schema::create('reseller_settings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('active_form_id')->constrained('reseller_form_versions');
            $table->json('draft_fields');
            $table->json('configuration');
            $table->unsignedInteger('terms_version')->default(1);
            $table->unsignedInteger('revision')->default(1);
            $table->unsignedInteger('draft_revision')->default(1);
        });

        Schema::create('reseller_applications', function (Blueprint $table) {
            $table->id();
            $table->ulid('reference')->unique();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->unsignedBigInteger('open_user_id')->nullable()->unique();
            $table->foreignId('service_id')->nullable()->constrained()->nullOnDelete();
            $table->string('machine_label');
            $table->foreignId('form_version_id')->constrained('reseller_form_versions')->restrictOnDelete();
            $table->foreignId('reviewer_id')->nullable()->constrained('users')->nullOnDelete();
            $table->enum('status', ['pending', 'under_review', 'needs_information', 'approved', 'rejected', 'withdrawn'])->index();
            $table->unsignedBigInteger('funding_minor');
            $table->unsignedInteger('terms_version');
            $table->text('terms');
            $table->string('business_name')->nullable();
            $table->json('answers');
            $table->timestamps();
            $table->index(['user_id', 'id']);
            $table->index(['status', 'created_at']);
        });

        Schema::create('resellers', function (Blueprint $table) {
            $table->id();
            $table->ulid('reference')->unique();
            $table->foreignId('user_id')->unique()->constrained()->restrictOnDelete();
            $table->foreignId('application_id')->unique()->constrained('reseller_applications')->restrictOnDelete();
            $table->enum('status', ['pending_activation', 'active', 'suspended'])->index();
            $table->unsignedBigInteger('funding_minor');
            $table->timestamp('activated_at')->nullable();
            $table->timestamps();
        });

        Schema::create('reseller_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('application_id')->nullable()->constrained('reseller_applications')->restrictOnDelete();
            $table->foreignId('actor_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('action', 64)->index();
            $table->boolean('customer_visible')->default(false);
            $table->text('message')->nullable();
            $table->json('metadata')->nullable();
            $table->timestamp('created_at');
        });

        $fields = json_encode(FormSchema::defaults(), JSON_THROW_ON_ERROR);
        $form = DB::table('reseller_form_versions')->insertGetId(['fields' => $fields, 'published_at' => now()]);
        DB::table('reseller_settings')->insert([
            'id' => 1,
            'active_form_id' => $form,
            'draft_fields' => $fields,
            'configuration' => json_encode([
                'enabled' => true,
                'title' => 'PNC Servers Reseller Program',
                'description' => 'Apply to resell hosting with PNC Servers. Every application is reviewed before activation.',
                'benefits' => "Resell PNC Servers hosting\nManage your reseller account in one place\nApply your initial funding toward reseller services",
                'funding_minor' => 500000,
                'products' => [],
                'reapply' => false,
                'wait_days' => 30,
                'terms' => 'Applicants must own an eligible allocated machine. Approval is subject to review and does not activate a reseller account. Initial funding, when activation becomes available, is non-refundable usable reseller wallet credit. No payment is collected with this application.',
                'success_message' => 'Your application was submitted for review.',
                'notify_customer' => true,
                'notify_admins' => true,
                'recipients' => [],
            ], JSON_THROW_ON_ERROR),
        ]);
        DB::table('reseller_events')->insert([
            'action' => 'form_published',
            'metadata' => json_encode(['version_id' => $form], JSON_THROW_ON_ERROR),
            'created_at' => now(),
        ]);
    }

    public function down(): void
    {
        Schema::dropIfExists('reseller_events');
        Schema::dropIfExists('resellers');
        Schema::dropIfExists('reseller_applications');
        Schema::dropIfExists('reseller_settings');
        Schema::dropIfExists('reseller_form_versions');
    }
};
