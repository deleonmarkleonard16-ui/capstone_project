@extends('layouts.app')

@section('content')
@php
    $testType = strtolower((string) ($appointment->test_category ?: $appointment->test_type ?: $appointment->service_type ?: 'psychological'));

    if (str_contains($testType, 'career')) {
        $certificateModule = 'career';
        $pageTitle = 'Career Assessment Results';
        $pageSubtitle = 'Official RIASEC trait scoring summary and career interest interpretation.';
        $docHeader = 'CONFIDENTIAL CAREER ASSESSMENT REPORT';
    } elseif (str_contains($testType, 'personality') || $testType === 'bfpi') {
        $certificateModule = 'personality';
        $pageTitle = 'Personality Assessment Results';
        $pageSubtitle = 'Official Big Five Personality Inventory scoring summary and trait evaluation.';
        $docHeader = 'CONFIDENTIAL PERSONALITY ASSESSMENT REPORT';
    } else {
        $certificateModule = 'psychological';
        $pageTitle = 'Psychological Assessment Results';
        $pageSubtitle = 'Official scoring summary and interpretation for Guidance Counselor review.';
        $docHeader = 'CONFIDENTIAL PSYCHOLOGICAL ASSESSMENT REPORT';
    }
    $printAssessmentUrl = $certificateModule === 'career'
        ? route(auth()->user()->role.'.guidance-appointments.career-report', ['appointment' => $appointment->getKey(), 'format' => 'pdf'])
        : route(auth()->user()->role.'.guidance.report.download', ['appointment' => $appointment->getKey(), 'format' => 'pdf']);
@endphp
<div class="d-flex justify-content-between align-items-center mb-4 no-print">
    <div>
        <h1 class="h3 mb-1">{{ $pageTitle }}</h1>
        <p class="text-muted mb-0">{{ $pageSubtitle }}</p>
    </div>
    <div class="d-flex gap-2">
        @if($appointment->response && in_array($appointment->status, ['Completed', 'Under review'], true))
            <a class="btn btn-outline-success" href="{{ route(auth()->user()->role.'.guidance.answer-sheet', $appointment) }}"><i class="bi bi-download me-1"></i>Download Answer Sheet</a>
        @endif
        <a href="{{ route(auth()->user()->role.'.guidance-appointments.completed') }}" class="btn btn-outline-secondary">← Completed List</a>
        <a class="btn btn-primary" href="{{ $printAssessmentUrl }}" target="_blank" rel="noopener">
            <i class="bi bi-printer me-1" aria-hidden="true"></i> Print Assessment Result
        </a>
    </div>
</div>

<div class="card shadow-sm mb-4 print-card">
    <div class="card-body p-4">
        <div class="text-center pb-3 mb-4 border-bottom">
            <h2 class="h5 mb-1 text-uppercase fw-bold">Pangasinan State University – San Carlos Campus</h2>
            <div class="text-muted small">Guidance and Counseling Services Office</div>
            <div class="fw-semibold mt-2">{{ $docHeader }}</div>
        </div>

        <div class="row g-3 mb-4 pb-3 border-bottom">
            <div class="col-md-4">
                <span class="text-muted small d-block">Name</span>
                <strong>{{ $appointment->applicant->full_name }}</strong>
            </div>
            <div class="col-md-4">
                <span class="text-muted small d-block">Student Number / Course</span>
                <strong>{{ $appointment->serviceRequest?->student_number ?: 'N/A' }} · {{ $appointment->serviceRequest?->course ?: 'N/A' }}</strong>
            </div>
            <div class="col-md-4">
                <span class="text-muted small d-block">Course / Section</span>
                <strong>{{ $appointment->serviceRequest?->courseLabel() ?: 'N/A' }}{{ $appointment->serviceRequest?->year_section ? ' / '.$appointment->serviceRequest->year_section : '' }}</strong>
            </div>
            <div class="col-md-4">
                <span class="text-muted small d-block">Status</span>
                <span class="badge text-bg-success">{{ $appointment->status }}</span>
            </div>
            <div class="col-md-4">
                <span class="text-muted small d-block">Reference Code</span>
                <code>{{ $appointment->serviceRequest?->reference ?? $appointment->request_code }}</code>
            </div>
            <div class="col-md-4">
                <span class="text-muted small d-block">Date</span>
                <strong>{{ $appointment->response?->created_at?->timezone('Asia/Manila')->format('M d, Y g:i A') ?? 'N/A' }}</strong>
            </div>
            <div class="col-md-4">
                <span class="text-muted small d-block">Verified By</span>
                <span>{{ $appointment->verifier?->name ?: 'Guidance Staff' }}</span>
            </div>
        </div>

        <dl class="row g-3 mb-4 no-print" aria-label="Evaluation history">
            <div class="col-md-4"><dt class="small text-muted">Reviewed by</dt><dd>{{ $appointment->reviewed_at ? ($appointment->reviewer?->name ?: 'Not recorded') : 'Not yet confirmed' }}</dd></div>
            <div class="col-md-4"><dt class="small text-muted">Reviewed on</dt><dd>{{ $appointment->reviewed_at?->timezone('Asia/Manila')->format('M d, Y g:i A') ?? 'Not recorded' }}</dd></div>
            <div class="col-md-4"><dt class="small text-muted">Archived on</dt><dd>{{ $appointment->archived_at?->timezone('Asia/Manila')->format('M d, Y g:i A') ?? 'Not recorded' }}</dd></div>
        </dl>

        @php
            $summary = $appointment->response?->score_summary ?? [];
            $tests = $appointment->response?->testSummaries() ?? [];
        @endphp

        <div class="mt-4 pt-4 border-top">
            <h3 class="h5">Raw Item Choices</h3>
            <div class="raw-item-grid">
                @foreach($tests as $testKey => $testData)
                    @php
                        $rawAnswers = $appointment->response->answers[$testKey] ?? (!$appointment->test_types ? $appointment->response->answers : []);
                        $rawItemCount = $testData['total_items'] ?? count($rawAnswers);
                        $rawInstrumentLabel = [
                            'dass21' => 'DASS-21',
                            'phq9' => 'PHQ-9',
                            'gad7' => 'GAD-7',
                            'career' => 'RIASEC',
                        ][$testKey] ?? null;
                    @endphp
                    <div class="raw-item-group">
                        <h4 class="h6 fw-bold text-uppercase mb-1" id="raw-items-{{ $testKey }}">
                            {{ \App\Services\GuidanceTestScoringService::LABELS[$testKey] ?? $testKey }}@if($rawInstrumentLabel) <span class="text-primary">&mdash; {{ $rawInstrumentLabel }}</span>@endif
                        </h4>
                        <p class="small text-muted mb-2">{{ $rawItemCount }} items</p>
                        <div class="raw-item-scroll" tabindex="0" role="region" aria-labelledby="raw-items-{{ $testKey }}">
                            <table class="table table-sm table-bordered mb-0">
                                <thead><tr><th scope="col">Item</th><th scope="col">Selected choice</th></tr></thead>
                                <tbody>
                                    @for($item = 1; $item <= $rawItemCount; $item++)
                                        <tr><th scope="row" class="fw-normal">{{ $item }}</th><td>{{ $rawAnswers[$item] ?? 'Unanswered' }}</td></tr>
                                    @endfor
                                </tbody>
                            </table>
                        </div>
                    </div>
                @endforeach
            </div>
        </div>

        <h3 class="h5 mt-4 pt-4 border-top mb-3 fw-bold text-primary">Assessment Rubric &amp; Interpretation</h3>

        @if(empty($tests))
            <div class="alert alert-info">No score summary available for this appointment.</div>
        @else
            @php
                $rubricOrder = array_keys($tests);
                $dassPosition = array_search('dass21', $rubricOrder, true);
                $gadPosition = array_search('gad7', $rubricOrder, true);
                if ($dassPosition !== false && $gadPosition !== false) {
                    [$rubricOrder[$dassPosition], $rubricOrder[$gadPosition]] = [$rubricOrder[$gadPosition], $rubricOrder[$dassPosition]];
                }
                $rubricTests = [];
                foreach ($rubricOrder as $testKey) $rubricTests[$testKey] = $tests[$testKey];
            @endphp
            @foreach($rubricTests as $testKey => $testData)
                @php
                    $testLabel = \App\Services\GuidanceTestScoringService::LABELS[$testKey] ?? strtoupper($testKey);
                    $instrumentLabel = [
                        'dass21' => 'DASS-21',
                        'phq9' => 'PHQ-9',
                        'gad7' => 'GAD-7',
                    ][$testKey] ?? null;
                @endphp
                <div class="card bg-light border mb-4">
                    <div class="card-header bg-white d-flex justify-content-between align-items-center">
                        <strong class="text-uppercase">
                            {{ $testLabel }}@if($instrumentLabel) <span class="text-primary">&mdash; {{ $instrumentLabel }}</span>@endif
                        </strong>
                        @if(isset($testData['completion']))
                            <span class="badge {{ $testData['completion'] === 'Completed' ? 'text-bg-success' : 'text-bg-warning' }}">
                                {{ $testData['completion'] }} ({{ $testData['answered_items'] ?? 0 }}/{{ $testData['total_items'] ?? 0 }} items)
                            </span>
                        @endif
                    </div>
                    <div class="card-body">
                        @if($testKey === 'dass21' && isset($testData['scores']))
                            <div class="row g-3">
                                @foreach(['depression' => 'Depression', 'anxiety' => 'Anxiety', 'stress' => 'Stress'] as $scale => $label)
                                    @php
                                        $score = $testData['scores'][$scale] ?? 0;
                                        $interp = $testData['interpretation'][$scale] ?? 'Normal';
                                        $badgeColor = match($interp) {
                                            'Normal' => 'success',
                                            'Mild' => 'info',
                                            'Moderate' => 'warning',
                                            'Severe' => 'danger',
                                            'Extremely Severe' => 'dark',
                                            default => 'secondary'
                                        };
                                    @endphp
                                    <div class="col-md-4">
                                        <div class="border rounded p-3 bg-white h-100">
                                            <div class="text-muted small">{{ $label }} Scale</div>
                                            <div class="fs-4 fw-bold my-1">{{ $score }}</div>
                                            <span class="badge text-bg-{{ $badgeColor }} fs-6">{{ $interp }}</span>
                                        </div>
                                    </div>
                                @endforeach
                            </div>
                        @elseif(in_array($testKey, ['gad7', 'phq9']) && isset($testData['scores']['total']))
                            @php
                                $total = $testData['scores']['total'];
                                $severity = $testData['interpretation']['severity'] ?? 'N/A';
                                $badgeColor = match($severity) {
                                    'Minimal' => 'success',
                                    'Mild' => 'info',
                                    'Moderate' => 'warning',
                                    'Moderately Severe', 'Severe' => 'danger',
                                    default => 'secondary'
                                };
                            @endphp
                            <div class="row g-3">
                                <div class="col-md-6">
                                    <div class="border rounded p-3 bg-white">
                                        <div class="text-muted small">Total Score</div>
                                        <div class="fs-3 fw-bold">{{ $total }} <span class="fs-6 text-muted">/ {{ $testKey === 'gad7' ? 21 : 27 }}</span></div>
                                    </div>
                                </div>
                                <div class="col-md-6">
                                    <div class="border rounded p-3 bg-white">
                                        <div class="text-muted small">Clinical Severity Level</div>
                                        <span class="badge text-bg-{{ $badgeColor }} fs-6 mt-1">{{ $severity }}</span>
                                    </div>
                                </div>
                            </div>
                        @elseif($testKey === 'career' && isset($testData['scores']))
                            <p><strong>Top RIASEC Traits:</strong> {{ $testData['interpretation']['top_traits'] }}</p>
                            <table class="table table-sm"><thead><tr><th>Interest trait</th><th>Rating (1–5)</th><th>Interpretation</th></tr></thead><tbody>
                            @foreach($testData['scores'] as $trait => $score)<tr><td>{{ $trait }}</td><td>{{ $score }}</td><td>{{ $testData['interpretation'][$trait] }}</td></tr>@endforeach
                            </tbody></table><p class="small text-muted">{{ $testData['interpretation']['review'] }}</p>
                        @elseif($testKey === 'bfpi' && isset($testData['scores']))
                            <div class="row g-3">
                                @foreach($testData['scores'] as $trait => $mean)
                                    @php
                                        $rawSum = $testData['raw_sums'][$trait] ?? null;
                                        $interp = $testData['interpretation'][$trait] ?? 'Average';
                                        $badgeColor = match($interp) {
                                            'Very High' => 'success',
                                            'High' => 'primary',
                                            'Average' => 'info',
                                            'Low' => 'warning',
                                            'Very Low' => 'secondary',
                                            default => 'dark'
                                        };
                                    @endphp
                                    <div class="col-md-4 col-sm-6">
                                        <div class="border rounded p-3 bg-white h-100 shadow-sm">
                                            <div class="text-muted small fw-bold text-uppercase">{{ $trait }}</div>
                                            <div class="fs-4 fw-bold my-1 text-primary">
                                                {{ number_format($mean, 2) }}
                                                @if($rawSum !== null)
                                                    <span class="fs-6 text-muted fw-normal">(Sum: {{ $rawSum }})</span>
                                                @endif
                                            </div>
                                            <span class="badge text-bg-{{ $badgeColor }} fs-6">{{ $interp }}</span>
                                        </div>
                                    </div>
                                @endforeach
                            </div>
                        @else
                            <div class="text-muted">
                                {{ $testData['interpretation']['review'] ?? 'Recorded for counselor review.' }}
                            </div>
                        @endif
                    </div>
                </div>
            @endforeach
        @endif

        @if(array_intersect(['dass21', 'phq9', 'gad7'], array_keys($tests)))
            <p class="small text-muted">Psychological Assessment scores shown above are raw subscale sums (0–21), classified using raw-score cutoffs. Screening severity is for counselor review.</p>
        @endif

        <section class="hard-copy-packet">
            @php
                foreach ($tests as $testKey => $testData) {
            @endphp
                @php
                    $definition = app(\App\Services\GuidanceTestScoringService::class)->answerSheetDefinition($testKey);
                    $rawAnswers = $appointment->response->answers[$testKey] ?? (!$appointment->test_types ? $appointment->response->answers : []);
                    $itemCount = $testData['total_items'] ?? $definition['items'];
                    $instrument = ['dass21' => 'DASS-21', 'phq9' => 'PHQ-9', 'gad7' => 'GAD-7', 'bfpi' => 'BFPI', 'career' => 'RIASEC'][$testKey] ?? strtoupper($testKey);
                @endphp
                <article class="hard-copy-test">
                    <div class="hard-copy-heading">
                        <div><div class="small text-uppercase">Guidance and Counseling Services Office</div><h3>Recorded Digital Answer Sheet — {{ $instrument }}</h3></div>
                        <div class="text-end small">Date: {{ $appointment->response?->created_at?->timezone('Asia/Manila')->format('M d, Y') ?? 'N/A' }}</div>
                    </div>
                    <div class="hard-copy-profile">
                        <span><b>Name:</b> {{ $appointment->applicant->full_name }}</span>
                        <span><b>Course / Section:</b> {{ $appointment->serviceRequest?->courseLabel() ?: 'N/A' }}{{ $appointment->serviceRequest?->year_section ? ' / '.$appointment->serviceRequest->year_section : '' }}</span>
                        <span><b>Student Number:</b> {{ $appointment->serviceRequest?->student_number ?: 'N/A' }}</span>
                    </div>
                    <h4 class="hard-copy-answer-title">Recorded Answer Sheet</h4>
                    @if(in_array($testKey, ['phq9', 'gad7'], true))
                        <p><strong>{{ $testKey === 'phq9' ? 'Question 10' : 'Addition Question' }}:</strong> {{ isset($rawAnswers['difficulty_rating']) ? \App\Services\GuidanceTestScoringService::difficultyLabel((int) $rawAnswers['difficulty_rating']) : 'Unanswered' }}</p>
                    @endif
                    <table class="hard-copy-answer-sheet">
                        <thead><tr><th>Item</th>@foreach($definition['choices'] as $choice => $choiceLabel)<th>{{ $choice }}</th>@endforeach</tr></thead>
                        <tbody>@for($item = 1; $item <= $itemCount; $item++)<tr><td>{{ $item }}</td>@foreach($definition['choices'] as $choice => $choiceLabel)<td class="{{ isset($rawAnswers[$item]) && (string) $rawAnswers[$item] === (string) $choice ? 'selected' : '' }}">{{ isset($rawAnswers[$item]) && (string) $rawAnswers[$item] === (string) $choice ? '●' : '○' }}</td>@endforeach</tr>@endfor</tbody>
                    </table>
                </article>
            @php
                }
            @endphp
        </section>
        @php $isPersonality = $appointment->isPersonality(); @endphp
        <div class="mt-4 pt-4 border-top">
            @if($appointment->status === 'Under review' && !$appointment->is_archived && !$appointment->archived_at)
                @include('guidance.partials.counselor-evaluation')
                <div class="d-none d-print-block">
                    @if($appointment->administeredByName())<div class="mb-2"><strong>Administered By:</strong> {{ $appointment->administeredByName() }}</div>@endif
                    <div class="mb-2"><strong>Interpreted By:</strong> {{ \App\Models\GuidanceSetting::valueOf('counselor_name') ?: 'Licensed Guidance Counselor, PRC License / Guidance Office Seal' }}</div>
                    @if($appointment->interpretationText())<div class="mb-2"><strong>Interpretation:</strong> {{ $appointment->interpretationText() }}</div>@endif
                    <h4 class="h6 fw-bold">{{ $isPersonality ? 'Counselor Remarks:' : 'Counselor Remarks & Recommendations:' }}</h4>
                    <div style="white-space: pre-line;">{{ $appointment->remarks }}</div>
                    @if(!$isPersonality && filled($appointment->recommendations))
                        <div><strong>Recommendation:</strong> {{ $appointment->recommendations }}</div>
                    @endif
                </div>
                @if(session('success'))
                    <div class="alert alert-success py-2 no-print" role="status">{{ session('success') }}</div>
                @endif
            @else
            <div class="d-flex justify-content-between align-items-center gap-3 mb-2">
                <h4 class="h6 fw-bold mb-0">{{ $isPersonality ? 'Counselor Remarks:' : 'Counselor Remarks & Recommendations:' }}</h4>
                @if(!$appointment->is_archived && !$appointment->archived_at)
                <button class="btn btn-sm btn-outline-primary no-print" type="button"
                        data-bs-toggle="collapse" data-bs-target="#counselor-remarks-form"
                        aria-expanded="{{ $errors->hasAny($isPersonality ? ['administered_by', 'remarks'] : ['interpretation', 'remarks', 'recommendations']) ? 'true' : 'false' }}"
                        aria-controls="counselor-remarks-form">
                    <i class="bi bi-pencil-square me-1" aria-hidden="true"></i> Edit remarks
                </button>
                @endif
            </div>

            @if(session('success'))
                <div class="alert alert-success py-2 no-print" role="status">{{ session('success') }}</div>
            @endif

            <div class="border rounded p-3 bg-light mb-3" style="min-height: 80px;">
                @if($appointment->administeredByName() || $appointment->interpretationText() || filled($appointment->remarks) || (!$isPersonality && filled($appointment->recommendations)))
                    @if($appointment->administeredByName())
                        <div class="mb-2"><strong>Administered By:</strong> {{ $appointment->administeredByName() }}</div>
                    @endif
                    <div class="mb-2"><strong>Interpreted By:</strong> {{ \App\Models\GuidanceSetting::valueOf('counselor_name') ?: 'Licensed Guidance Counselor, PRC License / Guidance Office Seal' }}</div>
                    @if($appointment->interpretationText())
                        <div class="mb-2"><strong>Interpretation:</strong> <span style="white-space: pre-line;">{{ $appointment->interpretationText() }}</span></div>
                    @endif
                    @if(filled($appointment->remarks))
                        <div class="mb-2" style="white-space: pre-line;">{{ $appointment->remarks }}</div>
                    @endif
                    @if(!$isPersonality && filled($appointment->recommendations))
                        <div><strong>Recommendation:</strong> <span style="white-space: pre-line;">{{ $appointment->recommendations }}</span></div>
                    @endif
                @else
                    <p class="text-muted mb-0 small fst-italic">No counselor remarks have been filed yet.</p>
                @endif
            </div>

            @if(!$appointment->is_archived && !$appointment->archived_at)
            <div id="counselor-remarks-form" class="collapse {{ $errors->hasAny($isPersonality ? ['administered_by', 'remarks'] : ['administered_by', 'interpretation', 'remarks', 'recommendations']) ? 'show' : '' }} no-print mb-4">
                <form method="POST" action="{{ route(auth()->user()->role.'.guidance-appointments.evaluate', $appointment) }}" class="border rounded p-3">
                    @csrf
                    <input type="hidden" name="action" value="save">
                    <div class="mb-3">
                        <label for="counselor-administered-by" class="form-label fw-semibold">Administered By</label>
                        <select id="counselor-administered-by" name="administered_by" class="form-select @error('administered_by') is-invalid @enderror">
                            <option value="">Select who administered the test</option>
                            @foreach(\App\Models\GuidanceAppointment::ADMINISTERED_BY_OPTIONS as $key => $option)
                                <option value="{{ $key }}" @selected(old('administered_by', $appointment->administered_by) === $key)>{{ $option }}</option>
                            @endforeach
                        </select>
                        @error('administered_by')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                    @if($appointment->test_category === 'psychological')
                    <div class="mb-3">
                        <label for="counselor-interpretation" class="form-label fw-semibold">Interpretation</label>
                        <select id="counselor-interpretation" name="interpretation" class="form-select @error('interpretation') is-invalid @enderror">
                            <option value="">Select an interpretation</option>
                            @foreach($appointment->interpretationOptions() as $key => $option)
                                <option value="{{ $key }}" @selected(old('interpretation', $appointment->interpretation) === $key)>{{ $option }}</option>
                            @endforeach
                        </select>
                        @error('interpretation')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                    @endif
                    <div class="mb-3">
                        <label for="counselor-remarks" class="form-label fw-semibold">Remarks</label>
                        <textarea id="counselor-remarks" name="remarks" rows="4" maxlength="5000"
                                  class="form-control @error('remarks') is-invalid @enderror"
                                  placeholder="Add clinical notes, observations, or follow-up details...">{{ old('remarks', $appointment->remarks) }}</textarea>
                        @error('remarks')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                    @unless($isPersonality)
                    <div class="mb-3">
                        <label for="counselor-recommendations" class="form-label fw-semibold">Recommendation</label>
                        <textarea id="counselor-recommendations" name="recommendations" rows="2" maxlength="500"
                                  class="form-control @error('recommendations') is-invalid @enderror"
                                  placeholder="Add the recommended action or disposition...">{{ old('recommendations', $appointment->recommendations) }}</textarea>
                        @error('recommendations')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                    @endunless
                    <div class="d-flex justify-content-end gap-2">
                        <button type="button" class="btn btn-outline-secondary" data-bs-toggle="collapse" data-bs-target="#counselor-remarks-form">Cancel</button>
                        <button type="submit" class="btn btn-primary">Save remarks</button>
                    </div>
                </form>
            </div>
            @else
                @include('guidance.partials.counselor-evaluation')
            @endif

            @endif

            <div class="row pt-4 text-center">
                <div class="col-6 offset-6">
                    <div style="border-top: 1px solid #333; width: 220px; margin: 0 auto 4px auto;"></div>
                    <div class="fw-bold small">Licensed Guidance Counselor</div>
                    <div class="text-muted small">PRC License / Guidance Office Seal</div>
                </div>
            </div>
        </div>
    </div>
</div>

<style>
.raw-item-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(min(100%, 240px), 1fr)); gap: 1rem; align-items: start; }
.raw-item-group { min-width: 0; break-inside: avoid; }
.raw-item-group h4 { font-size: .85rem; line-height: 1.5; }
.raw-item-group .table > :not(caption) > * > * { padding: .35rem .6rem; overflow-wrap: anywhere; }
.raw-item-scroll { max-height: 360px; overflow: auto; }
.raw-item-scroll thead th { position: sticky; top: 0; z-index: 1; background: #f5f7fb; }
.raw-item-scroll:focus-visible { outline: 2px solid #0d6efd; outline-offset: 2px; }
.hard-copy-packet { display: none; }
@media print {
    .raw-item-scroll { max-height: none; overflow: visible; }
    .raw-item-scroll thead th { position: static; }
    .no-print, nav, header, footer, .sidebar { display: none !important; }
    body { background: #fff !important; margin: 0; padding: 0; font-size: 12pt; }
    .print-card { border: none !important; box-shadow: none !important; }
    .hard-copy-packet { display: block; }
    .hard-copy-test { break-before: page; page-break-before: always; font-size: 10pt; color: #000; }
    .hard-copy-heading { display: flex; justify-content: space-between; align-items: flex-start; border-bottom: 2px solid #111; padding-bottom: 8px; margin-bottom: 10px; }
    .hard-copy-heading h3 { font-size: 15pt; margin: 3px 0 0; }
    .hard-copy-profile { display: grid; grid-template-columns: 1fr 1fr; gap: 6px 18px; padding: 8px 0; border-bottom: 1px solid #777; }
    .hard-copy-profile span:last-child { grid-column: span 2; }
    .hard-copy-instruction { margin: 10px 0; font-style: italic; }
    .hard-copy-answer-title { font-size: 12pt; margin: 14px 0 5px; }
    .hard-copy-answer-sheet { width: 100%; border-collapse: collapse; text-align: center; font-size: 9pt; }
    .hard-copy-answer-sheet th, .hard-copy-answer-sheet td { border: 1px solid #444; padding: 3px 5px; }
    .hard-copy-answer-sheet th { background: #eee !important; -webkit-print-color-adjust: exact; print-color-adjust: exact; }
    .hard-copy-answer-sheet .selected { background: #d9d9d9 !important; font-weight: 700; -webkit-print-color-adjust: exact; print-color-adjust: exact; }
}
</style>
@endsection
