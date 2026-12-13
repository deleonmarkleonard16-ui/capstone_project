<?php

namespace App\Http\Controllers;

use App\Models\AdmissionSession;
use App\Models\Applicant;
use App\Models\AnswerSheet;
use App\Models\SessionApplicant;
use App\Models\GuidanceAppointment;
use App\Models\GuidanceTestBatch;
use App\Models\ServiceRequest;
use App\Services\GuidanceTestScoringService;
use Illuminate\Http\Request;
use Illuminate\View\View;

class DashboardController extends Controller
{
    public function __invoke(Request $request): View
    {
        $filters = $request->validate([
            'batch_id' => ['nullable', 'integer'],
            'date_from' => ['nullable', 'date'],
            'date_to' => ['nullable', 'date', 'after_or_equal:date_from'],
        ]);
        $batchId = $filters['batch_id'] ?? null;
        $dateFrom = $filters['date_from'] ?? null;
        $dateTo = $filters['date_to'] ?? null;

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
        foreach ($appointmentQuery->get() as $appointment) {
            $name = trim(implode(' ', array_filter([$appointment->first_name, $appointment->middle_name, $appointment->last_name]))) ?: '—';
            foreach ($appointment->response->testSummaries() as $test => $result) {
                $label = [
                    'dass21' => 'DASS-21', 'phq9' => 'PHQ-9', 'gad7' => 'GAD-7',
                    'bfpi' => 'BFPI', 'career' => 'Career Test',
                ][$test] ?? (GuidanceTestScoringService::LABELS[$test] ?? strtoupper($test));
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
        ksort($assessmentGroups);
        $dashboardData = [
            'summaryItems' => collect($summaryItems)->values(),
            'assessmentGroups' => $assessmentGroups,
            'batches' => GuidanceTestBatch::orderByDesc('created_at')->get(['batch_id', 'batch_name', 'course', 'test_type']),
            'filters' => compact('batchId', 'dateFrom', 'dateTo'),
        ];
        if (auth()->user()->role !== 'admin') {
            return view('staff.dashboard', $dashboardData);
        }

        return view('staff.dashboard', [
            'stats' => [
                'applicants' => Applicant::count(),
                'sessions' => AdmissionSession::count(),
                'present_today' => SessionApplicant::whereDate('scanned_at', today())->count(),
                'submitted_today' => AnswerSheet::whereDate('submitted_at', today())->count(),
            ],
            'sessions' => AdmissionSession::with('cycle')->orderByDesc('start_time')->take(5)->get(),
        ] + $dashboardData);
    }
}
