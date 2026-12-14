<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Testing requests are repeatable, so the active appointment index
        // must not reject another request for the same student and category.
        if (DB::getDriverName() === 'mysql'
            && Schema::hasIndex('guidance_appointments', 'idx_active_appointment_per_student')) {
            DB::statement('DROP INDEX idx_active_appointment_per_student ON guidance_appointments');
        }
    }

    public function down(): void
    {
        // Do not recreate the uniqueness constraint: repeated requests may
        // already exist by the time this migration is rolled back.
    }
};
