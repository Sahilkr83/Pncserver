<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * PNC Support 0.3.0: notes, tags, saved replies, SLA policies, ratings and
 * automation columns. Additive only (new tables, new nullable columns).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('pncsupport_notes')) {
            Schema::create('pncsupport_notes', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('ticket_id')->index();
                $table->unsignedBigInteger('user_id')->nullable();
                $table->text('body');
                $table->timestamp('created_at')->useCurrent();
            });
        }

        if (!Schema::hasTable('pncsupport_tags')) {
            Schema::create('pncsupport_tags', function (Blueprint $table) {
                $table->id();
                $table->string('name', 60)->unique();
                $table->string('color', 20)->default('gray');
                $table->timestamps();
            });
        }

        if (!Schema::hasTable('pncsupport_ticket_tag')) {
            Schema::create('pncsupport_ticket_tag', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('ticket_id');
                $table->unsignedBigInteger('tag_id');
                $table->unique(['ticket_id', 'tag_id']);
                $table->index('tag_id');
            });
        }

        if (!Schema::hasTable('pncsupport_saved_replies')) {
            Schema::create('pncsupport_saved_replies', function (Blueprint $table) {
                $table->id();
                $table->string('category', 80)->default('General')->index();
                $table->string('title', 120);
                $table->text('body');
                $table->unsignedBigInteger('created_by')->nullable();
                $table->timestamps();
            });
        }

        if (!Schema::hasTable('pncsupport_sla_policies')) {
            Schema::create('pncsupport_sla_policies', function (Blueprint $table) {
                $table->id();
                $table->string('name', 120);
                $table->unsignedBigInteger('priority_id')->nullable()->index();
                $table->unsignedBigInteger('department_id')->nullable()->index();
                $table->unsignedInteger('first_response_minutes')->nullable();
                $table->unsignedInteger('resolution_minutes')->nullable();
                $table->unsignedInteger('escalate_after_minutes')->nullable();
                $table->boolean('is_active')->default(true);
                $table->timestamps();
            });
        }

        if (!Schema::hasTable('pncsupport_ratings')) {
            Schema::create('pncsupport_ratings', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('ticket_id')->unique();
                $table->unsignedBigInteger('user_id');
                $table->unsignedTinyInteger('rating');
                $table->text('feedback')->nullable();
                $table->unsignedBigInteger('assigned_to')->nullable()->index();
                $table->timestamp('created_at')->useCurrent()->index();
            });
        }

        foreach (['sla_first_due_at', 'sla_resolution_due_at', 'hold_started_at', 'overdue_notified_at', 'escalated_at', 'reminder_sent_at'] as $column) {
            if (!Schema::hasColumn('pncsupport_tickets', $column)) {
                Schema::table('pncsupport_tickets', function (Blueprint $table) use ($column) {
                    $table->timestamp($column)->nullable();
                });
            }
        }

        if (!Schema::hasColumn('pncsupport_departments', 'last_assigned_user_id')) {
            Schema::table('pncsupport_departments', function (Blueprint $table) {
                $table->unsignedBigInteger('last_assigned_user_id')->nullable();
            });
        }
    }

    public function down(): void
    {
        foreach (['pncsupport_ratings', 'pncsupport_sla_policies', 'pncsupport_saved_replies', 'pncsupport_ticket_tag', 'pncsupport_tags', 'pncsupport_notes'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
