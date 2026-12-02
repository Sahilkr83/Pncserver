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
        if (Schema::hasTable('ext_proxmoxve_templates')) {
            return;
        }

        Schema::create('ext_proxmoxve_templates', function (Blueprint $table) {
            $table->id();
            $table->foreignIdFor(Cluster::class)->constrained()->cascadeOnDelete();
            $table->string('node');
            $table->unsignedInteger('vmid');
            $table->string('name');
            $table->string('description')->nullable();
            $table->string('icon')->nullable();
            $table->unsignedInteger('min_disk_gb')->default(8);
            $table->boolean('cloudinit')->default(true);
            $table->boolean('enabled')->default(true);
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('ext_proxmoxve_templates');
    }
};
