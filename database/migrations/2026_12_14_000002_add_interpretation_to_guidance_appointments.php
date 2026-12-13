<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('guidance_appointments') && ! Schema::hasColumn('guidance_appointments', 'interpretation')) {
            Schema::table('guidance_appointments', function (Blueprint $table) {
                $table->string('interpretation', 40)->nullable()->after('remarks');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('guidance_appointments') && Schema::hasColumn('guidance_appointments', 'interpretation')) {
            Schema::table('guidance_appointments', function (Blueprint $table) {
                $table->dropColumn('interpretation');
            });
        }
    }
};
