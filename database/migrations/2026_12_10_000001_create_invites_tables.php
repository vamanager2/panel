<?php

use Illuminate\Support\Facades\Schema;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Database\Migrations\Migration;

return new class () extends Migration {
    public function up(): void
    {
        Schema::create('invites', function (Blueprint $table) {
            $table->id();
            $table->char('uuid', 36)->unique();
            // sha256 of the link token; the token itself is only shown (or emailed) once.
            $table->char('token_hash', 64)->unique();
            $table->string('type', 16); // panel | server
            $table->unsignedInteger('server_id')->nullable();
            $table->unsignedInteger('created_by')->nullable();
            $table->string('email', 191)->nullable();
            $table->string('role', 16)->nullable(); // panel invites: user | admin
            $table->string('preset', 16)->nullable(); // server invites: viewer | operator | coowner
            $table->json('permissions')->nullable();
            $table->unsignedInteger('max_uses')->nullable(); // null: unlimited
            $table->unsignedInteger('uses')->default(0);
            $table->timestamp('expires_at')->nullable();
            $table->timestamp('revoked_at')->nullable();
            $table->timestamp('last_used_at')->nullable();
            $table->timestamps();

            $table->foreign('server_id')->references('id')->on('servers')->cascadeOnDelete();
            $table->foreign('created_by')->references('id')->on('users')->nullOnDelete();
            $table->index(['type', 'server_id']);
        });

        Schema::create('invite_redemptions', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('invite_id');
            $table->unsignedInteger('user_id');
            $table->timestamp('created_at')->nullable();

            $table->foreign('invite_id')->references('id')->on('invites')->cascadeOnDelete();
            $table->foreign('user_id')->references('id')->on('users')->cascadeOnDelete();
            $table->unique(['invite_id', 'user_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('invite_redemptions');
        Schema::dropIfExists('invites');
    }
};
