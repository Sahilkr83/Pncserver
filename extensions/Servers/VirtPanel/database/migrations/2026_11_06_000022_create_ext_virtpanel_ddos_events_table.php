<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('ext_virtpanel_ddos_events') || !Schema::hasTable('ext_virtpanel_servers')) {
            return;
        }

        Schema::create('ext_virtpanel_ddos_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('server_id')->constrained('ext_virtpanel_servers')->cascadeOnDelete();
            $table->unsignedTinyInteger('strike')->default(1);
            $table->string('action', 20)->default('disconnect');
            $table->decimal('peak_mbps', 10, 2)->default(0);
            $table->unsignedInteger('duration_minutes')->default(0);
            $table->string('status', 20)->default('active'); // active | released | review
            $table->timestamp('started_at')->nullable();
            $table->timestamp('ends_at')->nullable();
            $table->timestamp('ended_at')->nullable();
            $table->timestamps();

            $table->index(['server_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ext_virtpanel_ddos_events');
    }
};
