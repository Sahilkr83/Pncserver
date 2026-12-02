<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Paymenter\Extensions\Servers\VirtPanel\Models\IpAddress;
use Paymenter\Extensions\Servers\VirtPanel\Models\IpPool;
use Paymenter\Extensions\Servers\VirtPanel\Models\Server;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        if (Schema::hasTable('ext_virtpanel_ip_rotation_requests')) {
            return;
        }

        Schema::create('ext_virtpanel_ip_rotation_requests', function (Blueprint $table) {
            $table->id();
            $table->foreignIdFor(Server::class)->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignIdFor(IpAddress::class)->constrained('ext_virtpanel_ip_addresses')->cascadeOnDelete();
            $table->string('old_ip');
            $table->foreignIdFor(IpAddress::class, 'new_ip_address_id')->nullable()->constrained('ext_virtpanel_ip_addresses')->nullOnDelete();
            $table->string('new_ip')->nullable();
            $table->foreignIdFor(IpPool::class)->nullable()->constrained()->nullOnDelete();
            $table->string('status')->default('pending'); // pending, approved, denied, cancelled
            $table->text('admin_notes')->nullable();
            $table->timestamp('requested_at');
            $table->timestamp('resolved_at')->nullable();
            $table->timestamps();

            $table->index(['server_id', 'status']);
            $table->index(['ip_address_id', 'status']);
            $table->index(['status', 'requested_at']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('ext_virtpanel_ip_rotation_requests');
    }
};
