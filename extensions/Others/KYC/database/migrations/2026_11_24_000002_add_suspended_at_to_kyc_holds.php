<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('kyc_holds') && !Schema::hasColumn('kyc_holds', 'suspended_at')) {
            Schema::table('kyc_holds', fn (Blueprint $t) => $t->timestamp('suspended_at')->nullable());
        }
    }

    public function down(): void {}
};
