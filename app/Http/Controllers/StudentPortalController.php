<?php

namespace App\Http\Controllers;

use App\Models\ServiceRequest;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class StudentPortalController extends Controller
{
    public function index()
    {
        $entry = session('portal_request_reference')
            ? ServiceRequest::where('reference', session('portal_request_reference'))->first()
            : null;
        return response()->view('portal.index', ['recentRequest' => $entry])->header('Cache-Control', 'no-store');
    }

    public function store(Request $request)
    {
        try {
            $data = $request->validate([
                'service' => ['required', Rule::in(array_keys(ServiceRequest::SERVICES))],
                'honorific' => ['exclude_if:service,testing', 'required', Rule::in(['MR.', 'MS.'])],
                'gender' => ['exclude_unless:service,testing', 'nullable', Rule::in(['Male', 'Female'])],
                'first_name' => 'required|string|max:100',
                'middle_name' => 'nullable|string|max:100',
                'last_name' => 'required|string|max:100',
                'student_status' => ['required', Rule::in(['student', 'alumni', 'Currently Enrolled', 'Alumni'])],
                'student_id' => 'required_if:student_status,Currently Enrolled|nullable|string|max:50',
                'student_number' => 'nullable|string|max:50',
                'year_graduated' => 'required_if:student_status,Alumni|nullable|digits:4|integer',
                'course' => \App\Support\CourseCatalog::rule(),
                'purpose' => 'exclude_if:service,testing|required_without:reason|nullable|string|max:2000',
                'reason' => ['required_if:service,testing', 'required_without:purpose', 'nullable', Rule::in(['OJT', 'FIELD STUDY', 'Others'])],
                'other_reason' => 'exclude_unless:reason,Others|required|string|max:2000',
                'tests' => 'exclude_unless:service,testing|required|array|min:1|max:3',
                'tests.*' => ['required', 'distinct', Rule::in(['psychological', 'personality', 'career'])],
                'copies' => 'exclude_unless:service,good-moral,exit-form|required|integer|min:1|max:10',
                'consent' => 'accepted',
            ]);
        } catch (ValidationException $exception) {
            Log::notice('Portal request rejected by validation', [
                'request_id' => $request->header('X-Request-ID'),
                'service' => $request->input('service'),
                'failed_fields' => array_keys($exception->errors()),
            ]);
            throw $exception;
        }
        unset($data['consent']);

        $isAlumni = in_array($data['student_status'], ['alumni', 'Alumni'], true);
        $data['student_status'] = $isAlumni ? 'alumni' : 'student';
        $legacyAlumniNumber = null;

        if ($isAlumni) {
            $yearGrad = $data['year_graduated'] ?? null;
            $data['year_graduated'] = $yearGrad;
            $providedStudentNumber = trim((string) ($data['student_number'] ?? ''));
            $legacyAlumniNumber = $yearGrad ? 'GRAD-'.$yearGrad : null;
            // Preserve a supplied real alumni ID. When the form only provides a
            // graduation year, assign a stable identity based on the person's
            // name and course below; the year alone is shared by a whole class.
            $data['student_number'] = $providedStudentNumber !== ''
                && ! in_array(mb_strtoupper($providedStudentNumber), [mb_strtoupper((string) $yearGrad), mb_strtoupper((string) $legacyAlumniNumber)], true)
                    ? mb_strtoupper($providedStudentNumber)
                    : ($legacyAlumniNumber ?? '');
            unset($data['student_id']);
        } else {
            $idNum = $data['student_number'] ?? $data['student_id'] ?? $request->input('student_number') ?? $request->input('student_id') ?? '';
            if ($idNum === '' || $idNum === null) {
                throw \Illuminate\Validation\ValidationException::withMessages([
                    'student_number' => 'The student number field is required.',
                ]);
            }
            $data['student_number'] = mb_strtoupper(trim((string) $idNum));
            $data['year_graduated'] = null;
        }
        // student_id is a form alias; only student_number exists on the request table.
        unset($data['student_id']);

        if ($data['service'] === 'testing' && empty($data['gender']) && ! empty($data['student_number'])) {
            $data['gender'] = \App\Models\AdmissionApplicant::query()
                ->whereRaw('UPPER(student_id) = ?', [mb_strtoupper($data['student_number'])])
                ->value('sex');
        }

        if (! empty($data['reason'])) {
            $data['purpose'] = $data['reason'] === 'Others' ? $data['other_reason'] : $data['reason'];
        }
        unset($data['reason'], $data['other_reason']);
        // Normalise text fields to uppercase so every view shows consistent caps.
        foreach (['first_name', 'middle_name', 'last_name'] as $field) {
            if (isset($data[$field])) {
                $data[$field] = mb_strtoupper(trim($data[$field]));
            }
        }
        if ($isAlumni && $legacyAlumniNumber !== null && $data['student_number'] === $legacyAlumniNumber) {
            $data['student_number'] = ServiceRequest::alumniIdentityNumber(
                (string) $data['year_graduated'],
                $data['first_name'],
                $data['middle_name'] ?? null,
                $data['last_name'],
                $data['course'] ?? null,
            );
        }

        // ── Check for same-day duplicate active request ─────────────────────────
        // Clear expired requests before checking the guard. Without visiting a
        // staff queue or tracking page, an expired pending row could otherwise
        // continue blocking a legitimate re-request.
        ServiceRequest::expirePendingRequests();

        // Re-requests on a later date are allowed once the prior request has
        // reached a final state (completed, claimed, void, or archived).
        if (! empty($data['student_number'])) {
            $hasActive = false;
            $blockingRequest = null;
            $today = now()->toDateString();

            if ($data['service'] === 'testing') {
                $categories = $data['tests'] ?? ['psychological'];
                $sameDayGaStatuses = ['Pending Payment', 'Receipt Uploaded', 'Approved', 'In-Progress'];

                $hasActive = \App\Models\GuidanceAppointment::where(function ($q) use ($data) {
                        $q->where('student_id_number', $data['student_number'])
                          ->orWhereHas('serviceRequest', fn ($sr) => $sr->where('student_number', $data['student_number']));
                    })
                    ->whereIn('test_category', $categories)
                    ->whereIn('status', $sameDayGaStatuses)
                    ->whereNull('batch_id')
                    ->whereDate('created_at', $today)
                    ->exists();

                if (! $hasActive) {
                    $hasActive = ServiceRequest::where('student_number', $data['student_number'])
                        ->where('service', 'testing')
                        ->whereIn('status', ServiceRequest::SAME_DAY_BLOCK_STATUSES)
                        ->whereDate('created_at', $today)
                        ->where(function ($q) use ($categories) {
                            foreach ($categories as $cat) {
                                $q->orWhereJsonContains('tests', $cat);
                            }
                        })
                        ->exists();
                }
            } else {
                $blockingQuery = ServiceRequest::where('service', $data['service'])
                    ->whereIn('status', ServiceRequest::ACTIVE_STATUSES)
                    ->whereNull('archived_at')
                    ->where(function ($identity) use ($data, $isAlumni, $legacyAlumniNumber) {
                        $identity->where('student_number', $data['student_number']);
                        if (! $isAlumni || ! $legacyAlumniNumber) return;

                        $identity->orWhere(function ($legacy) use ($data, $legacyAlumniNumber) {
                            $legacy->where('student_number', $legacyAlumniNumber)
                                ->where('first_name', $data['first_name'])
                                ->where('last_name', $data['last_name'])
                                ->where('course', $data['course'])
                                ->where(function ($middle) use ($data) {
                                    $middleName = trim((string) ($data['middle_name'] ?? ''));
                                    if ($middleName === '') {
                                        $middle->whereNull('middle_name')->orWhere('middle_name', '');
                                    } else {
                                        $middle->where('middle_name', $middleName);
                                    }
                                });
                        });
                    });
                $blockingRequest = $blockingQuery
                    ->first(['id', 'status', 'created_at', 'expires_at', 'batch_id']);
                $hasActive = $blockingRequest !== null;
            }

            if ($hasActive) {
                Log::notice('Portal request blocked by active-request guard', [
                    'request_id' => $request->header('X-Request-ID'),
                    'service' => $data['service'],
                    'blocking_request_id' => $blockingRequest?->id,
                    'blocking_request_status' => $blockingRequest?->status,
                    'blocking_request_batch_id' => $blockingRequest?->batch_id,
                    'blocking_request_created_at' => $blockingRequest?->created_at?->toIso8601String(),
                    'blocking_request_expires_at' => $blockingRequest?->expires_at?->toIso8601String(),
                ]);
                $message = $data['service'] === 'testing'
                    ? 'You already submitted a request for this service today. Please track your existing request using your Tracking Reference code.'
                    : 'You still have an ongoing request for this service. Please complete it before submitting another request for the same service.';
                if ($request->expectsJson()) {
                    return response()->json([
                        'message' => $message,
                        'errors' => ['service' => [$message]],
                    ], 422);
                }

                return back()
                    ->with('ongoing_request_message', $message)
                    ->with('portal_notice', $message)
                    ->withErrors(['service' => $message])
                    ->withInput();
            }
        }

        try {
            $entry = $data['service'] === 'testing'
                ? app(\App\Services\GuidancePortalService::class)->create($data)
                : \Illuminate\Support\Facades\DB::transaction(fn () => ServiceRequest::create($data + [
                    'reference' => ServiceRequest::newReference($data['service']),
                    'status' => 'pending',
                    'expires_at' => now()->addDays(5),
                ]));
        } catch (UniqueConstraintViolationException $exception) {
            if (! str_contains($exception->getMessage(), 'idx_active_request_per_student')
                && ! str_contains($exception->getMessage(), 'idx_active_appointment_per_student')) {
                throw $exception;
            }

            Log::notice('Portal request blocked by database uniqueness guard', [
                'request_id' => $request->header('X-Request-ID'),
                'service' => $data['service'],
            ]);

            $message = 'You still have an ongoing request for this service. Please complete it before submitting another request for the same service.';
            if (! $request->expectsJson()) {
                return back()->with('ongoing_request_message', $message)
                    ->with('portal_notice', $message)->withErrors(['service' => $message])->withInput();
            }
            throw \Illuminate\Validation\ValidationException::withMessages(['service' => $message]);
        }
        Log::info('Portal request created', [
            'request_id' => $request->header('X-Request-ID'),
            'service' => $entry->service,
        ]);
        $request->session()->put('portal_request_reference', $entry->reference);

        if ($request->expectsJson()) {
            $request->session()->flash('tracking_reference', $entry->reference);
            $request->session()->flash('request_reference', $entry->reference);
            return response()->json(['request_code' => $entry->reference,
                'status' => $entry->service === 'testing' ? 'Pending Payment' : ($entry->status === 'pending' ? 'Waiting for Receipt' : ucfirst($entry->status)),
                'redirect_url' => route('portal.index', ['service' => $entry->service]).'#track'], 201);
        }

        return redirect(route('portal.index', ['service' => $entry->service]).'#track')
            ->with('request_reference', $entry->reference)
            ->with('tracking_reference', $entry->reference);
    }

    public function track(Request $request)
    {
        $reference = strtoupper(trim((string) $request->input('reference')));
        if (preg_match('/^(?:G-[A-Z0-9]{4}|(?:GT|TR)-[A-F0-9]{32})$/D', $reference)) {
            return redirect('/portal?service=testing#track')->with('tracking_reference', $reference);
        }
        $request->merge(['reference' => is_string($request->input('reference')) ? strtoupper(trim($request->input('reference'))) : $request->input('reference')]);
        $data = $request->validate(['reference' => ServiceRequest::referenceRules()]);
        $data['reference'] = preg_match('/^(?:TR|GM|EF)-/i', $data['reference']) ? strtoupper($data['reference']) : strtolower($data['reference']);
        $entry = ServiceRequest::where('reference', $data['reference'])->first();
        if (! $entry) {
            return back()->withErrors(['reference' => 'No request matches that reference.'])->withInput($request->only('reference'));
        }

        $entry->checkAndApplyExpiration();

        return response()->view('portal.tracking', ['entry' => $entry])->header('Cache-Control', 'no-store');
    }

    public function inbox(Request $request)
    {
        ServiceRequest::expirePendingRequests();

        $service = $request->route('service');
        abort_unless(array_key_exists($service, ServiceRequest::SERVICES), 404);
        $query = ServiceRequest::where('service', $service)->with('guidanceAppointments');
        if ($test = $request->route('test')) {
            $query->whereJsonContains('tests', $test);
        }

        $view = match ($service) {
            'good-moral' => 'staff.good-moral',
            'exit-form'  => 'staff.exit-form',
            default      => 'staff.service-requests',
        };

        return view($view, [
            'title' => $test ? ucfirst($test).' Testing Request' : ServiceRequest::SERVICES[$service],
            'requests' => $query->latest()->paginate(15),
        ]);
    }

    public function update(Request $request, ServiceRequest $serviceRequest)
    {
        if ($serviceRequest->service === 'testing') {
            return app(PsychologicalRequestController::class)->update($request, $serviceRequest);
        }
        return app(DocumentRequestController::class)->update($request, $serviceRequest);
    }
}
