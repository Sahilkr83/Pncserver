<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('reseller_settings', function (Blueprint $table) {
            $table->unsignedBigInteger('active_form_id')->nullable()->change();
        });
    }

    public function down(): void
    {
        if (DB::table('reseller_settings')->whereNull('active_form_id')->exists()) {
            throw new RuntimeException('Publish a reseller application form before restoring the required active form constraint.');
        }

        Schema::table('reseller_settings', function (Blueprint $table) {
            $table->unsignedBigInteger('active_form_id')->nullable(false)->change();
        });
    }
};
