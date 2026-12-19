<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('client_otp_challenges', function (Blueprint $table) {
            $table->id();
            $table->foreignId('client_id')->nullable()->constrained()->cascadeOnDelete();
            $table->string('purpose', 24);
            $table->string('email');
            $table->string('name', 150)->nullable();
            $table->string('phone', 20)->nullable()->index();
            $table->char('code_digest', 64);
            $table->unsignedTinyInteger('failed_attempts')->default(0);
            $table->timestamp('sent_at');
            $table->timestamp('expires_at')->index();
            $table->unique(['email', 'purpose']);
            $table->unique(['client_id', 'purpose']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('client_otp_challenges');
    }
};
