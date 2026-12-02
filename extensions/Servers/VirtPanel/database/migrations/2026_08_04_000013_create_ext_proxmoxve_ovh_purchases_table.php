<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Paymenter\Extensions\Servers\VirtPanel\Models\Node;
use Paymenter\Extensions\Servers\VirtPanel\Models\OvhAccount;

return new class extends Migration
{
    /**
     * Ledger of OVH failover-IP auto-purchases (one row per purchase intent).
     */
    public function up(): void
    {
        if (Schema::hasTable('ext_virtpanel_ovh_purchases')) {
            return;
        }

        Schema::create('ext_virtpanel_ovh_purchases', function (Blueprint $table) {
            $table->id();
            $table->foreignIdFor(OvhAccount::class)->constrained()->cascadeOnDelete();
            $table->foreignIdFor(Node::class, 'node_id')->nullable()->constrained()->nullOnDelete();
            $table->string('ip')->nullable();
            $table->unsignedBigInteger('order_id')->nullable();
            $table->decimal('amount', 10, 2)->nullable();
            $table->string('currency')->nullable();
            $table->string('status')->default('pending');
            $table->text('error')->nullable();
            $table->timestamps();

            $table->index(['ovh_account_id', 'created_at']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('ext_virtpanel_ovh_purchases');
    }
};
