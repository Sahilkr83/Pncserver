<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ProxTree 1.7.0 — additive only. Creates new tables if missing; never touches
 * existing tables, columns or rows. down() drops only the tables created here.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('proxtree_audit_logs')) {
            Schema::create('proxtree_audit_logs', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('user_id')->nullable()->index();
                $table->string('action', 80)->index();
                $table->string('target_type', 60)->nullable();
                $table->string('target_id', 120)->nullable();
                $table->string('outcome', 12)->default('success')->index();
                $table->text('metadata')->nullable();
                $table->timestamp('created_at')->useCurrent()->index();
            });
        }

        if (!Schema::hasTable('proxtree_node_checks')) {
            Schema::create('proxtree_node_checks', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('server_id')->index();
                $table->string('node_id', 80);
                $table->string('node_name', 255)->nullable();
                $table->string('reported_status', 20)->nullable();
                $table->string('state', 12)->default('unknown'); // online|degraded|offline|unknown
                $table->unsignedSmallInteger('consecutive_failures')->default(0);
                $table->unsignedInteger('response_ms')->nullable();
                $table->string('error', 255)->nullable();
                $table->timestamp('last_ok_at')->nullable();
                $table->timestamp('checked_at')->nullable();
                $table->unique(['server_id', 'node_id']);
            });
        }

        if (!Schema::hasTable('proxtree_api_errors')) {
            Schema::create('proxtree_api_errors', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('server_id')->nullable()->index();
                $table->string('operation', 120);
                $table->string('signature', 64)->index();
                $table->unsignedSmallInteger('http_status')->nullable();
                $table->string('message', 300);
                $table->unsignedInteger('occurrences')->default(1);
                $table->timestamp('first_seen_at')->useCurrent();
                $table->timestamp('last_seen_at')->nullable()->index();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('proxtree_api_errors');
        Schema::dropIfExists('proxtree_node_checks');
        Schema::dropIfExists('proxtree_audit_logs');
    }
};
