<?php

use Illuminate\Support\Facades\Schema;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Database\Migrations\Migration;

return new class () extends Migration {
    public function up(): void
    {
        Schema::table('nodes', function (Blueprint $table) {
            $table->string('connection_mode', 16)->default('direct')->after('scheme');
            $table->text('public_key')->nullable()->after('daemon_token');
            $table->unsignedInteger('owner_id')->nullable()->after('location_id');
            $table->string('edition', 16)->nullable();
            $table->string('os', 32)->nullable();
            $table->string('node_version', 32)->nullable();
            $table->string('hostname', 191)->nullable();
            $table->boolean('connected')->default(false);
            $table->timestamp('last_seen_at')->nullable();
            $table->timestamp('revoked_at')->nullable();

            $table->foreign('owner_id')->references('id')->on('users')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('nodes', function (Blueprint $table) {
            $table->dropForeign(['owner_id']);
            $table->dropColumn([
                'connection_mode', 'public_key', 'owner_id', 'edition', 'os', 'node_version',
                'hostname', 'connected', 'last_seen_at', 'revoked_at',
            ]);
        });
    }
};
