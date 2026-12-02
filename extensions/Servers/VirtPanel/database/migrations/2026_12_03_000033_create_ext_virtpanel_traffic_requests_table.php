<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Paymenter\Extensions\Servers\VirtPanel\Models\Server;

/**
 * Requests for more monthly bandwidth: a customer picks one of the bandwidth plans
 * (VirtPanel -> Bandwidth -> Bandwidth plans). The plan is copied into the row so a later
 * change of the plan list never changes an old request.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('ext_virtpanel_traffic_requests')) {
            return;
        }

        Schema::create('ext_virtpanel_traffic_requests', function (Blueprint $table) {
            $table->id();
            $table->foreignIdFor(Server::class)->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('plan_name');
            $table->unsignedInteger('extra_gb');
            $table->string('price')->nullable();
            $table->string('status')->default('pending'); // pending, approved, denied
            $table->text('admin_notes')->nullable();
            $table->timestamp('requested_at');
            $table->timestamp('resolved_at')->nullable();
            $table->timestamps();

            $table->index(['server_id', 'status']);
            $table->index(['status', 'requested_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ext_virtpanel_traffic_requests');
    }
};
