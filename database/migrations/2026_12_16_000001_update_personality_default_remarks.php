<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    private const OLD_REMARKS = "The personality profile describes the student's reported traits. Discuss the identified strengths and areas for development during counselor feedback.";
    private const NEW_REMARKS = 'No significant manifestation of personality disorder or gross mental disturbance at the time of examination.';

    public function up(): void
    {
        DB::table('guidance_appointments')
            ->where('remarks', self::OLD_REMARKS)
            ->where(fn ($query) => $query
                ->where('test_category', 'personality')
                ->orWhere('test_type', 'bfpi')
                ->orWhereJsonContains('test_types', 'bfpi'))
            ->update(['remarks' => self::NEW_REMARKS]);
    }

    public function down(): void
    {
        // Keep migrated remarks; reversing could overwrite counselor edits made later.
    }
};
