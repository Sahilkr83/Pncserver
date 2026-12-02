<?php

use App\Models\Service;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Paymenter\Extensions\Servers\ProxmoxVE\Models\Cluster;
use Paymenter\Extensions\Servers\ProxmoxVE\Models\Template;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        if (Schema::hasTable('ext_proxmoxve_servers')) {
            return;
        }

        Schema::create('ext_proxmoxve_servers', function (Blueprint $table) {
            $table->id();
            $table->foreignIdFor(Service::class)->unique()->constrained()->cascadeOnDelete();
            $table->foreignIdFor(Cluster::class)->constrained()->cascadeOnDelete();
            $table->string('node');
            $table->unsignedInteger('vmid');
            $table->foreignIdFor(Template::class)->nullable()->constrained()->nullOnDelete();
            $table->string('hostname');
            $table->string('username')->default('root');
            $table->string('status')->default('installing');
            $table->json('ips')->nullable();
            $table->timestamp('last_synced_at')->nullable();
            $table->timestamps();

            $table->unique(['cluster_id', 'vmid']);
            $table->index(['cluster_id', 'node']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('ext_proxmoxve_servers');
    }
};
