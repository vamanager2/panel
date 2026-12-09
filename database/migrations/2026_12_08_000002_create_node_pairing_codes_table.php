<?php

use Illuminate\Support\Facades\Schema;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Database\Migrations\Migration;

return new class () extends Migration {
    public function up(): void
    {
        Schema::create('node_pairing_codes', function (Blueprint $table) {
            $table->id();
            $table->char('uuid', 36)->unique();
            $table->char('code', 9)->index();
            $table->char('poll_token_hash', 64);
            $table->text('public_key');
            $table->json('system')->nullable();
            $table->string('ip', 45)->nullable();
            $table->timestamp('expires_at');
            $table->timestamp('claimed_at')->nullable();
            $table->unsignedInteger('claimed_by')->nullable();
            $table->unsignedInteger('node_id')->nullable();
            $table->timestamps();

            $table->foreign('claimed_by')->references('id')->on('users')->nullOnDelete();
            $table->foreign('node_id')->references('id')->on('nodes')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('node_pairing_codes');
    }
};
