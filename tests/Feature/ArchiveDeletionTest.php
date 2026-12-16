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
}
