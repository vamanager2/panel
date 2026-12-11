<?php

use Illuminate\Support\Facades\Schema;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Database\Migrations\Migration;

return new class () extends Migration {
    public function up(): void
    {
        Schema::table('eggs', function (Blueprint $table) {
            // The installer a native (Windows) node runs instead of the install script,
            // which needs Docker: paper, forge... Null when the egg has none.
            $table->string('native_installer', 32)->nullable()->after('script_container');
        });
    }

    public function down(): void
    {
        Schema::table('eggs', function (Blueprint $table) {
            $table->dropColumn('native_installer');
        });
    }
};
