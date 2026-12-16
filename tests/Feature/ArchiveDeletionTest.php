<?php

namespace Tests\Feature;

use App\Models\GuidanceTestBatch;
use App\Models\Role;
use App\Models\ServiceRequest;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ArchiveDeletionTest extends TestCase
{
    use RefreshDatabase;

    public function test_staff_can_permanently_delete_archived_batch_and_requests(): void
    {
        $staff = User::factory()->create(['role_id' => Role::where('slug', 'staff')->value('id')]);
        $batch = GuidanceTestBatch::create(['batch_name' => 'Archived class', 'batch_token' => 'archive-delete-test', 'course' => 'BSIT', 'test_type' => 'Psychological Assessment', 'reason_for_request' => 'Testing', 'status' => 'Completed', 'archived_at' => now()]);
        $entry = ServiceRequest::create(['batch_id' => $batch->getKey(), 'reference' => 'TR-ABCDEFGH', 'service' => 'testing', 'student_status' => 'student', 'first_name' => 'Test', 'last_name' => 'Student', 'status' => 'completed']);
        $student = \App\Models\Applicant::create(['application_number' => 'ARCHIVE-DELETE', 'gender' => 'Male', 'first_name' => 'Test', 'last_name' => 'Student']);
        $appointment = \App\Models\GuidanceAppointment::create(['applicant_id' => $student->id, 'batch_id' => $batch->getKey(), 'service_request_id' => $entry->id, 'request_code' => 'DELETE-TEST', 'test_type' => 'gad7', 'status' => 'Completed', 'is_archived' => true, 'payment_slip_path' => 'test.png']);
        $appointment->response()->create(['applicant_id' => $student->id, 'answers' => [], 'score_summary' => []]);
        $appointment->qrCode()->create(['token' => 'delete-test-token']);
        $this->actingAs($staff)->from(route('staff.archive'))->delete(route('staff.archive.batches.destroy', $batch))->assertRedirect(route('staff.archive'));
        $this->assertDatabaseMissing('guidance_test_batches', ['batch_id' => $batch->getKey()]);
        $this->assertDatabaseMissing('service_requests', ['id' => $entry->id]);
        $this->assertDatabaseMissing('guidance_appointments', ['guidance_appointment_id' => $appointment->getKey()]);
        $this->assertDatabaseMissing('guidance_test_responses', ['guidance_appointment_id' => $appointment->getKey()]);
        $this->assertDatabaseMissing('guidance_test_qr_codes', ['guidance_appointment_id' => $appointment->getKey()]);
        $this->assertDatabaseHas('applicants', ['id' => $student->id]);
    }

    public function test_active_request_cannot_be_deleted_but_archived_request_can(): void
    {
        $admin = User::factory()->create(['role_id' => Role::where('slug', 'admin')->value('id')]);
        $entry = ServiceRequest::create(['reference' => 'TR-ABCDEFGH', 'service' => 'testing', 'student_status' => 'student', 'first_name' => 'Test', 'last_name' => 'Student', 'status' => 'pending']);
        $this->actingAs($admin)->delete(route('admin.archive.requests.destroy', $entry))->assertStatus(409);
        $this->assertDatabaseHas('service_requests', ['id' => $entry->id]);
        $entry->update(['archived_at' => now()]);
        $this->delete(route('admin.archive.requests.destroy', $entry))->assertRedirect();
        $this->assertDatabaseMissing('service_requests', ['id' => $entry->id]);
    }

    public function test_guest_cannot_delete_archive_records(): void
    {
        $this->delete('/admin/archive/batches/1')->assertRedirect(route('login'));
    }

    public function test_deleted_archived_batch_can_be_imported_again_but_another_active_request_is_preserved(): void
    {
        $staff = User::factory()->create(['role_id' => Role::where('slug', 'staff')->value('id')]);
        $batch = GuidanceTestBatch::create(['batch_name' => 'Old class', 'batch_token' => 'old-class-token', 'course' => 'BSIT', 'test_type' => 'Psychological Assessment', 'reason_for_request' => 'INTERNSHIP', 'status' => 'Completed', 'archived_at' => now()]);
        $student = \App\Models\Applicant::create(['application_number' => 'REIMPORT-STUDENT', 'first_name' => 'TEST', 'last_name' => 'STUDENT', 'gender' => 'Male']);
        $old = $batch->appointments()->create(['applicant_id' => $student->id, 'student_id_number' => '23-SC-4310', 'request_code' => 'G-OLD1', 'test_category' => 'psychological', 'test_type' => 'gad7', 'status' => 'Pending Payment', 'attendance_status' => 'Absent', 'is_archived' => false]);
        $this->actingAs($staff)->delete(route('staff.archive.batches.destroy', $batch))->assertRedirect();
        $this->assertDatabaseMissing('guidance_appointments', ['guidance_appointment_id' => $old->getKey()]);
        $roster = fn () => \Illuminate\Http\UploadedFile::fake()->createWithContent('roster.csv', "student_id,first_name,last_name\n23-SC-4310,TEST,STUDENT\n");
        $metadata = ['batch_name' => 'New class', 'course' => 'BSIT', 'test_type' => 'Psychological Assessment', 'reason_for_request' => 'INTERNSHIP'];
        $this->post(route('staff.guidance-batches.store'), $metadata + ['roster' => $roster()])->assertSessionHasNoErrors()->assertRedirect();
        $new = GuidanceTestBatch::where('batch_name', 'New class')->firstOrFail();
        $active = $new->appointments()->firstOrFail();
        $this->postJson(route('staff.guidance-batches.store'), array_replace($metadata, ['batch_name' => 'Another class', 'roster' => $roster()]))
            ->assertUnprocessable()->assertJsonValidationErrors(['roster'])
            ->assertSee('New class')->assertSee($active->request_code);
        $this->assertDatabaseHas('guidance_appointments', ['guidance_appointment_id' => $active->getKey()]);
        $this->assertDatabaseMissing('guidance_test_batches', ['batch_name' => 'Another class']);
    }

    public function test_archived_batch_roster_does_not_block_reimport(): void
    {
        $staff = User::factory()->create(['role_id' => Role::where('slug', 'staff')->value('id')]);
        $archivedBatch = GuidanceTestBatch::create(['batch_name' => 'Archived BSIT 4-A', 'batch_token' => 'archived-bsit-4a', 'course' => 'BSIT', 'year_section' => '4-A', 'test_type' => 'Psychological Assessment', 'reason_for_request' => 'INTERNSHIP', 'status' => 'Completed', 'archived_at' => now()]);
        $student = \App\Models\Applicant::create(['application_number' => 'ARCHIVED-REIMPORT', 'first_name' => 'TEST', 'last_name' => 'STUDENT', 'gender' => 'Male']);
        $old = $archivedBatch->appointments()->create(['applicant_id' => $student->id, 'student_id_number' => '23-SC-4599', 'request_code' => 'G-ARCH1', 'test_category' => 'psychological', 'test_type' => 'gad7', 'status' => 'Pending Payment', 'attendance_status' => 'Absent', 'is_archived' => false]);
        $roster = \Illuminate\Http\UploadedFile::fake()->createWithContent('roster.csv', "student_id,first_name,last_name\n23-SC-4599,TEST,STUDENT\n");

        $this->actingAs($staff)->post(route('staff.guidance-batches.store'), [
            'batch_name' => 'New BSIT 4-A',
            'course' => 'BSIT',
            'year_section' => '4-A',
            'test_type' => 'Psychological Assessment',
            'reason_for_request' => 'INTERNSHIP',
            'roster' => $roster,
        ])->assertSessionHasNoErrors()->assertRedirect();

        $this->assertDatabaseHas('guidance_appointments', ['guidance_appointment_id' => $old->getKey()]);
        $this->assertDatabaseHas('guidance_test_batches', ['batch_name' => 'New BSIT 4-A']);
    }
}
