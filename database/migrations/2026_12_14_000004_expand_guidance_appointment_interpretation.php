<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('guidance_appointments') && Schema::hasColumn('guidance_appointments', 'interpretation')) {
            Schema::table('guidance_appointments', function (Blueprint $table): void {
                $table->text('interpretation')->nullable()->change();
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('guidance_appointments') && Schema::hasColumn('guidance_appointments', 'interpretation')) {
            Schema::table('guidance_appointments', function (Blueprint $table): void {
                $table->string('interpretation', 5000)->nullable()->change();
            });
        }
    }
};
