<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * OVH dedicated-server API accounts (OVH additions — backend).
     */
    public function up(): void
    {
        if (Schema::hasTable('ext_proxmoxve_ovh_accounts')) {
            return;
        }

        Schema::create('ext_proxmoxve_ovh_accounts', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('endpoint')->default('ovh-eu');
            $table->string('application_key');
            $table->text('application_secret');
            $table->text('consumer_key');
            $table->boolean('auto_purchase_enabled')->default(false);
            $table->string('auto_purchase_plan')->default('ip-failover-ripe');
            $table->unsignedInteger('auto_purchase_daily_cap')->default(2);
            $table->timestamp('last_purchase_at')->nullable();
            $table->boolean('active')->default(true);
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('ext_proxmoxve_ovh_accounts');
    }
};
