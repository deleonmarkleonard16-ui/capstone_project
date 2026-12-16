<?php

namespace App\Http\Controllers;

use App\Models\GuidanceAppointment;
use App\Models\GuidanceTestBatch;
use App\Models\ServiceRequest;
use App\Services\GuidanceBatchService;
use App\Services\GuidanceCategories;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class GuidanceArchiveManagementController extends Controller
{
    private function testingBatch(GuidanceTestBatch $batch): void
    {
        abort_unless(in_array($batch->test_type, GuidanceCategories::LABELS, true), 404);
    }

    public function updateBatch(Request $request, GuidanceTestBatch $batch)
    {
        $this->testingBatch($batch);
        abort_unless($batch->isArchived(), 409);
        $batch->update($request->validate(['batch_name' => 'required|string|max:255']));
        return back()->with('success', 'Batch name updated.');
    }

    public function restoreBatch(GuidanceTestBatch $batch)
    {
        $this->testingBatch($batch);
        DB::transaction(function () use ($batch) {
            $batch = GuidanceTestBatch::whereKey($batch->getKey())->lockForUpdate()->firstOrFail();
            abort_unless($batch->isArchived(), 409);
            $hasResults = $batch->appointments()->whereHas('response')->exists() || $batch->makeupAppointments()->whereHas('response')->exists();
            foreach ([$batch->appointments(), $batch->makeupAppointments()] as $query) {
                $query->where('is_archived', true)->whereHas('response')->update(['is_archived' => false, 'archived_at' => null, 'status' => 'Under review']);
            }
            $batch->update(['status' => $hasResults ? 'Under review' : 'Pending Registration', 'archived_at' => null]);
        });
        return back()->with('success', 'Batch restored to the testing queue.');
    }

    public function updateAppointment(Request $request, GuidanceAppointment $appointment)
    {
        $data = $request->validate(['student_id_number' => 'nullable|string|max:100', 'first_name' => 'required|string|max:100', 'middle_name' => 'nullable|string|max:100', 'last_name' => 'required|string|max:100', 'origin_section' => 'nullable|string|max:50']);
        abort_unless($appointment->is_archived || $appointment->batch_id || $appointment->source_batch_id, 409);
        DB::transaction(function () use ($appointment, $data) {
            $appointment = GuidanceAppointment::whereKey($appointment->getKey())->lockForUpdate()->firstOrFail();
            if ($appointment->batch_id && !empty($data['student_id_number'])) {
                $duplicate = GuidanceAppointment::where('batch_id', $appointment->batch_id)->where('student_id_number', $data['student_id_number'])->where('guidance_appointment_id', '!=', $appointment->getKey())->exists();
                if ($duplicate) throw ValidationException::withMessages(['student_id_number' => 'Student ID already exists in this batch.']);
            }
            $appointment->applicant()->update(collect($data)->only(['first_name', 'middle_name', 'last_name'])->all());
            $appointment->update(collect($data)->only(['student_id_number', 'origin_section'])->all());
            if ($appointment->serviceRequest) $appointment->serviceRequest->update(collect($data)->only(['first_name', 'middle_name', 'last_name'])->all() + ['student_number' => $data['student_id_number'] ?? $appointment->serviceRequest->student_number]);
        });
        return back()->with('success', 'Student information updated.');
    }

    public function restoreAppointment(GuidanceAppointment $appointment)
    {
        DB::transaction(function () use ($appointment) {
            $appointment = GuidanceAppointment::whereKey($appointment->getKey())->lockForUpdate()->firstOrFail();
            abort_unless($appointment->is_archived && !$appointment->batch_id && !$appointment->source_batch_id, 409);
            $appointment->update(['is_archived' => false, 'archived_at' => null, 'status' => $appointment->response()->exists() ? 'Under review' : 'Pending Payment']);
            if ($appointment->serviceRequest) $appointment->serviceRequest->update(['archived_at' => null, 'status' => 'under_review']);
        });
        return back()->with('success', 'Assessment restored to the testing queue.');
    }

    public function deleteAppointment(GuidanceAppointment $appointment)
    {
        DB::transaction(function () use ($appointment) {
            $appointment = GuidanceAppointment::whereKey($appointment->getKey())->lockForUpdate()->firstOrFail();
            abort_unless($appointment->is_archived && !$appointment->batch_id && !$appointment->source_batch_id, 409);
            foreach (['guidance_test_responses', 'guidance_test_qr_codes', 'guidance_security_incidents', 'guidance_test_security_logs', 'guidance_strike_resets'] as $table) DB::table($table)->where('guidance_appointment_id', $appointment->getKey())->delete();
            $appointment->delete();
        });
        return back()->with('success', 'Assessment permanently deleted.');
    }

    public function updateRequest(Request $request, ServiceRequest $serviceRequest)
    {
        abort_unless($serviceRequest->service === 'testing' && ($serviceRequest->archived_at || in_array($serviceRequest->status, ['completed', 'declined', 'cancelled', 'void'], true)), 409);
        $data = $request->validate(['first_name' => 'required|string|max:100', 'middle_name' => 'nullable|string|max:100', 'last_name' => 'required|string|max:100', 'student_number' => 'nullable|string|max:100']);
        DB::transaction(function () use ($serviceRequest, $data) {
            $serviceRequest->update($data);
            foreach ($serviceRequest->guidanceAppointments()->with('applicant')->get() as $appointment) {
                $appointment->applicant?->update(collect($data)->only(['first_name', 'middle_name', 'last_name'])->all());
                $appointment->update(['student_id_number' => $data['student_number'] ?? null]);
            }
        });
        return back()->with('success', 'Request updated.');
    }

    public function restoreRequest(ServiceRequest $serviceRequest)
    {
        abort_unless($serviceRequest->service === 'testing' && !$serviceRequest->batch_id && ($serviceRequest->archived_at || in_array($serviceRequest->status, ['completed', 'declined', 'cancelled', 'void'], true)), 409);
        DB::transaction(function () use ($serviceRequest) {
            foreach ($serviceRequest->guidanceAppointments()->get() as $appointment) {
                if ($appointment->is_archived) $appointment->update(['is_archived' => false, 'archived_at' => null, 'status' => $appointment->response()->exists() ? 'Under review' : 'Pending Payment']);
            }
            $serviceRequest->update(['archived_at' => null, 'status' => $serviceRequest->guidanceAppointments()->exists() ? 'under_review' : 'pending', 'expires_at' => now()->addDays(5)]);
        });
        return back()->with('success', 'Request restored to the testing queue.');
    }
}
