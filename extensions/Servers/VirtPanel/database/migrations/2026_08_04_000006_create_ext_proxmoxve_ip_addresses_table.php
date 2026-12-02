<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Paymenter\Extensions\Servers\VirtPanel\Models\IpPool;
use Paymenter\Extensions\Servers\VirtPanel\Models\Server;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        if (Schema::hasTable('ext_virtpanel_ip_addresses')) {
            return;
        }

        Schema::create('ext_virtpanel_ip_addresses', function (Blueprint $table) {
            $table->id();
            $table->foreignIdFor(IpPool::class)->constrained()->cascadeOnDelete();
            $table->string('address');
            $table->string('gateway')->nullable();
            $table->foreignIdFor(Server::class, 'assigned_server_id')->nullable()->constrained()->nullOnDelete();
            $table->boolean('reserved')->default(false);
            $table->string('note')->nullable();
            $table->timestamps();

            $table->unique(['ip_pool_id', 'address']);
            $table->index(['ip_pool_id', 'assigned_server_id']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('ext_virtpanel_ip_addresses');
    }
};
