<?php

namespace Tests\Feature;

use App\Models\Applicant;
use App\Models\GuidanceTestBatch;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Tests\TestCase;

class GuidanceArchiveManagementTest extends TestCase
{
    use RefreshDatabase;

    public function test_difficulty_answers_are_saved_without_changing_phq_and_gad_scores(): void
    {
        foreach (['phq9' => 9, 'gad7' => 7] as $test => $count) {
            $student = Applicant::create(['application_number' => 'DIFFICULTY-'.$test, 'first_name' => 'A', 'last_name' => 'B', 'gender' => 'Male']);
            $appointment = \App\Models\GuidanceAppointment::create(['applicant_id' => $student->id, 'request_code' => 'DIFFICULTY-'.$test, 'test_type' => $test, 'status' => 'In-Progress', 'started_at' => now()]);
            $appointment->qrCode()->create(['token' => 'difficulty-'.$test, 'is_active' => true]);
            $answers = array_fill(1, $count, 1);
            $answers['difficulty_rating'] = 3;
            app(\App\Services\GuidanceAssessmentSessionService::class)->save($appointment, $answers, true, 0);
            $response = $appointment->fresh()->response;
            $this->assertSame(3, $response->answers['difficulty_rating']);
            $this->assertSame($count, $response->score_summary['scores']['total']);
        }
    }

    public function test_roster_upload_updates_existing_and_adds_students_without_removing_results(): void
    {
        $staff = User::factory()->create(['role_id' => Role::where('slug', 'staff')->value('id')]);
        $batch = GuidanceTestBatch::create(['batch_name' => 'Class', 'batch_token' => 'roster-test', 'course' => 'BSIT', 'test_type' => 'Psychological Assessment', 'reason_for_request' => 'Testing', 'status' => 'Pending Registration']);
        $student = Applicant::create(['application_number' => 'ROSTER-1', 'first_name' => 'OLD', 'last_name' => 'NAME', 'gender' => 'Male']);
        $appointment = $batch->appointments()->create(['applicant_id' => $student->id, 'student_id_number' => 'S1', 'request_code' => 'G-TEST', 'test_category' => 'psychological', 'test_type' => 'gad7', 'status' => 'Pending Payment']);
        $csv = UploadedFile::fake()->createWithContent('roster.csv', "student_id,first_name,last_name\nS1,New,Name\nS2,Second,Student\n");
        $this->actingAs($staff)->post(route('staff.guidance-batches.roster', $batch), ['roster' => $csv])->assertSessionHasNoErrors()->assertRedirect();
        $this->assertSame('NEW', $student->fresh()->first_name);
        $this->assertSame(2, $batch->appointments()->count());
        $this->assertNotNull($appointment->fresh());
    }

    public function test_individual_archived_assessment_can_be_edited_restored_and_deleted(): void
    {
        $staff = User::factory()->create(['role_id' => Role::where('slug', 'staff')->value('id')]);
        $student = Applicant::create(['application_number' => 'INDIVIDUAL-1', 'first_name' => 'Old', 'last_name' => 'Name', 'gender' => 'Male']);
        $appointment = \App\Models\GuidanceAppointment::create(['applicant_id' => $student->id, 'student_id_number' => 'S1', 'request_code' => 'G-INDIVIDUAL', 'test_type' => 'gad7', 'test_category' => 'psychological', 'status' => 'Completed', 'is_archived' => true, 'archived_at' => now()]);
        $appointment->response()->create(['applicant_id' => $student->id, 'answers' => [1 => 2], 'score_summary' => []]);
        $this->actingAs($staff)->patch(route('staff.guidance-appointments.student.update', $appointment), ['student_id_number' => 'S1', 'first_name' => 'New', 'last_name' => 'Name'])->assertRedirect();
        $this->assertSame('New', $student->fresh()->first_name);
        $this->post(route('staff.guidance-appointments.restore', $appointment))->assertRedirect();
        $this->assertSame('Under review', $appointment->fresh()->status);
        $this->delete(route('staff.guidance-appointments.archive.destroy', $appointment))->assertStatus(409);
        $appointment->refresh()->update(['is_archived' => true, 'status' => 'Completed']);
        $this->delete(route('staff.guidance-appointments.archive.destroy', $appointment))->assertRedirect();
        $this->assertDatabaseMissing('guidance_appointments', ['guidance_appointment_id' => $appointment->getKey()]);
        $this->assertDatabaseMissing('guidance_test_responses', ['guidance_appointment_id' => $appointment->getKey()]);
        $this->assertDatabaseHas('applicants', ['id' => $student->id]);
    }

    public function test_archived_batch_can_be_renamed_and_restored_with_results_intact(): void
    {
        $staff = User::factory()->create(['role_id' => Role::where('slug', 'staff')->value('id')]);
        $batch = GuidanceTestBatch::create(['batch_name' => 'Before', 'batch_token' => 'restore-test', 'course' => 'BSIT', 'test_type' => 'Psychological Assessment', 'reason_for_request' => 'Testing', 'status' => 'Completed', 'archived_at' => now()]);
        $student = Applicant::create(['application_number' => 'RESTORE-1', 'first_name' => 'A', 'last_name' => 'B', 'gender' => 'Male']);
        $appointment = $batch->appointments()->create(['applicant_id' => $student->id, 'student_id_number' => 'S1', 'request_code' => 'G-RESTORE', 'test_type' => 'gad7', 'status' => 'Completed', 'is_archived' => true]);
        $appointment->response()->create(['applicant_id' => $student->id, 'answers' => [1 => 2], 'score_summary' => []]);
        $this->actingAs($staff)->get(route('staff.psychological.archive'))->assertOk()->assertSee('Edit batch name')->assertSee('Unarchive');
        $this->get(route('staff.guidance-batches.index', ['archived' => 1]))->assertOk()->assertSee('Edit student')->assertSee('Delete Batch');
        $this->patch(route('staff.guidance-batches.archive.update', $batch), ['batch_name' => 'After'])->assertRedirect();
        $this->post(route('staff.guidance-batches.archive.restore', $batch))->assertRedirect();
        $this->assertSame('After', $batch->fresh()->batch_name);
        $this->assertSame('Under review', $batch->fresh()->status);
        $this->assertFalse($appointment->fresh()->is_archived);
        $this->assertDatabaseHas('guidance_test_responses', ['guidance_appointment_id' => $appointment->getKey()]);
    }
}
