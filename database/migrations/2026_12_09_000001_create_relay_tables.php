<?php

use Illuminate\Support\Facades\Schema;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Database\Migrations\Migration;

return new class () extends Migration {
    public function up(): void
    {
        Schema::table('nodes', function (Blueprint $table) {
            // How players reach game servers on this node: playit, pangolin or direct.
            $table->string('relay_provider', 16)->default('direct')->after('revoked_at');
            // Direct mode: the host name or IP players use (the router's public address).
            $table->string('relay_public_host')->nullable()->after('relay_provider');
            // Pangolin: the site created for this node, and its connector credentials so
            // they can be pushed again when the node lost them.
            $table->unsignedInteger('relay_site_id')->nullable()->after('relay_public_host');
            $table->string('relay_site_identifier')->nullable()->after('relay_site_id');
            $table->text('relay_site_secret')->nullable()->after('relay_site_identifier');
        });

        Schema::table('allocations', function (Blueprint $table) {
            // tcp, udp or both; null picks a default from the server's game.
            $table->string('relay_protocol', 8)->nullable()->after('notes');
        });

        // One row per public address: an allocation reachable over TCP and UDP has two.
        // Rows outlive their allocation (allocation_id is nulled) until the remote side
        // (e.g. the Pangolin resource) is removed.
        Schema::create('relay_mappings', function (Blueprint $table) {
            $table->id();
            $table->unsignedInteger('node_id');
            $table->unsignedInteger('allocation_id')->nullable();
            $table->string('provider', 16);
            $table->string('protocol', 3);
            $table->string('local_ip', 45);
            $table->unsignedSmallInteger('local_port');
            $table->string('remote_ref')->nullable();
            $table->string('public_address')->nullable();
            $table->string('status', 16)->default('pending');
            $table->text('error')->nullable();
            $table->timestamps();

            $table->foreign('node_id')->references('id')->on('nodes')->cascadeOnDelete();
            $table->foreign('allocation_id')->references('id')->on('allocations')->nullOnDelete();
            $table->unique(['allocation_id', 'protocol']);
        });

        Schema::table('servers', function (Blueprint $table) {
            // Optional <name>.<play domain> records in Cloudflare (ids kept for removal).
            $table->string('dns_name')->nullable()->after('description');
            $table->json('dns_records')->nullable()->after('dns_name');
        });
    }

    public function down(): void
    {
        Schema::table('servers', function (Blueprint $table) {
            $table->dropColumn(['dns_name', 'dns_records']);
        });
        Schema::dropIfExists('relay_mappings');
        Schema::table('allocations', function (Blueprint $table) {
            $table->dropColumn('relay_protocol');
        });
        Schema::table('nodes', function (Blueprint $table) {
            $table->dropColumn(['relay_provider', 'relay_public_host', 'relay_site_id', 'relay_site_identifier', 'relay_site_secret']);
        });
    }
};
