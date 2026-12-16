<?php

namespace App\Services;

use App\Events\GuidanceBatchStarted;
use App\Models\Applicant;
use App\Models\GuidanceAppointment;
use App\Models\GuidanceTestBatch;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

class GuidanceBatchService
{
    private function ensureNoActiveRequest(string $studentId, string $category, string $testLabel): void
    {
        $existing = GuidanceAppointment::with(['batch', 'sourceBatch'])
            ->where('student_id_number', $studentId)
            ->where('test_category', $category)
            ->whereIn('status', ['Pending Payment', 'Receipt Uploaded', 'Approved', 'In-Progress'])
            ->where('is_archived', false)
            ->where(function ($query) {
                $query->where(function ($individual) {
                    $individual->whereNull('batch_id')->whereNull('source_batch_id');
                })->orWhereHas('batch', fn ($batch) => $batch->whereNull('archived_at')->where('status', '!=', 'Completed'))
                    ->orWhereHas('sourceBatch', fn ($batch) => $batch->whereNull('archived_at')->where('status', '!=', 'Completed'));
            })
            ->first();
        if (! $existing) return;

        $batch = $existing->batch ?? $existing->sourceBatch;
        $location = $batch ? 'batch "'.$batch->batch_name.'"' : 'the individual testing queue';
        throw ValidationException::withMessages(['roster' => $studentId.' already has an active '.$testLabel.' request in '.$location.' (reference '.$existing->request_code.', status '.$existing->status.'). Review that request before importing this student.']);
    }

    public function updateRoster(GuidanceTestBatch $batch, array $rows): void
    {
        DB::transaction(function () use ($batch, $rows) {
            $batch = GuidanceTestBatch::whereKey($batch->getKey())->lockForUpdate()->firstOrFail();
            $category = array_search($batch->test_type, GuidanceCategories::LABELS, true);
            abort_unless($category !== false && !$batch->isArchived(), 409, 'The batch must be active.');
            $existingIds = $batch->appointments()->pluck('student_id_number')->map(fn ($id) => mb_strtoupper((string) $id))->all();
            $incomingIds = array_map(fn ($row) => mb_strtoupper(trim($row['student_id'])), $rows);
            if (count(array_unique(array_merge($existingIds, $incomingIds))) > 500) throw ValidationException::withMessages(['roster' => 'A batch may contain at most 500 students.']);
            foreach ($rows as $row) {
                $studentId = mb_strtoupper(trim($row['student_id']));
                $existing = $batch->appointments()->where('student_id_number', $studentId)->lockForUpdate()->first();
                $names = ['first_name' => mb_strtoupper(trim($row['first_name'])), 'middle_name' => !empty($row['middle_name']) ? mb_strtoupper(trim($row['middle_name'])) : null, 'last_name' => mb_strtoupper(trim($row['last_name']))];
                if ($existing) {
                    $existing->applicant()->update($names);
                    continue;
                }
                $this->ensureNoActiveRequest($studentId, $category, $batch->test_type);
                $applicant = GuidanceAppointment::where('student_id_number', $studentId)->whereHas('applicant', fn ($q) => $q->where('first_name', $names['first_name'])->where('middle_name', $names['middle_name'])->where('last_name', $names['last_name']))->with('applicant')->first()?->applicant;
                $applicant ??= Applicant::create($names + ['application_number' => 'GT-'.strtoupper(bin2hex(random_bytes(12))), 'status' => 'pending']);
                $batch->appointments()->create(['applicant_id' => $applicant->id, 'student_id_number' => $studentId, 'origin_course' => $batch->course, 'origin_section' => $batch->year_section, 'request_code' => app(GuidanceReferenceService::class)->reserve(), 'test_category' => $category, 'test_type' => GuidanceCategories::TESTS[$category][0], 'test_types' => GuidanceCategories::TESTS[$category], 'student_status' => 'student', 'status' => 'Pending Payment', 'attendance_status' => 'Pending Scan']);
            }
        }, 3);
    }

    public function parseRoster(UploadedFile $csv): array
    {
        $path = $csv->getRealPath();
        $sample = @file_get_contents($path, false, null, 0, 4096);
        if (!is_string($sample) || trim($sample) === '') throw ValidationException::withMessages(['roster' => 'CSV is empty.']);

        // Auto-detect delimiter from the header line (commas, semicolons, tabs)
        $firstLine = strtok($sample, "\r\n") ?: '';
        $commaCount = substr_count($firstLine, ',');
        $semiCount = substr_count($firstLine, ';');
        $tabCount = substr_count($firstLine, "\t");
        $delimiter = ',';
        if ($semiCount > $commaCount && $semiCount > $tabCount) {
            $delimiter = ';';
        } elseif ($tabCount > $commaCount && $tabCount > $semiCount) {
            $delimiter = "\t";
        }

        $file = fopen($path, 'r');
        try {
            $rawHeader = fgetcsv($file, 0, $delimiter, '"', '');
            if (!is_array($rawHeader) || !$rawHeader) throw ValidationException::withMessages(['roster' => 'CSV is empty.']);

            // Strip UTF-8 BOM if present on the first column
            $rawHeader[0] = preg_replace('/^\xEF\xBB\xBF/', '', (string) $rawHeader[0]);

            // Canonicalize column headers (case, spaces, underscores, and common aliases)
            $header = [];
            foreach ($rawHeader as $index => $col) {
                $clean = strtolower(trim((string) $col));
                $clean = preg_replace('/[\x00-\x1F\x7F\xC2\xA0]/u', '', $clean);
                $normalized = preg_replace('/[^a-z0-9]/', '', $clean);

                $canonical = match (true) {
                    in_array($normalized, ['studentid', 'studentnumber', 'idnumber', 'studentno', 'id', 'studid', 'studentnum', 'student'], true) => 'student_id',
                    in_array($normalized, ['firstname', 'first', 'givenname', 'fname', 'firstnames'], true) => 'first_name',
                    in_array($normalized, ['lastname', 'last', 'surname', 'familyname', 'lname', 'lastnames'], true) => 'last_name',
                    in_array($normalized, ['middlename', 'middle', 'middleinitial', 'mi', 'mname', 'minitial'], true) => 'middle_name',
                    default => $clean,
                };

                $header[$index] = $canonical;
            }

            // Remove trailing empty headers (frequent artifact of Excel CSV exports)
            while (!empty($header) && end($header) === '') {
                array_pop($header);
            }

            $required = ['student_id', 'first_name', 'last_name'];
            $missing = array_diff($required, $header);
            if ($missing || count($header) !== count(array_unique($header))) {
                throw ValidationException::withMessages(['roster' => 'CSV requires unique student_id, first_name and last_name columns.']);
            }

            $headerCount = count($header);
            $rows = []; $seen = [];
            while (($values = fgetcsv($file, 0, $delimiter, '"', '')) !== false) {
                if ($values === [null] || empty(array_filter($values, fn ($v) => trim((string) $v) !== ''))) {
                    continue; // Skip blank or whitespace lines
                }

                if (count($values) !== $headerCount) throw ValidationException::withMessages(['roster' => 'CSV row '.(count($rows) + 2).' has the wrong number of columns.']);

                $row = array_combine($header, array_map(fn ($v) => trim((string) $v), $values));
                Validator::make($row, ['student_id' => 'required|string|max:100', 'first_name' => 'required|string|max:100', 'middle_name' => 'nullable|string|max:100', 'last_name' => 'required|string|max:100'])->validate();
                $key = mb_strtolower($row['student_id']);
                if (isset($seen[$key])) throw ValidationException::withMessages(['roster' => 'Duplicate student ID in roster: '.$row['student_id'].'.']);
                $seen[$key] = true;
                $row['student_id'] = mb_strtoupper($row['student_id']);
                $row['first_name'] = mb_strtoupper($row['first_name']);
                $row['last_name'] = mb_strtoupper($row['last_name']);
                if (!empty($row['middle_name'])) {
                    $row['middle_name'] = mb_strtoupper($row['middle_name']);
                }
                $rows[] = $row;
                if (count($rows) > 500) throw ValidationException::withMessages(['roster' => 'A batch may contain at most 500 students.']);
            }
            if (!$rows) throw ValidationException::withMessages(['roster' => 'CSV has no students.']);
        } finally { fclose($file); }
        return $rows;
    }

    public function import(array $metadata, UploadedFile $csv): GuidanceTestBatch
    {
        Validator::make($metadata, ['course' => \App\Support\CourseCatalog::rule()])->validate();
        $rows = $this->parseRoster($csv);
        try {
            return DB::transaction(function () use ($metadata, $rows) {
                $category = array_search($metadata['test_type'], GuidanceCategories::LABELS, true);
                foreach ($rows as $row) {
                    $this->ensureNoActiveRequest($row['student_id'], $category, $metadata['test_type']);
                }
                $batch = GuidanceTestBatch::create($metadata + ['module_type' => $metadata['test_type'], 'batch_token' => bin2hex(random_bytes(32))]);
                foreach ($rows as $row) {
                    $applicant = GuidanceAppointment::where('student_id_number', $row['student_id'])
                        ->whereHas('applicant', fn ($query) => $query->where('first_name', $row['first_name'])
                            ->where('last_name', $row['last_name'])
                            ->where('middle_name', $row['middle_name'] ?? null))
                        ->with('applicant')->first()?->applicant;
                    $applicant ??= Applicant::create(['application_number' => 'GT-'.strtoupper(bin2hex(random_bytes(12))), 'first_name' => $row['first_name'], 'middle_name' => $row['middle_name'] ?? null, 'last_name' => $row['last_name'], 'status' => 'pending']);
                    $batch->appointments()->create(['applicant_id' => $applicant->id, 'student_id_number' => $row['student_id'], 'origin_course' => $batch->course, 'origin_section' => $batch->year_section, 'request_code' => app(GuidanceReferenceService::class)->reserve(), 'test_category' => $category, 'test_type' => GuidanceCategories::TESTS[$category][0], 'test_types' => GuidanceCategories::TESTS[$category], 'student_status' => 'student', 'status' => 'Pending Payment', 'attendance_status' => 'Pending Scan']);
                }
                return $batch;
            }, 3);
        } catch (UniqueConstraintViolationException $e) {
            throw ValidationException::withMessages(['roster' => 'This batch conflicts with an existing active request or batch record.']);
        }
    }

    public function verify(GuidanceTestBatch $batch, array $identity): GuidanceAppointment
    {
        $studentId = mb_strtoupper(trim((string) ($identity['student_id'] ?? '')));
        $appointment = $batch->appointments()->with('applicant')->where('student_id_number', $studentId)->first()
            ?? $batch->makeupAppointments()->with('applicant')->where('student_id_number', $studentId)->first();
        $matches = $appointment && mb_strtoupper($appointment->student_id_number) === $studentId && $appointment->attendance_status !== 'Absent';
        foreach (['first_name', 'middle_name', 'last_name'] as $field) {
            $expected = mb_strtoupper(trim((string) $appointment?->applicant?->$field));
            $provided = mb_strtoupper(trim((string) ($identity[$field] ?? '')));
            $matches = $matches && $expected === $provided;
        }
        if (!$matches) throw ValidationException::withMessages(['student_id' => 'The student ID and full name must exactly match the roster.']);

        $isMakeup = $appointment && (int) $appointment->source_batch_id === (int) $batch->getKey();
        if ($isMakeup) {
            abort_unless(
                !$appointment->started_at
                    && in_array($appointment->attendance_status, ['Pending Scan', 'Ready'], true)
                    // Converted absentees retain their old request status on
                    // existing rows; attendance_status is the makeup gate.
                    && in_array($appointment->status, ['Absent', 'Pending Payment', 'Receipt Uploaded'], true),
                409,
                'This makeup request is no longer awaiting receipt verification.'
            );

            return $appointment;
        }

        // Exact roster identity remains required. After launch, only students
        // still eligible to join or already taking this batch may re-verify.
        $canJoinRunningAssessment = $batch->status === 'In-Progress'
            && $appointment->status === 'In-Progress'
            && $appointment->attendance_status === 'Ready';
        $canRegisterForRunningBatch = $batch->status === 'In-Progress'
            && !$appointment->started_at
            && in_array($appointment->attendance_status, ['Pending Scan', 'Ready'], true)
            && in_array($appointment->status, ['Pending Payment', 'Receipt Uploaded'], true);
        abort_unless($batch->status === 'Pending Registration' || $canJoinRunningAssessment || $canRegisterForRunningBatch, 409, 'Registration has closed.');

        return $appointment;
    }

    public function receipt(GuidanceTestBatch $batch, int $appointmentId, UploadedFile $receipt, string $orNumber): void
    {
        $receiptData = ReceiptStorage::payload($receipt);
        DB::transaction(function () use ($batch, $appointmentId, $receiptData, $orNumber) {
                $locked = GuidanceTestBatch::whereKey($batch->getKey())->lockForUpdate()->firstOrFail();
                $appointment = $locked->appointments()->whereKey($appointmentId)->lockForUpdate()->first();
                $isMakeup = false;
                if (!$appointment) {
                    $appointment = $locked->makeupAppointments()->whereKey($appointmentId)->lockForUpdate()->firstOrFail();
                    $isMakeup = true;
                }
                if (!$isMakeup) {
                    abort_unless(in_array($locked->status, ['Pending Registration', 'In-Progress'], true), 409, 'Registration has closed.');
                }
                abort_unless($appointment->attendance_status === 'Pending Scan', 409, 'Receipt already submitted or student marked absent.');
                abort_unless(!$appointment->started_at && in_array($appointment->status, ['Absent', 'Pending Payment', 'Receipt Uploaded'], true), 409, 'This student cannot join the active assessment.');
                $appointment->update([...$receiptData, 'payment_slip_path' => null, 'or_number' => trim($orNumber), 'status' => 'Receipt Uploaded', 'attendance_status' => 'Ready', 'appointment_at' => now()]);
            }, 3);
    }

    public function startLateStudent(GuidanceTestBatch $batch, int $appointmentId, int $staffId): void
    {
        DB::transaction(function () use ($batch, $appointmentId, $staffId) {
            $locked = GuidanceTestBatch::whereKey($batch->getKey())->lockForUpdate()->firstOrFail();
            abort_unless($locked->status === 'In-Progress', 409, 'The batch is not running.');
            $appointment = $locked->appointments()->whereKey($appointmentId)->lockForUpdate()->firstOrFail();
            abort_unless($appointment->attendance_status === 'Ready' && $appointment->status === 'Receipt Uploaded' && !$appointment->started_at, 409, 'This student is not ready to start an assessment.');
            abort_unless($appointment->hasReceipt(), 422, 'A submitted receipt is required before starting.');
            foreach ($appointment->testTypes() as $test) app(GuidanceTestScoringService::class)->definition($test);

            $started = now();
            $appointment->qrCode()->firstOrCreate([], ['token' => bin2hex(random_bytes(32)), 'is_active' => true]);
            $appointment->update([
                'status' => 'In-Progress',
                'verified_by' => $staffId,
                'verified_at' => $started,
                'started_at' => $started,
                'expires_at' => null,
            ]);
        }, 3);
    }

    public function endBatch(GuidanceTestBatch $batch): void
    {
        DB::transaction(function () use ($batch) {
            $locked = GuidanceTestBatch::whereKey($batch->getKey())->lockForUpdate()->firstOrFail();
            abort_unless($locked->status === 'In-Progress', 409, 'Only a running batch can be ended.');

            $sessions = app(GuidanceAssessmentSessionService::class);
            $running = $locked->appointments()->where('status', 'In-Progress')->orderBy('guidance_appointment_id')->lockForUpdate()->get();
            foreach ($running as $appointment) {
                $sessions->endByStaff($appointment);
            }

            $locked->appointments()
                ->whereNull('started_at')
                ->whereIn('attendance_status', ['Pending Scan', 'Ready'])
                ->update(['attendance_status' => 'Absent']);
            // Closing the test starts a counselor-review phase. The batch is
            // archived only after staff explicitly finishes evaluating it.
            $locked->update(['status' => 'Under review', 'archived_at' => null]);
        }, 3);
    }

    public function finishReview(GuidanceTestBatch $batch): void
    {
        DB::transaction(function () use ($batch) {
            $locked = GuidanceTestBatch::whereKey($batch->getKey())->lockForUpdate()->firstOrFail();
            abort_unless($locked->status === 'Under review', 409, 'The batch is not waiting for review.');

            $pendingReviews = $locked->appointments()->whereHas('response')->get()->contains(fn ($appointment) => !$appointment->evaluationIsComplete())
                || $locked->makeupAppointments()->whereHas('response')->get()->contains(fn ($appointment) => !$appointment->evaluationIsComplete());
            abort_unless(!$pendingReviews, 409, 'Review and evaluate every submitted assessment before archiving this batch.');

            $archivedAt = now();
            $locked->appointments()->whereHas('response')->update([
                'status' => 'Completed', 'attendance_status' => 'Completed',
                'is_archived' => true, 'archived_at' => $archivedAt,
            ]);
            $locked->makeupAppointments()->whereHas('response')->update([
                'status' => 'Completed', 'attendance_status' => 'Completed',
                'is_archived' => true, 'archived_at' => $archivedAt,
            ]);
            $locked->update(['status' => 'Completed', 'archived_at' => $archivedAt]);
        }, 3);
    }

    public function start(GuidanceTestBatch $batch, int $staffId): void
    {
        DB::transaction(function () use ($batch, $staffId) {
            $batch = GuidanceTestBatch::whereKey($batch->getKey())->lockForUpdate()->firstOrFail();
            if ($batch->status === 'In-Progress') return;
            abort_unless($batch->status === 'Pending Registration', 409, 'Batch is closed.');
            $ready = $batch->appointments()->where('attendance_status', 'Ready')->orderBy('guidance_appointment_id')->lockForUpdate()->get();
            abort_if($ready->isEmpty(), 422, 'At least one student must be ready.');
            $started = now();
            foreach ($ready as $appointment) {
                foreach ($appointment->testTypes() as $test) app(GuidanceTestScoringService::class)->definition($test);
                abort_unless($appointment->hasReceipt(), 422, 'A ready student has no receipt.');
                $appointment->qrCode()->firstOrCreate([], ['token' => bin2hex(random_bytes(32)), 'is_active' => true]);
                $appointment->update(['status' => 'In-Progress', 'verified_by' => $staffId, 'verified_at' => $started, 'started_at' => $started, 'expires_at' => null]);
            }
            $batch->update(['status' => 'In-Progress', 'started_at' => $started]);
            GuidanceBatchStarted::dispatch($batch->getKey(), $started->toIso8601String());
        }, 3);
    }

    public function action(GuidanceTestBatch $batch, string $action, ?int $id): void
    {
        DB::transaction(function () use ($batch, $action, $id) {
            $batch = GuidanceTestBatch::whereKey($batch->getKey())->lockForUpdate()->firstOrFail();
            if ($action === 'archive') {
                abort_unless($batch->status === 'Pending Registration', 409, 'A batch can only be archived directly before assessment starts.');
                abort_if($batch->appointments()->where('status', 'In-Progress')->exists(), 409, 'Wait for running assessments to finish before archiving.');
                $batch->appointments()->whereNotIn('attendance_status', ['Completed', 'Absent'])->update(['attendance_status' => 'Absent']);
                $batch->update(['status' => 'Completed', 'archived_at' => now()]);
                return;
            }
            $appointment = $batch->appointments()->whereKey($id)->lockForUpdate()->firstOrFail();
            if ($action === 'absent') {
                abort_unless(in_array($appointment->attendance_status, ['Pending Scan', 'Ready']) && !$appointment->started_at, 409, 'A started assessment cannot be marked absent.');
                $appointment->update(['attendance_status' => 'Absent']);
            } else {
                abort_unless($appointment->attendance_status === 'Absent', 409, 'Only absent students can be converted.');
                $appointment->update(['source_batch_id' => $batch->getKey(), 'origin_course' => $batch->course, 'origin_section' => $batch->year_section, 'batch_id' => null, 'status' => 'Pending Payment', 'attendance_status' => 'Pending Scan', 'is_archived' => false, 'archived_at' => null]);
            }
            $this->completeIfDone($batch);
        }, 3);
    }

    // Call only inside a transaction that holds the batch lock.
    public function completeIfDone(GuidanceTestBatch $batch): void
    {
        if ($batch->status !== 'In-Progress') return;
        if (!$batch->appointments()->whereNotIn('attendance_status', ['Completed', 'Absent'])->exists()
            && !$batch->appointments()->whereIn('status', ['Terminated', 'Under review'])->exists()) {
            $batch->update(['status' => 'Under review', 'archived_at' => null]);
        }
    }
}
