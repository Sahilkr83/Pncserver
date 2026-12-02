<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('kyc_verifications')) {
            return;
        }
        Schema::table('kyc_verifications', function (Blueprint $t) {
            if (!Schema::hasColumn('kyc_verifications', 'doc_kind')) {
                $t->string('doc_kind', 30)->nullable();      // aadhaar|pan|driving_licence|passport
            }
            if (!Schema::hasColumn('kyc_verifications', 'full_name')) {
                $t->string('full_name', 150)->nullable();
            }
            if (!Schema::hasColumn('kyc_verifications', 'doc_number')) {
                $t->text('doc_number')->nullable();          // stored encrypted (Eloquent "encrypted" cast)
            }
        });
    }

    public function down(): void {}
};
