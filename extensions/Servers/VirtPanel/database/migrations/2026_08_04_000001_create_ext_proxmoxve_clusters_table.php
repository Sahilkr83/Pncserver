<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        if (Schema::hasTable('ext_virtpanel_clusters')) {
            return;
        }

        Schema::create('ext_virtpanel_clusters', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('host');
            $table->unsignedInteger('port')->default(8006);
            $table->string('token_id');
            $table->text('token_secret');
            $table->boolean('verify_ssl')->default(true);
            $table->string('node_strategy')->default('balance');
            $table->unsignedInteger('max_vms_per_node')->nullable();
            $table->boolean('allow_overcommit')->default(false);
            $table->decimal('cpu_overcommit_ratio', 6, 2)->default(1.00);
            $table->decimal('mem_overcommit_ratio', 6, 2)->default(1.00);
            $table->string('default_storage')->nullable();
            $table->string('backup_storage')->nullable();
            $table->boolean('console_enabled')->default(true);
            $table->boolean('active')->default(true);
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('ext_virtpanel_clusters');
    }
};
