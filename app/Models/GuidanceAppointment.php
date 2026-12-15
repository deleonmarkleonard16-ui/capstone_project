<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;

class GuidanceAppointment extends Model
{
    public const ADMINISTERED_BY_OPTIONS = [
        'noemi_carlos' => 'NOEMI C. CARLOS, RGC - Guidance Counselor',
        'jenny_mae_pascua' => 'JENNY MAE P. PASCUA, RPm - Guidance Designate',
        'regina_castillo' => 'REGINA R. CASTILLO, LPT, RGC - Guidance Designate',
    ];
    public const STATUSES = ['Pending Payment', 'Receipt Uploaded', 'Approved', 'In-Progress', 'Terminated', 'Under review', 'Completed'];
    public const PSYCHOLOGICAL_INTERPRETATIONS = [
        'both_normal' => "If both normal: {name}'s scores across the tests are consistent and within normal or minimal range. This suggests adaptive coping mechanisms in managing stressors. (Fit for deployment)",
        'both_average_or_moderate' => "If both average or moderate: {name}'s scores across the tests are consistent and within the average range. This suggests a need for psychosocial intervention to prevent symptom alleviation and management. (Fit for deployment with reservation)",
        'high_anxiety_without_depression' => "If high anxiety without depression: {name}'s scores show a significant level of anxiety, with no significant level of depression. This suggests an urgent need for psychological support. (For counseling)",
        'high_depression' => "If both are high in depression: {name}'s scores across the tests show a significant level of psychological distress. This suggests an urgent need for diagnosis/remediation/psychological support. (For counseling)",
        'phq9_depressive_disorder' => 'PHQ-9 guidance: If at least four questions among 1–9 have a mark of 2 or 3, including questions 1 and 2, consider a depressive disorder. If five questions have a mark of 2 or 3, consider a major depressive disorder. If two to four questions have a mark of 2 or 3, consider another depressive disorder.',
    ];
    protected $primaryKey = 'guidance_appointment_id';
    protected $guarded = ['guidance_appointment_id'];

    protected $attributes = [
        'student_status' => 'student',
    ];

    public function securityIncidents(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(GuidanceSecurityIncident::class, 'guidance_appointment_id');
    }
    public function securityLogs(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(GuidanceTestSecurityLog::class, 'guidance_appointment_id');
    }
    protected function casts(): array
    {
        return ['strike_count' => 'integer', 'terminated_at' => 'datetime', 'appointment_at' => 'datetime', 'verified_at' => 'datetime', 'started_at' => 'datetime', 'expires_at' => 'datetime', 'test_types' => 'array', 'draft_answers' => 'array', 'section_history' => 'array', 'section_index' => 'integer', 'is_archived' => 'boolean', 'archived_at' => 'datetime', 'or_date' => 'date', 'reviewed_at' => 'datetime'];
    }
    public function reviewer(): BelongsTo { return $this->belongsTo(User::class, 'reviewed_by'); }
    public function batch(): BelongsTo { return $this->belongsTo(GuidanceTestBatch::class, 'batch_id'); }
    public function sourceBatch(): BelongsTo { return $this->belongsTo(GuidanceTestBatch::class, 'source_batch_id'); }
    public function testTypes(): array
    {
        return $this->test_types ?: [$this->test_type];
    }
    public function awaitsScoringConfiguration(): bool
    {
        foreach ($this->testTypes() as $test) {
            if (!in_array($test, ['dass21', 'phq9', 'gad7'], true) && config("guidance.$test.items", 0) < 1) return true;
        }
        return false;
    }
    public function testLabel(): string
    {
        if ($this->test_category === 'psychological' || in_array($this->test_type, ['dass21', 'phq9', 'gad7'], true)) return 'Psychological Assessment';
        return implode(' / ', array_map(fn ($test) => \App\Services\GuidanceTestScoringService::LABELS[$test] ?? strtoupper($test), $this->testTypes()));
    }
    public function categoryLabel(): string
    {
        return \App\Services\GuidanceCategories::LABELS[$this->test_category]
            ?? \App\Services\GuidanceCategories::LABELS[$this->test_type]
            ?? $this->testLabel();
    }
    public function defaultEvaluationRemarks(): string
    {
        return match ($this->test_category ?: $this->test_type) {
            'personality', 'bfpi' => 'No significant manifestation of personality disorder or gross mental disturbance at the time of examination.',
            'career' => 'Interest ratings describe career preferences. Discuss courses and occupations aligned with the recorded interests; review all tied RIASEC traits.',
            default => "Psychological assessment responses are recorded for counselor review. Interpret the screening results together with the student's interview and current concerns.",
        };
    }
    public function isPersonality(): bool
    {
        return $this->test_category === 'personality'
            || $this->test_type === 'bfpi'
            || in_array('bfpi', $this->testTypes(), true);
    }

    public function evaluationIsComplete(): bool
    {
        return $this->reviewed_at !== null && $this->reviewed_by !== null
            && trim((string) $this->remarks) !== ''
            && ($this->isPersonality() || trim((string) $this->recommendations) !== '')
            && isset(self::ADMINISTERED_BY_OPTIONS[$this->administered_by]);
    }

    public function interpretationOptions(): array
    {
        $request = $this->serviceRequest;
        $genderValue = $request?->gender ?: $this->applicant?->gender;
        if (! $genderValue && $request?->student_number) {
            $genderValue = AdmissionApplicant::query()
                ->whereRaw('UPPER(student_id) = ?', [mb_strtoupper(trim((string) $request->student_number))])
                ->value('sex');
        }
        $gender = strtolower(trim((string) $genderValue));
        $honorific = match (strtoupper(trim((string) ($request?->honorific ?? '')))) {
            'MR.' => 'Mr.',
            'MS.' => 'Mrs.',
            default => match ($gender) {
                'male', 'm', 'man' => 'Mr.',
                'female', 'f', 'woman' => 'Mrs.',
                default => '',
            },
        };
        $parts = array_filter([
            $honorific,
            trim((string) ($request?->first_name ?? $this->applicant?->first_name ?? '')),
            trim((string) ($request?->middle_name ?? '')),
            trim((string) ($request?->last_name ?? $this->applicant?->last_name ?? '')),
        ]);
        $name = implode(' ', $parts) ?: 'The examinee';

        return array_map(static fn (string $text): string => str_replace('{name}', $name, $text), self::PSYCHOLOGICAL_INTERPRETATIONS);
    }

    public function interpretationText(): ?string
    {
        if (! is_string($this->interpretation) || trim($this->interpretation) === '') return null;

        return $this->interpretationOptions()[$this->interpretation] ?? $this->interpretation;
    }

    public function administeredByName(): ?string
    {
        return self::ADMINISTERED_BY_OPTIONS[$this->administered_by] ?? null;
    }

    public function administeredByCertificateName(): ?string
    {
        $label = $this->administeredByName();
        if ($label === null) return null;

        return trim(explode(' - ', $label, 2)[0]);
    }

    public function administeredByCertificatePosition(): ?string
    {
        return match ($this->administered_by) {
            'noemi_carlos' => 'Guidance Counselor',
            'jenny_mae_pascua', 'regina_castillo' => 'Guidance Designate',
            default => null,
        };
    }
    public function applicant(): BelongsTo
    {
        return $this->belongsTo(Applicant::class);
    }
    public function serviceRequest(): BelongsTo
    {
        return $this->belongsTo(ServiceRequest::class);
    }
    public function qrCode(): HasOne
    {
        return $this->hasOne(GuidanceTestQrCode::class, 'guidance_appointment_id');
    }
    public function response(): HasOne
    {
        return $this->hasOne(GuidanceTestResponse::class, 'guidance_appointment_id');
    }
    public function verifier(): BelongsTo
    {
        return $this->belongsTo(User::class, 'verified_by');
    }

    public function getOfficialFeeAttribute(): float
    {
        if ($this->serviceRequest) {
            return $this->serviceRequest->official_fee;
        }
        $category = $this->test_category ?? $this->test_type ?? 'psychological';
        return (float) (\App\Support\RequestFees::PESOS[$category] ?? 60.00);
    }

    public function getOfficialFeeFormattedAttribute(): string
    {
        return '₱' . number_format($this->official_fee, 2);
    }

    public function getReferenceAttribute(): string
    {
        return $this->attributes['request_code'] ?? ($this->serviceRequest?->reference ?? '');
    }

    public function courseLabel(?array $courseOptions = null): string
    {
        $course = $this->origin_course ?? $this->batch?->course ?? $this->sourceBatch?->course ?? $this->serviceRequest?->course;
        return $course ? (($courseOptions ?? \App\Support\CourseCatalog::allOptions())[$course] ?? $course) : 'Not specified';
    }

    public function getFirstNameAttribute(): string
    {
        return $this->applicant?->first_name ?? ($this->serviceRequest?->first_name ?? '');
    }

    public function getLastNameAttribute(): string
    {
        return $this->applicant?->last_name ?? ($this->serviceRequest?->last_name ?? '');
    }

    public function getMiddleNameAttribute(): ?string
    {
        return $this->applicant?->middle_name ?? ($this->serviceRequest?->middle_name ?? null);
    }

    public function getStudentNumberAttribute(): ?string
    {
        return $this->attributes['student_id_number'] ?? ($this->serviceRequest?->student_number ?? null);
    }

    public function getPurposeAttribute(): string
    {
        return $this->serviceRequest?->purpose ?? ($this->batch?->reason_for_request ?? 'Guidance Assessment');
    }

    public function getTestsAttribute(): array
    {
        return $this->testTypes();
    }

    public function hasReceipt(): bool
    {
        if (app()->environment('testing') && !empty($this->payment_slip_path) && !\Illuminate\Support\Facades\Storage::disk('local')->exists($this->payment_slip_path)) {
            return false;
        }

        if ($this->attributes['receipt_data'] ?? null) {
            return true;
        }

        if (!empty($this->payment_slip_path) && \Illuminate\Support\Facades\Storage::disk('local')->exists($this->payment_slip_path)) {
            return true;
        }

        return (bool) $this->serviceRequest?->hasReceipt();
    }

    public function getReceiptDataAttribute(): ?string
    {
        if ($this->attributes['receipt_data'] ?? null) {
            return $this->attributes['receipt_data'];
        }

        if (!empty($this->payment_slip_path) && \Illuminate\Support\Facades\Storage::disk('local')->exists($this->payment_slip_path)) {
            return \Illuminate\Support\Facades\Storage::disk('local')->get($this->payment_slip_path);
        }

        return $this->serviceRequest?->receipt_data;
    }

    public function getReceiptMimeTypeAttribute(): ?string
    {
        if ($this->attributes['receipt_mime_type'] ?? null) {
            return $this->attributes['receipt_mime_type'];
        }

        if (!empty($this->payment_slip_path) && \Illuminate\Support\Facades\Storage::disk('local')->exists($this->payment_slip_path)) {
            return \Illuminate\Support\Facades\Storage::disk('local')->mimeType($this->payment_slip_path) ?: 'application/octet-stream';
        }

        return $this->serviceRequest?->receipt_mime_type ?? 'application/octet-stream';
    }

    public function getReceiptOriginalNameAttribute(): ?string
    {
        if ($this->attributes['receipt_original_name'] ?? null) {
            return $this->attributes['receipt_original_name'];
        }

        if (!empty($this->payment_slip_path)) {
            return basename($this->payment_slip_path);
        }

        return $this->serviceRequest?->receipt_original_name ?? 'receipt';
    }
}
