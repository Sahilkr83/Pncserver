<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('ext_virtpanel_alerts') || !Schema::hasTable('ext_virtpanel_servers')) {
            return;
        }

        Schema::create('ext_virtpanel_alerts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('server_id')->nullable()->constrained('ext_virtpanel_servers')->nullOnDelete();
            $table->string('type', 30);
            $table->string('severity', 20)->default('warning'); // info | warning | critical
            $table->text('message');
            $table->json('meta')->nullable();
            $table->timestamp('created_at')->nullable();

            $table->index(['server_id', 'created_at']);
            $table->index('type');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ext_virtpanel_alerts');
    }
};
