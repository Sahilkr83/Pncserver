<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('ext_virtpanel_servers', function (Blueprint $table) {
            // Orphan servers created outside Paymenter have no service.
            $table->dropForeign(['service_id']);
            $table->dropUnique(['service_id']);
            $table->foreignId('service_id')->nullable()->change();

            // Add an explicit orphan flag/status.
            $table->string('status')->default('orphan')->change();
        });
    }

    public function down(): void
    {
        Schema::table('ext_virtpanel_servers', function (Blueprint $table) {
            $table->string('status')->default('installing')->change();
            $table->foreignId('service_id')->nullable(false)->change();
            $table->unique('service_id');
            $table->foreign('service_id')->references('id')->on('services')->cascadeOnDelete();
        });
    }
};
