<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('controlx_access') && ! Schema::hasColumn('controlx_access', 'can_rename')) {
            Schema::table('controlx_access', function (Blueprint $table) {
                $table->boolean('can_rename')->default(false);
                $table->boolean('can_disconnect')->default(false);
                $table->boolean('can_connect')->default(false);
            });
        }
    }

    public function down(): void
    {
    }
};
