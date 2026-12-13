<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        if (Schema::hasTable('service_requests') && ! Schema::hasColumn('service_requests', 'honorific')) {
            Schema::table('service_requests', function (Blueprint $table) {
                $table->string('honorific', 5)->nullable()->after('last_name');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('service_requests') && Schema::hasColumn('service_requests', 'honorific')) {
            Schema::table('service_requests', function (Blueprint $table) {
                $table->dropColumn('honorific');
            });
        }
    }
};
