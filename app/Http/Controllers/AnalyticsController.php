<?php

namespace App\Http\Controllers;

use App\Models\GuidanceAppointment;
use App\Models\GuidanceSetting;
use App\Models\GuidanceTestResponse;
use App\Models\GuidanceTestBatch;
use App\Models\ServiceRequest;
use App\Services\AnalyticsDashboardService;
use App\Services\GuidanceAnalyticsService;
use App\Services\GuidanceAssessmentSessionService;
use App\Services\GuidanceTestScoringService;
use App\Support\CourseCatalog;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class AnalyticsController extends Controller
{
    /** Render Guidance analytics summaries and record exports. */
    public function exportReport(Request $request)
    {
        $filters = $request->validate([
            'format' => ['nullable', Rule::in(['html', 'pdf', 'docx', 'csv'])],
            'type' => ['nullable', Rule::in(['summary', 'records'])],
            'auto_print' => ['nullable', 'boolean'],
            'course' => ['prohibited'], 'status' => ['prohibited'],
        ]);
        $format = $filters['format'] ?? 'html';
        $fallback = route($request->user()->role.'.exports.index');
        try {
            $metrics = $this->compileExecutiveMetrics();
            $dashboard = app(AnalyticsDashboardService::class);
            $metrics['actionCenter'] = $dashboard->actionCenterCounts();
            $metrics['documentFees'] = $dashboard->documentFeeAnalytics();
            $records = collect();
            $columns = ['Metric', 'Value'];
            if (($filters['type'] ?? 'summary') === 'records') {
                $columns = ['Reference', 'Name', 'Student ID', 'Gender', 'Course', 'Service / Assessment', 'O.R. Number', 'O.R. Date', 'Status', 'Intervention Status', 'Scores / Interpretation', 'Date'];
                foreach (GuidanceAppointment::with(['applicant', 'serviceRequest', 'response', 'batch', 'sourceBatch'])->orderBy('guidance_appointment_id')->get() as $r) {
                    $records->push([$r->reference ?: '-', trim(($r->last_name ?? '').', '.($r->first_name ?? '').' '.($r->middle_name ?? ''), ' ,') ?: 'N/A', $r->student_number ?? '-', $r->applicant?->gender ?? $r->serviceRequest?->gender ?? '-', $r->courseLabel(), $r->testLabel(), $r->or_number ?? $r->serviceRequest?->or_number ?? '-', $r->or_date?->format('Y-m-d') ?? $r->serviceRequest?->or_date?->format('Y-m-d') ?? '-', $r->status ?? '-', $r->counseling_status ?? 'Pending Review', $this->exportMetricText($r->response?->testSummaries() ?? []), $r->created_at?->format('Y-m-d') ?? '-']);
                }
                foreach (ServiceRequest::whereIn('service', ['good-moral', 'exit-form'])->get() as $r) {
                    $records->push([$r->reference ?? '-', trim(($r->last_name ?? '').', '.($r->first_name ?? ''), ' ,') ?: 'N/A', $r->student_number ?: '-', $r->gender ?? '-', $r->courseLabel(), ServiceRequest::SERVICES[$r->service] ?? 'Document', $r->or_number ?? '-', $r->or_date?->format('Y-m-d') ?? '-', $r->status ?? '-', 'N/A', $r->purpose ?: '-', $r->created_at?->format('Y-m-d') ?? '-']);
                }
            } elseif (($metrics['totalRequests'] ?? 0) > 0) {
                $appendMetric = function (string $label, $value) use (&$appendMetric, $records): void {
                    if (is_array($value) && $value !== []) {
                        foreach ($value as $key => $child) $appendMetric($label.' / '.\Illuminate\Support\Str::headline((string) $key), $child);
                    } else {
                        $records->push([$label, is_array($value) ? '-' : (string) ($value ?? '-')]);
                    }
                };
                foreach ($metrics as $key => $value) {
                    if (in_array($key, ['guidanceOnly', 'role', 'officialPrograms'], true)) continue;
                    $appendMetric(\Illuminate\Support\Str::headline($key), $value);
                }
            }
            if ($records->isEmpty()) return redirect($fallback)->with('error', 'No eligible records found for the selected filters.');
            $document = [
                'view' => 'exports.guidance-analytics',
                'reportType' => $filters['type'] ?? 'summary',
                'title' => ($filters['type'] ?? 'summary') === 'records' ? 'Guidance Testing and Services Records Report' : 'Guidance Analytics Summary',
                'office' => 'Guidance and Counseling Office',
                'metadata' => ['Academic Year' => GuidanceSetting::valueOf('academic_year', date('Y').'-'.(date('Y') + 1)), 'Guidance / Documents' => 'All batches and requests', 'Date Generated' => now()->timezone('Asia/Manila')->format('F j, Y g:i A').' (Asia/Manila)', 'Active Filters' => 'Guidance / Documents: All'],
                'summary' => [], 'certificates' => [], 'orientation' => 'portrait', 'columns' => $columns, 'rows' => $records,
                'format' => $format, 'autoPrint' => (bool) ($filters['auto_print'] ?? false),
            ];
            $document['reportSections'] = $document['reportType'] === 'summary'
                ? $records->groupBy(fn ($row) => str_contains($row[0], ' / ') ? \Illuminate\Support\Str::before($row[0], ' / ') : 'Overview')
                : collect();
            if ($format === 'html' && $request->boolean('preview')) {
                $document['autoPrint'] = false;

                return response()->view('exports.preview', ['document' => $document])
                    ->header('Cache-Control', 'private, no-store');
            }
            $bytes = app(\App\Services\DocumentExportService::class)->render($document, $format);
            $mime = match ($format) { 'pdf' => 'application/pdf', 'docx' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document', 'csv' => 'text/csv; charset=UTF-8', default => 'text/html; charset=UTF-8' };
            $headers = ['Content-Type' => $mime, 'Cache-Control' => 'private, no-store'];
            if ($format !== 'html') $headers['Content-Disposition'] = ($format === 'pdf' ? 'inline' : 'attachment').'; filename="DMSGTA-guidance-analytics-'.now()->format('Y-m-d').'.'.$format.'"';

            return response($bytes, 200, $headers);
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::error('Guidance analytics export failed', ['exception' => $e]);

            return redirect($fallback)->with('error', 'Unable to generate the document. Please contact the system administrator or try another format.');
        }
    }

    private function exportMetricText(array $values, string $prefix = ''): string
    {
        $parts = [];
        foreach ($values as $key => $value) {
            $label = $prefix.\Illuminate\Support\Str::headline((string) $key);
            $parts[] = is_array($value) ? $this->exportMetricText($value, $label.' / ') : $label.': '.(string) ($value ?? '-');
        }

        return implode('; ', $parts) ?: '-';
    }

    /**
     * Sub-module tab analytics (Psychological, Personality, Career).
     */
    public function index(Request $request, GuidanceAnalyticsService $analytics, GuidanceAssessmentSessionService $sessions)
    {
        $sessions->expireDue();

        $moduleKey = $request->route('module', 'psychological');
        if (!array_key_exists($moduleKey, GuidanceAnalyticsService::MODULE_SCALES)) {
            $moduleKey = 'psychological';
        }
        $module = \App\Http\Controllers\PsychologicalRequestController::MODULES[$moduleKey];
        $filters = $request->validate(['course' => ['nullable', Rule::in(array_keys(CourseCatalog::allOptions()))]]);
        $course = $filters['course'] ?? null;

        $data = [
            'moduleKey'     => $moduleKey,
            'module'        => $module,
            'distributions' => $analytics->distributions($moduleKey, $course),
            'totals'        => $analytics->totals($moduleKey, $course),
            'sectionTotals' => $analytics->sectionTotals($moduleKey, $course),
            'flags'         => $analytics->redFlags($moduleKey, $course)->paginate(20)->withQueryString(),
        ];

        if ($request->expectsJson()) {
            return response()->json(['html' => view('guidance.analytics-data', $data)->render()]);
        }
        return view('guidance.analytics', $data);
    }

    /** Download the filtered BFPI Assessment Summary as an Excel or Word report. */
    public function exportAssessmentSummary(Request $request, string $format)
    {
        abort_unless(in_array($format, ['xlsx', 'docx'], true), 404);
        $filters = $request->validate([
            'batch_id' => ['nullable', 'integer'],
            'date_from' => ['nullable', 'date'],
            'date_to' => ['nullable', 'date', 'after_or_equal:date_from'],
            'assessment' => ['nullable', 'string', 'max:80'],
        ]);
        $assessment = ($filters['assessment'] ?? '') ?: 'BFPI';
        $psychologicalTests = ['dass21', 'phq9', 'gad7'];
        $testForLabel = ['DASS-21' => 'dass21', 'PHQ-9' => 'phq9', 'GAD-7' => 'gad7'];
        if (!in_array($assessment, ['BFPI', 'Career Test', 'Psychological Test', ...array_keys($testForLabel)], true)) {
            return back()->with('error', 'Select BFPI, Career Test, or Psychological Test before exporting.');
        }

        $query = GuidanceAppointment::query()->with('response')->whereHas('response');
        if (!empty($filters['batch_id'])) $query->where(fn ($q) => $q->where('batch_id', $filters['batch_id'])->orWhere('source_batch_id', $filters['batch_id']));
        if (!empty($filters['date_from'])) $query->whereHas('response', fn ($q) => $q->whereDate('created_at', '>=', $filters['date_from']));
        if (!empty($filters['date_to'])) $query->whereHas('response', fn ($q) => $q->whereDate('created_at', '<=', $filters['date_to']));

        if ($assessment !== 'BFPI') {
            return $this->exportGeneralAssessmentSummary($query->get(), $assessment, $testForLabel, $psychologicalTests, $format);
        }

        $rows = [];
        foreach ($query->get() as $appointment) {
            $summary = $appointment->response->testSummaries()['bfpi'] ?? null;
            if (!$summary) continue;
            $neuroticism = $summary['interpretation']['Neuroticism'] ?? null;
            $rows[] = [
                count($rows) + 1,
                trim(implode(' ', array_filter([$appointment->first_name, $appointment->middle_name, $appointment->last_name]))) ?: '—',
                $this->bfpiScoreLabel($summary['interpretation']['Openness'] ?? null),
                $this->bfpiScoreLabel($summary['interpretation']['Conscientiousness'] ?? null),
                $this->bfpiScoreLabel($summary['interpretation']['Extraversion'] ?? null),
                $this->bfpiScoreLabel($summary['interpretation']['Agreeableness'] ?? null),
                $this->bfpiScoreLabel($neuroticism),
                in_array($neuroticism, ['Low', 'Very Low'], true) ? 'For Psychosocial Intervention' : '',
                '',
            ];
        }

        $generatedAt = now()->timezone('Asia/Manila')->format('m/d/Y');
        $bytes = app(\App\Services\AssessmentSummaryExportService::class)->render($generatedAt, $rows, $format);
        $mime = $format === 'xlsx'
            ? 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'
            : 'application/vnd.openxmlformats-officedocument.wordprocessingml.document';

        return response($bytes, 200, [
            'Content-Type' => $mime,
            'Content-Disposition' => 'attachment; filename="BFPI-assessment-summary-'.now()->format('Y-m-d').'.'.$format.'"',
            'Cache-Control' => 'private, no-store',
        ]);
    }

    private function bfpiScoreLabel(?string $interpretation): string
    {
        return match ($interpretation) {
            'Very High' => 'VH',
            'High' => 'H',
            'Average' => 'A',
            'Low' => 'L',
            'Very Low' => 'VL',
            default => $interpretation ?: '—',
        };
    }

    private function exportGeneralAssessmentSummary(iterable $appointments, string $assessment, array $testForLabel, array $psychologicalTests, string $format)
    {
        $rows = [];
        foreach ($appointments as $appointment) {
            $summaries = $appointment->response->testSummaries();
            $name = trim(implode(' ', array_filter([$appointment->first_name, $appointment->middle_name, $appointment->last_name]))) ?: '—';
            $date = $appointment->response->created_at?->timezone('Asia/Manila')->format('M d, Y') ?? '—';

            if ($assessment === 'Career Test') {
                $summary = $summaries['career'] ?? null;
                if (!$summary) continue;
                $rows[] = [count($rows) + 1, $name, $this->assessmentSummaryValues($summary['scores'] ?? []), $this->assessmentSummaryValues($summary['interpretation'] ?? []), $date];
                continue;
            }

            $tests = $assessment === 'Psychological Test' ? $psychologicalTests : [$testForLabel[$assessment]];
            $scoreParts = [];
            $interpretationParts = [];
            foreach ($tests as $test) {
                if (!isset($summaries[$test])) continue;
                $label = GuidanceTestScoringService::LABELS[$test] ?? strtoupper($test);
                $scoreParts[] = $label.': '.$this->assessmentSummaryValues($summaries[$test]['scores'] ?? []);
                $interpretationParts[] = $label.': '.$this->assessmentSummaryValues($summaries[$test]['interpretation'] ?? []);
            }
            if ($scoreParts === []) continue;
            $rows[] = [count($rows) + 1, $name, implode(' | ', $scoreParts), implode(' | ', $interpretationParts), $date];
        }

        $titles = [
            'Career Test' => 'CAREER TEST ASSESSMENT SUMMARY',
            'Psychological Test' => 'PSYCHOLOGICAL TEST ASSESSMENT SUMMARY',
            'DASS-21' => 'DASS-21 ASSESSMENT SUMMARY',
            'PHQ-9' => 'PHQ-9 ASSESSMENT SUMMARY',
            'GAD-7' => 'GAD-7 ASSESSMENT SUMMARY',
        ];
        $title = $titles[$assessment];
        $generatedAt = now()->timezone('Asia/Manila')->format('m/d/Y');
        $bytes = app(\App\Services\AssessmentSummaryExportService::class)->renderGeneral($generatedAt, $title, $rows, $format);
        $mime = $format === 'xlsx'
            ? 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'
            : 'application/vnd.openxmlformats-officedocument.wordprocessingml.document';

        return response($bytes, 200, [
            'Content-Type' => $mime,
            'Content-Disposition' => 'attachment; filename="'.\Illuminate\Support\Str::slug($assessment).'-assessment-summary-'.now()->format('Y-m-d').'.'.$format.'"',
            'Cache-Control' => 'private, no-store',
        ]);
    }

    private function assessmentSummaryValues(array $values): string
    {
        return collect($values)
            ->reject(fn ($value, $key) => in_array($key, ['review', 'instrument_key'], true))
            ->map(fn ($value, $key) => ucfirst(str_replace('_', ' ', (string) $key)).': '.$value)
            ->join(' · ');
    }

    /**
     * Main Guidance Analytics Dashboard.
     */
    public function dashboard(Request $request, AnalyticsDashboardService $dashboardService)
    {
        $summaryFilters = $request->validate([
            'batch_id' => ['nullable', 'integer'],
            'date_from' => ['nullable', 'date'],
            'date_to' => ['nullable', 'date', 'after_or_equal:date_from'],
            'assessment' => ['nullable', 'string', 'max:80'],
        ]);
        $batchId = $summaryFilters['batch_id'] ?? null;
        $dateFrom = $summaryFilters['date_from'] ?? null;
        $dateTo = $summaryFilters['date_to'] ?? null;

        $requestsQuery = ServiceRequest::query()->whereIn('service', ['testing', 'good-moral', 'exit-form']);
        if ($batchId) $requestsQuery->where('batch_id', $batchId);
        if ($dateFrom) $requestsQuery->whereDate('created_at', '>=', $dateFrom);
        if ($dateTo) $requestsQuery->whereDate('created_at', '<=', $dateTo);
        $summaryItems = [];
        foreach ($requestsQuery->get(['service', 'tests', 'created_at']) as $serviceRequest) {
            $labels = $serviceRequest->service === 'testing'
                ? collect($serviceRequest->tests ?? [])->map(fn ($test) => GuidanceTestScoringService::LABELS[$test] ?? ucfirst(str_replace('-', ' ', $test)))
                : collect([['good-moral' => 'Good Moral Certificate', 'exit-form' => 'Exit Form'][$serviceRequest->service] ?? ucfirst($serviceRequest->service)]);
            foreach ($labels as $label) {
                $key = $label.'|'.$serviceRequest->created_at->format('Y-m');
                $summaryItems[$key] ??= ['label' => $label, 'month' => $serviceRequest->created_at->format('F Y'), 'count' => 0];
                $summaryItems[$key]['count']++;
            }
        }

        $appointmentQuery = GuidanceAppointment::query()->with(['applicant', 'response', 'batch', 'sourceBatch'])->whereHas('response');
        if ($batchId) $appointmentQuery->where(fn ($q) => $q->where('batch_id', $batchId)->orWhere('source_batch_id', $batchId));
        if ($dateFrom) $appointmentQuery->whereHas('response', fn ($q) => $q->whereDate('created_at', '>=', $dateFrom));
        if ($dateTo) $appointmentQuery->whereHas('response', fn ($q) => $q->whereDate('created_at', '<=', $dateTo));
        $assessmentGroups = [];
        $assessmentOptions = [];
        foreach ($appointmentQuery->get() as $appointment) {
            $name = trim(implode(' ', array_filter([$appointment->first_name, $appointment->middle_name, $appointment->last_name]))) ?: '—';
            foreach ($appointment->response->testSummaries() as $test => $result) {
                $label = ['dass21' => 'DASS-21', 'phq9' => 'PHQ-9', 'gad7' => 'GAD-7', 'bfpi' => 'BFPI', 'career' => 'Career Test'][$test]
                    ?? (GuidanceTestScoringService::LABELS[$test] ?? strtoupper($test));
                $assessmentOptions[$label] = $label;
                $selectedAssessment = $summaryFilters['assessment'] ?? '';
                if ($selectedAssessment === 'Psychological Test' && !in_array($label, ['DASS-21', 'PHQ-9', 'GAD-7'], true)) continue;
                if ($selectedAssessment !== '' && $selectedAssessment !== 'Psychological Test' && $selectedAssessment !== $label) continue;
                $scores = $result['scores'] ?? [];
                $interpretations = $result['interpretation'] ?? [];
                unset($interpretations['review'], $interpretations['top_traits']);
                $assessmentGroups[$label][] = [
                    'name' => $name,
                    'date' => $appointment->response->created_at?->format('M d, Y'),
                    'scores' => collect($scores)->map(fn ($score, $key) => ucfirst(str_replace('_', ' ', $key)).': '.$score)->join(' · '),
                    'interpretation' => collect($interpretations)->map(fn ($value, $key) => ucfirst(str_replace('_', ' ', $key)).': '.$value)->join(' · '),
                ];
            }
        }
        $assessmentOptions['Psychological Test'] = 'Psychological Test';
        ksort($assessmentGroups);
        $profiler = new \App\Support\AnalyticsProfiler();
        $profiler->measure('expire_sessions', fn () => app(GuidanceAssessmentSessionService::class)->expireDue());
        $metrics = $profiler->measure('executive_metrics', fn () => $this->compileExecutiveMetrics());
        $metrics['summaryItems'] = collect($summaryItems)->values();
        $metrics['assessmentGroups'] = $assessmentGroups;
        $metrics['summaryBatches'] = GuidanceTestBatch::orderByDesc('created_at')->get(['batch_id', 'batch_name', 'course', 'test_type']);
        $metrics['summaryFilters'] = ['batchId' => $batchId, 'dateFrom' => $dateFrom, 'dateTo' => $dateTo, 'assessment' => $summaryFilters['assessment'] ?? ''];
        $metrics['assessmentOptions'] = collect($assessmentOptions)->sort()->values();

        // Merge service datasets: Action Center, Intervention, Proctoring Feed, Demographics, Document/Fee Analytics, Controls
        $metrics['actionCenter'] = $profiler->measure('action_center', fn () => $dashboardService->actionCenterCounts());
        $metrics['interventionFlags'] = $profiler->measure('intervention_flags', fn () => $dashboardService->redFlagIntervention(50));
        $metrics['proctoring'] = $profiler->measure('proctoring', fn () => $dashboardService->proctoringFeed());
        // These values were already calculated for the executive charts.
        $metrics['demographics'] = [
            'maleCount' => $metrics['maleCount'], 'femaleCount' => $metrics['femaleCount'],
            'programParticipation' => $metrics['programTestingVolume'], 'officialPrograms' => $metrics['officialPrograms'],
        ];
        $metrics['documentFees'] = $profiler->measure('document_fees', fn () => $dashboardService->documentFeeAnalytics());
        $metrics['controls'] = $profiler->measure('controls', fn () => $dashboardService->systemControls());
        return $profiler->measure('render', fn () => response()->view('admin.analytics', $metrics));
    }

    /**
     * Fetch Confidential Student Profile JSON breakdown for secure modal rendering.
     */
    public function confidentialProfile(int $responseId, AnalyticsDashboardService $dashboardService): JsonResponse
    {
        $data = $dashboardService->getConfidentialProfile($responseId);
        if (!$data) {
            return response()->json(['error' => 'Confidential profile record not found.'], 404);
        }

        return response()->json($data);
    }

    /**
     * Update Student Counseling / Intervention Status.
     */
    public function updateIntervention(Request $request, GuidanceAppointment $appointment, AnalyticsDashboardService $dashboardService): JsonResponse
    {
        $validated = $request->validate([
            'counseling_status' => ['required', 'string', Rule::in(['Pending Review', 'Counseling Scheduled', 'In Progress', 'Completed / Resolved', 'Declined'])],
            'counseling_notes'  => ['nullable', 'string', 'max:2000'],
        ]);

        $dashboardService->updateIntervention($appointment, $validated['counseling_status'], $validated['counseling_notes'] ?? null);

        return response()->json([
            'success' => true,
            'message' => 'Student counseling intervention status updated to ' . $validated['counseling_status'] . '.',
            'status'  => $validated['counseling_status'],
        ]);
    }

    /**
     * Staff remote proctoring action (Warn, Force Terminate).
     */
    public function proctorAction(Request $request, GuidanceAppointment $appointment, AnalyticsDashboardService $dashboardService): JsonResponse
    {
        $validated = $request->validate([
            'action' => ['required', 'string', Rule::in(['warn', 'force_terminate'])],
            'reason' => ['nullable', 'string', 'max:500'],
        ]);

        $result = $dashboardService->executeProctorAction($appointment, $validated['action'], $validated['reason'] ?? null);

        return response()->json($result);
    }

    /**
     * Toggle campus-wide emergency proctor override.
     */
    public function toggleProctorOverride(Request $request, AnalyticsDashboardService $dashboardService): JsonResponse
    {
        $isPaused = $dashboardService->toggleProctorOverride();

        return response()->json([
            'success'          => true,
            'proctoringPaused' => $isPaused,
            'message'          => $isPaused ? 'Campus-wide emergency proctor override enabled.' : 'Emergency proctor override disabled.',
        ]);
    }

    /**
     * Live stats polling endpoint for asynchronous dashboard sync.
     */
    public function liveStats(AnalyticsDashboardService $dashboardService): JsonResponse
    {
        return response()->json([
            'actionCenter' => $dashboardService->actionCenterCounts(),
            'proctoring'   => $dashboardService->proctoringFeed(),
            'controls'     => $dashboardService->systemControls(),
            'timestamp'    => now()->timezone('Asia/Manila')->format('h:i:s A'),
        ]);
    }

    /**
     * Export Guidance Analytics Summary as PDF.
     */
    public function exportPdf(Request $request, AnalyticsDashboardService $dashboardService)
    {
        $request->merge(['format' => 'pdf', 'type' => 'summary']);

        return $this->exportReport($request);
    }

    /**
     * Export Guidance Analytics Data as Excel-compatible CSV.
     */
    public function exportExcel(Request $request)
    {
        $request->merge(['format' => 'csv', 'type' => 'records']);

        return $this->exportReport($request);
    }

    /**
     * Compile Guidance testing, intervention, and document service metrics.
     */
    private function compileExecutiveMetrics(): array
    {
        // ── 1. Guidance Testing Services Analytics ──
        $psychologicalRequestsCount = ServiceRequest::where('service', 'psychological')->count()
            + GuidanceAppointment::where(function ($q) {
                $q->where('test_types', 'like', '%psychological%')
                  ->orWhere('test_types', 'like', '%dass21%')
                  ->orWhere('test_types', 'like', '%phq9%')
                  ->orWhere('test_types', 'like', '%gad7%')
                  ->orWhereNull('test_types');
            })->count();

        $personalityRequestsCount = ServiceRequest::where('service', 'personality')->count()
            + GuidanceAppointment::where(function ($q) {
                $q->where('test_types', 'like', '%personality%')
                  ->orWhere('test_types', 'like', '%bfpi%');
            })->count();

        $careerRequestsCount = ServiceRequest::where('service', 'career')->count()
            + GuidanceAppointment::where('test_types', 'like', '%career%')->count();

        $testingServicesTotal = $psychologicalRequestsCount + $personalityRequestsCount + $careerRequestsCount;
        $completedTests = GuidanceAppointment::where('status', 'Completed')->count();

        // Psychometric Severity Distributions & Red Flags
        $courseOptions = CourseCatalog::allOptions();
        $responses = GuidanceTestResponse::select(['guidance_test_response_id', 'guidance_appointment_id', 'applicant_id', 'score_summary', 'created_at'])
            ->with(['applicant', 'appointment.serviceRequest', 'appointment.applicant', 'appointment.batch', 'appointment.sourceBatch'])
            ->lazyById(200, 'guidance_test_response_id');

        $severityDistribution = [
            'Normal / Minimal' => 0,
            'Mild'             => 0,
            'Moderate'         => 0,
            'Severe'           => 0,
            'Extremely Severe' => 0,
        ];

        $scaleDistributions = [
            'dass21_depression' => ['Normal' => 0, 'Mild' => 0, 'Moderate' => 0, 'Severe' => 0, 'Extremely Severe' => 0],
            'dass21_anxiety'    => ['Normal' => 0, 'Mild' => 0, 'Moderate' => 0, 'Severe' => 0, 'Extremely Severe' => 0],
            'dass21_stress'     => ['Normal' => 0, 'Mild' => 0, 'Moderate' => 0, 'Severe' => 0, 'Extremely Severe' => 0],
            'phq9_mood'         => ['Minimal' => 0, 'Mild' => 0, 'Moderate' => 0, 'Moderately Severe' => 0, 'Severe' => 0],
            'gad7_anxiety'      => ['Minimal' => 0, 'Mild' => 0, 'Moderate' => 0, 'Severe' => 0],
        ];

        $personalityTraits = [
            'extraversion'       => ['Low' => 0, 'Average' => 0, 'High' => 0],
            'agreeableness'      => ['Low' => 0, 'Average' => 0, 'High' => 0],
            'conscientiousness' => ['Low' => 0, 'Average' => 0, 'High' => 0],
            'neuroticism'        => ['Low' => 0, 'Average' => 0, 'High' => 0],
            'openness'           => ['Low' => 0, 'Average' => 0, 'High' => 0],
        ];

        $redFlags = [];
        $role = auth()->user()?->role ?? 'admin';

        foreach ($responses as $response) {
            $summaries = $response->testSummaries();
            $appointment = $response->appointment;
            $applicant = $response->applicant ?? $appointment?->applicant;
            $serviceRequest = $appointment?->serviceRequest;

            $studentName = mb_strtoupper($applicant?->full_name ?? ($serviceRequest ? trim($serviceRequest->first_name . ' ' . $serviceRequest->last_name) : 'Anonymous Student'));
            $studentId = $appointment?->student_number ?: ($applicant?->application_number ?: ($serviceRequest?->student_number ?: 'Not Provided'));
            $course = $appointment ? $appointment->courseLabel($courseOptions) : ($serviceRequest?->courseLabel() ?? 'Unspecified');

            // DASS-21
            if (isset($summaries['dass21']['interpretation'])) {
                $dass = $summaries['dass21']['interpretation'];
                foreach (['depression', 'anxiety', 'stress'] as $dim) {
                    if (isset($dass[$dim])) {
                        $sev = $dass[$dim];
                        if (isset($scaleDistributions['dass21_' . $dim][$sev])) {
                            $scaleDistributions['dass21_' . $dim][$sev]++;
                        }
                        if (in_array($sev, ['Normal', 'Minimal'], true)) $severityDistribution['Normal / Minimal']++;
                        elseif (in_array($sev, ['Mild', 'Moderate', 'Severe', 'Extremely Severe'], true)) $severityDistribution[$sev]++;

                        if (in_array($sev, ['Severe', 'Extremely Severe'], true)) {
                            $redFlags[] = [
                                'name'         => $studentName,
                                'student_id'   => $studentId,
                                'course'       => $course,
                                'scale'        => 'DASS-21 ' . ucfirst($dim),
                                'severity'     => $sev,
                                'date'         => $response->created_at ? $response->created_at->timezone('Asia/Manila')->format('M d, Y') : 'N/A',
                                'view_url'     => $appointment ? route($role . '.guidance-appointments.show-results', $appointment) : '#',
                            ];
                        }
                    }
                }
            }

            // PHQ-9
            if (isset($summaries['phq9']['interpretation']['severity'])) {
                $phqSev = $summaries['phq9']['interpretation']['severity'];
                if (isset($scaleDistributions['phq9_mood'][$phqSev])) {
                    $scaleDistributions['phq9_mood'][$phqSev]++;
                }
                if ($phqSev === 'Minimal') $severityDistribution['Normal / Minimal']++;
                elseif ($phqSev === 'Moderately Severe') $severityDistribution['Severe']++;
                elseif (isset($severityDistribution[$phqSev])) $severityDistribution[$phqSev]++;

                if (in_array($phqSev, ['Moderately Severe', 'Severe'], true)) {
                    $redFlags[] = [
                        'name'         => $studentName,
                        'student_id'   => $studentId,
                        'course'       => $course,
                        'scale'        => 'PHQ-9 Mood Assessment',
                        'severity'     => $phqSev,
                        'date'         => $response->created_at ? $response->created_at->timezone('Asia/Manila')->format('M d, Y') : 'N/A',
                        'view_url'     => $appointment ? route($role . '.guidance-appointments.show-results', $appointment) : '#',
                    ];
                }
            }

            // GAD-7
            if (isset($summaries['gad7']['interpretation']['severity'])) {
                $gadSev = $summaries['gad7']['interpretation']['severity'];
                if (isset($scaleDistributions['gad7_anxiety'][$gadSev])) {
                    $scaleDistributions['gad7_anxiety'][$gadSev]++;
                }
                if ($gadSev === 'Minimal') $severityDistribution['Normal / Minimal']++;
                elseif (isset($severityDistribution[$gadSev])) $severityDistribution[$gadSev]++;

                if ($gadSev === 'Severe') {
                    $redFlags[] = [
                        'name'         => $studentName,
                        'student_id'   => $studentId,
                        'course'       => $course,
                        'scale'        => 'GAD-7 Generalized Anxiety',
                        'severity'     => 'Severe',
                        'date'         => $response->created_at ? $response->created_at->timezone('Asia/Manila')->format('M d, Y') : 'N/A',
                        'view_url'     => $appointment ? route($role . '.guidance-appointments.show-results', $appointment) : '#',
                    ];
                }
            }

            // BFPI (Big Five)
            if (isset($summaries['bfpi']['interpretation'])) {
                foreach ($summaries['bfpi']['interpretation'] as $trait => $level) {
                    $traitKey = strtolower($trait);
                    $levelKey = ucfirst(strtolower($level));
                    if (isset($personalityTraits[$traitKey][$levelKey])) {
                        $personalityTraits[$traitKey][$levelKey]++;
                    }
                }
            }
        }

        $redFlagsCount = count($redFlags);

        // Program Testing Volume (All campus degree programs dynamically merged)
        $officialPrograms = CourseCatalog::allOptions();
        $programTestingVolume = [];

        foreach ($officialPrograms as $code => $title) {
            $programTestingVolume[$code] = 0;
        }

        // Count across ServiceRequest
        $srCourses = ServiceRequest::selectRaw('course, COUNT(*) as total')
            ->whereNotNull('course')
            ->groupBy('course')
            ->pluck('total', 'course')
            ->toArray();

        foreach ($srCourses as $courseCode => $count) {
            $norm = CourseCatalog::normalizeLegacy($courseCode) ?? $courseCode;
            if (isset($programTestingVolume[$norm])) {
                $programTestingVolume[$norm] += $count;
            }
        }

        // Count across GuidanceAppointment origin_course / batch
        $gaCourses = GuidanceAppointment::whereNull('service_request_id')
            ->selectRaw('origin_course, COUNT(*) as total')
            ->whereNotNull('origin_course')
            ->groupBy('origin_course')
            ->pluck('total', 'origin_course')
            ->toArray();

        foreach ($gaCourses as $courseCode => $count) {
            $norm = CourseCatalog::normalizeLegacy($courseCode) ?? $courseCode;
            if (isset($programTestingVolume[$norm])) {
                $programTestingVolume[$norm] += $count;
            }
        }

        // ── 3. Document Services & Clearances Analytics ──
        $goodMoralTotal = ServiceRequest::where('service', 'good-moral')->count();
        $goodMoralClaimed = ServiceRequest::where('service', 'good-moral')->whereIn('status', ['completed', 'claimed', 'ready'])->count();
        $goodMoralPending = ServiceRequest::where('service', 'good-moral')->whereIn('status', ['pending', 'approved', 'proof_review'])->count();

        $exitFormTotal = ServiceRequest::where('service', 'exit-form')->count();
        $exitFormClaimed = ServiceRequest::where('service', 'exit-form')->whereIn('status', ['completed', 'claimed', 'ready'])->count();
        $exitFormPending = ServiceRequest::where('service', 'exit-form')->whereIn('status', ['pending', 'approved', 'proof_review'])->count();

        // ── 4. Socio-Demographics & Monthly Trends ──
        $maleCount = ServiceRequest::whereRaw('LOWER(gender) = ?', ['male'])->count();
        $femaleCount = ServiceRequest::whereRaw('LOWER(gender) = ?', ['female'])->count();

        if ($maleCount === 0 && $femaleCount === 0) {
            $maleCount = 1;
            $femaleCount = 1;
        }

        // ── 5. Monthly Request Trends (Last 6 Months) ──
        $monthlyTrends = [];
        for ($i = 5; $i >= 0; $i--) {
            $monthDate = now()->subMonths($i);
            $monthKey = $monthDate->format('M Y');
            $start = $monthDate->copy()->startOfMonth();
            $end = $monthDate->copy()->endOfMonth();

            $count = ServiceRequest::whereBetween('created_at', [$start, $end])->count()
                + GuidanceAppointment::whereNull('service_request_id')->whereBetween('created_at', [$start, $end])->count();

            $monthlyTrends[$monthKey] = $count;
        }

        $totalRequests = ServiceRequest::count() + GuidanceAppointment::whereNull('service_request_id')->count();
        $activeRequests = ServiceRequest::whereIn('status', ServiceRequest::ACTIVE_STATUSES)->count()
            + GuidanceAppointment::whereIn('status', ['Pending Payment', 'Receipt Uploaded', 'Approved', 'In-Progress'])->count();

        return [
            'guidanceOnly'              => true,
            'totalRequests'             => $totalRequests,
            'completedTests'            => $completedTests,
            'activeRequests'            => $activeRequests,
            'psychologicalRequestsCount'=> $psychologicalRequestsCount,
            'personalityRequestsCount'  => $personalityRequestsCount,
            'careerRequestsCount'       => $careerRequestsCount,
            'testingServicesTotal'      => $testingServicesTotal,
            'goodMoralTotal'            => $goodMoralTotal,
            'goodMoralClaimed'          => $goodMoralClaimed,
            'goodMoralPending'          => $goodMoralPending,
            'exitFormTotal'             => $exitFormTotal,
            'exitFormClaimed'           => $exitFormClaimed,
            'exitFormPending'           => $exitFormPending,
            'goodMoralCount'            => $goodMoralTotal,
            'exitFormCount'             => $exitFormTotal,
            'redFlagsCount'             => $redFlagsCount,
            'severityDistribution'      => $severityDistribution,
            'scaleDistributions'        => $scaleDistributions,
            'personalityTraits'         => $personalityTraits,
            'programTestingVolume'      => $programTestingVolume,
            'officialPrograms'          => $officialPrograms,
            'maleCount'                 => $maleCount,
            'femaleCount'               => $femaleCount,
            'monthlyTrends'             => $monthlyTrends,
            'redFlags'                  => array_slice($redFlags, 0, 25),
            'role'                      => auth()->user()?->role ?? 'admin',
        ];
    }
}
