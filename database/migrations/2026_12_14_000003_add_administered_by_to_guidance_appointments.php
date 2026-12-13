<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('guidance_appointments') && ! Schema::hasColumn('guidance_appointments', 'administered_by')) {
            Schema::table('guidance_appointments', function (Blueprint $table): void {
                $table->string('administered_by', 40)->nullable()->after('interpretation');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('guidance_appointments') && Schema::hasColumn('guidance_appointments', 'administered_by')) {
            Schema::table('guidance_appointments', function (Blueprint $table): void {
                $table->dropColumn('administered_by');
            });
        }
    }
};
