<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Remember which user started a task, so shared access leaves a trail.
     */
    public function up(): void
    {
        if (!Schema::hasTable('ext_virtpanel_tasks') || Schema::hasColumn('ext_virtpanel_tasks', 'actor_user_id')) {
            return;
        }

        Schema::table('ext_virtpanel_tasks', function (Blueprint $table) {
            $table->unsignedBigInteger('actor_user_id')->nullable();
        });
    }

    public function down(): void
    {
        if (Schema::hasTable('ext_virtpanel_tasks') && Schema::hasColumn('ext_virtpanel_tasks', 'actor_user_id')) {
            Schema::table('ext_virtpanel_tasks', function (Blueprint $table) {
                $table->dropColumn('actor_user_id');
            });
        }
    }
};
