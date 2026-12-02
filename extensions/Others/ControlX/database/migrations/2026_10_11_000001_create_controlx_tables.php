<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('controlx_vps')) {
            Schema::create('controlx_vps', function (Blueprint $table) {
                $table->id();
                $table->string('name', 100);
                $table->string('hostname', 255)->nullable();
                $table->string('ip_address', 45)->nullable();
                $table->string('os', 120)->nullable();
                $table->string('arch', 20)->nullable();
                $table->string('agent_version', 32)->nullable();
                $table->string('disk_type', 16)->nullable();

                // Only hashes are stored. The plain credential/token is shown to the agent / admin once.
                $table->char('credential_hash', 64)->nullable()->index();
                $table->char('pairing_token_hash', 64)->nullable()->index();
                $table->timestamp('pairing_expires_at')->nullable();
                $table->timestamp('pairing_used_at')->nullable();

                $table->string('status', 16)->default('pending')->index(); // pending | active | revoked
                $table->timestamp('registered_at')->nullable();
                $table->timestamp('revoked_at')->nullable();
                $table->timestamp('last_heartbeat_at')->nullable()->index();

                // Bookkeeping used to turn cumulative counters into speeds.
                $table->unsignedInteger('last_sample_ts')->nullable();
                $table->unsignedBigInteger('last_rx_bytes')->nullable();
                $table->unsignedBigInteger('last_tx_bytes')->nullable();
                $table->unsignedBigInteger('last_uptime')->nullable();
                $table->string('last_iface_key', 64)->nullable();
                $table->string('boot_id', 64)->nullable();

                // Newest readings, so the dashboard needs no heavy query.
                $table->json('latest')->nullable();

                $table->unsignedBigInteger('created_by')->nullable();
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('controlx_metrics')) {
            Schema::create('controlx_metrics', function (Blueprint $table) {
                $table->bigIncrements('id');
                $table->foreignId('vps_id')->constrained('controlx_vps')->cascadeOnDelete();
                $table->unsignedInteger('ts'); // unix time of the measurement
                $table->decimal('cpu_percent', 5, 2);
                $table->unsignedSmallInteger('cpu_cores');
                $table->unsignedBigInteger('ram_used');
                $table->unsignedBigInteger('ram_total');
                $table->unsignedBigInteger('disk_used')->nullable();
                $table->unsignedBigInteger('disk_total')->nullable();
                $table->unsignedBigInteger('rx_bytes');
                $table->unsignedBigInteger('tx_bytes');
                $table->unsignedBigInteger('rx_bps')->nullable(); // bytes per second, null = not computable
                $table->unsignedBigInteger('tx_bps')->nullable();
                $table->unsignedBigInteger('uptime');

                $table->unique(['vps_id', 'ts']);
                $table->index('ts');
            });
        }

        if (! Schema::hasTable('controlx_commands')) {
            Schema::create('controlx_commands', function (Blueprint $table) {
                $table->id();
                $table->char('uuid', 36)->unique();
                $table->foreignId('vps_id')->constrained('controlx_vps')->cascadeOnDelete();
                $table->string('type', 16); // allow-list in CommandService (only "reboot")
                $table->string('status', 16)->default('pending'); // pending|dispatched|running|success|failed|timed_out
                $table->unsignedBigInteger('requested_by')->nullable();
                $table->string('requested_by_name', 255)->nullable();
                $table->string('requested_ip', 45)->nullable();
                $table->timestamp('expires_at')->nullable();
                $table->timestamp('dispatched_at')->nullable();
                $table->timestamp('completed_at')->nullable();
                $table->string('result', 500)->nullable();
                $table->json('meta')->nullable();
                $table->timestamps();

                $table->index(['vps_id', 'status']);
                $table->index('created_at');
            });
        }

        if (! Schema::hasTable('controlx_audit_logs')) {
            Schema::create('controlx_audit_logs', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('vps_id')->nullable()->index(); // no FK: logs outlive the VPS row
                $table->string('vps_name', 100)->nullable();
                $table->unsignedBigInteger('user_id')->nullable();
                $table->string('user_name', 255)->nullable();
                $table->string('action', 48);
                $table->string('ip', 45)->nullable();
                $table->json('details')->nullable();
                $table->timestamp('created_at')->useCurrent()->index();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('controlx_audit_logs');
        Schema::dropIfExists('controlx_commands');
        Schema::dropIfExists('controlx_metrics');
        Schema::dropIfExists('controlx_vps');
    }
};
