<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('ext_virtpanel_traffic_daily') || !Schema::hasTable('ext_virtpanel_servers')) {
            return;
        }

        Schema::create('ext_virtpanel_traffic_daily', function (Blueprint $table) {
            $table->id();
            $table->foreignId('server_id')->constrained('ext_virtpanel_servers')->cascadeOnDelete();
            $table->date('date');
            $table->unsignedBigInteger('in_bytes')->default(0);
            $table->unsignedBigInteger('out_bytes')->default(0);

            $table->unique(['server_id', 'date']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ext_virtpanel_traffic_daily');
    }
};
