<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Paymenter\Extensions\Servers\ProxmoxVE\Models\Cluster;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        if (Schema::hasTable('ext_proxmoxve_ip_pools')) {
            return;
        }

        Schema::create('ext_proxmoxve_ip_pools', function (Blueprint $table) {
            $table->id();
            $table->foreignIdFor(Cluster::class)->constrained()->cascadeOnDelete();
            $table->string('name');
            $table->string('bridge')->default('vmbr0');
            $table->unsignedInteger('vlan')->nullable();
            $table->unsignedInteger('mtu')->nullable();
            $table->string('gateway')->nullable();
            $table->string('netmask')->nullable();
            $table->string('dns')->nullable();
            $table->boolean('firewall')->default(true);
            $table->boolean('enabled')->default(true);
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('ext_proxmoxve_ip_pools');
    }
};
