<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Paymenter\Extensions\Servers\ProxmoxVE\Models\OvhAccount;

return new class extends Migration
{
    /**
     * Bind a node to an OVH dedicated server (account + OVH service name).
     */
    public function up(): void
    {
        if (!Schema::hasTable('ext_proxmoxve_nodes')) {
            return;
        }

        Schema::table('ext_proxmoxve_nodes', function (Blueprint $table) {
            if (!Schema::hasColumn('ext_proxmoxve_nodes', 'ovh_account_id')) {
                $table->foreignIdFor(OvhAccount::class, 'ovh_account_id')->nullable()->after('enabled')->constrained()->nullOnDelete();
            }
            if (!Schema::hasColumn('ext_proxmoxve_nodes', 'ovh_service_name')) {
                $table->string('ovh_service_name')->nullable()->after('ovh_account_id');
            }
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        if (!Schema::hasTable('ext_proxmoxve_nodes')) {
            return;
        }

        Schema::table('ext_proxmoxve_nodes', function (Blueprint $table) {
            if (Schema::hasColumn('ext_proxmoxve_nodes', 'ovh_account_id')) {
                $table->dropConstrainedForeignId('ovh_account_id');
            }
            if (Schema::hasColumn('ext_proxmoxve_nodes', 'ovh_service_name')) {
                $table->dropColumn('ovh_service_name');
            }
        });
    }
};
