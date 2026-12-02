<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void {
        Schema::create('pncadvanced_ticket_meta', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('ticket_id')->unique();
            $table->string('status')->default('open');
            $table->string('department')->nullable();
            $table->unsignedBigInteger('assigned_to')->nullable();
            $table->timestamp('first_response_at')->nullable();
            $table->timestamp('resolved_at')->nullable();
            $table->timestamps();
            $table->index(['status','department']);
        });
        Schema::create('pncadvanced_ticket_notes', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('ticket_id')->index();
            $table->unsignedBigInteger('user_id')->nullable();
            $table->text('note');
            $table->timestamps();
        });
        Schema::create('pncadvanced_departments', function (Blueprint $table) {
            $table->id(); $table->string('name')->unique(); $table->string('email')->nullable();
            $table->boolean('is_active')->default(true); $table->timestamps();
        });
    }
    public function down(): void {
        Schema::dropIfExists('pncadvanced_departments');
        Schema::dropIfExists('pncadvanced_ticket_notes');
        Schema::dropIfExists('pncadvanced_ticket_meta');
    }
};
