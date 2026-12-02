<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * PNC Support 0.1.0: additive only. Creates new tables if missing and never
 * touches tickets, ticket_messages or any other Paymenter table.
 * down() drops only the tables created here.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('pncsupport_priorities')) {
            Schema::create('pncsupport_priorities', function (Blueprint $table) {
                $table->id();
                $table->string('key', 40)->unique();
                $table->string('name', 80);
                $table->string('color', 20)->default('gray');
                $table->unsignedSmallInteger('weight')->default(0);
                $table->boolean('is_system')->default(false);
                $table->timestamps();
            });
        }

        if (!Schema::hasTable('pncsupport_statuses')) {
            Schema::create('pncsupport_statuses', function (Blueprint $table) {
                $table->id();
                $table->string('key', 40)->unique();
                $table->string('name', 80);
                $table->string('color', 20)->default('gray');
                // open | waiting_customer | waiting_staff | on_hold | resolved | closed
                $table->string('behavior', 30)->default('open')->index();
                $table->boolean('is_default')->default(false);
                $table->boolean('is_system')->default(false);
                $table->unsignedSmallInteger('sort_order')->default(0);
                $table->timestamps();
            });
        }

        if (!Schema::hasTable('pncsupport_departments')) {
            Schema::create('pncsupport_departments', function (Blueprint $table) {
                $table->id();
                $table->string('name', 120);
                $table->string('slug', 140)->unique();
                $table->text('description')->nullable();
                $table->string('email', 190)->nullable();
                $table->unsignedBigInteger('default_priority_id')->nullable();
                $table->string('auto_assign', 20)->default('none'); // none | round_robin | least_busy
                $table->boolean('is_active')->default(true)->index();
                $table->unsignedSmallInteger('sort_order')->default(0);
                $table->timestamps();
            });
        }

        if (!Schema::hasTable('pncsupport_department_staff')) {
            Schema::create('pncsupport_department_staff', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('department_id');
                $table->unsignedBigInteger('user_id');
                $table->unique(['department_id', 'user_id']);
                $table->index('user_id');
            });
        }

        if (!Schema::hasTable('pncsupport_tickets')) {
            Schema::create('pncsupport_tickets', function (Blueprint $table) {
                $table->id();
                // One row per native ticket. Deleting a native ticket removes its row.
                $table->unsignedBigInteger('ticket_id')->unique();
                $table->unsignedBigInteger('department_id')->nullable()->index();
                $table->unsignedBigInteger('status_id')->nullable()->index();
                $table->unsignedBigInteger('priority_id')->nullable()->index();
                $table->boolean('is_locked')->default(false);
                $table->boolean('imported')->default(false);
                $table->timestamp('first_response_at')->nullable();
                $table->timestamp('last_customer_reply_at')->nullable();
                $table->timestamp('last_staff_reply_at')->nullable();
                $table->unsignedBigInteger('last_reply_user_id')->nullable();
                $table->timestamp('resolved_at')->nullable();
                $table->timestamp('closed_at')->nullable();
                $table->timestamps();

                $table->foreign('ticket_id')->references('id')->on('tickets')->cascadeOnDelete();
            });
        }

        if (!Schema::hasTable('pncsupport_status_history')) {
            Schema::create('pncsupport_status_history', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('ticket_id')->index();
                $table->unsignedBigInteger('from_status_id')->nullable();
                $table->unsignedBigInteger('to_status_id');
                $table->unsignedBigInteger('user_id')->nullable();
                $table->string('note', 255)->nullable();
                $table->timestamp('created_at')->useCurrent()->index();
            });
        }

        if (!Schema::hasTable('pncsupport_audit_logs')) {
            Schema::create('pncsupport_audit_logs', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('user_id')->nullable()->index();
                $table->string('action', 80)->index();
                $table->string('target_type', 60)->nullable();
                $table->string('target_id', 60)->nullable();
                $table->text('metadata')->nullable();
                $table->timestamp('created_at')->useCurrent()->index();
            });
        }
    }

    public function down(): void
    {
        foreach ([
            'pncsupport_audit_logs',
            'pncsupport_status_history',
            'pncsupport_tickets',
            'pncsupport_department_staff',
            'pncsupport_departments',
            'pncsupport_statuses',
            'pncsupport_priorities',
        ] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
