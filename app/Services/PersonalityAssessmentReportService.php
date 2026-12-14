<?php

namespace App\Services;

use App\Models\GuidanceAppointment;
use App\Models\GuidanceSetting;

class PersonalityAssessmentReportService
{
    private const DESCRIPTIONS = [
        'Extraversion' => [
            'Tend to have less energy in social situations, enjoys solitude, and prefers working independently.',
            'Tend to be energized when interacting with others, more productive in team discussions, talkative, assertive and high expressive.',
        ],
        'Agreeableness' => [
            'Tend to be more forceful with their opinions. They can be headstrong in their ideas.',
            'Tend to show signs of trust, altruism, kindness, and affection. Tend to have high prosocial behaviors.',
        ],
        'Conscientiousness' => [
            'Tend to be much more flexible, spontaneous, and impulsive.',
            'Generally prefer structured, ordered approaches to their work. Determined and thoughtful, goal-directed, self-disciplined and persistent.',
        ],
        'Openness' => [
            'Prefers methodical and logical approaches to their work, less likely to embrace change, tends to be traditional and conventional.',
            'Tend to be highly creative, curious, innovative. Has the capability to think outside the box and eager to learn new things.',
        ],
        'Emotional Stability' => [
            'Can be very emotionally sensitive and tense. Tend to experience mood swings, anxiety, and irritability.',
            'Exhibit a more stable and emotionally resilient attitude to stress and situations. Has the ability to stay calm and stable in despite of high-pressure situations. Have more positive outlook.',
        ],
    ];

    private const LEVELS = [1 => 'Very Low', 2 => 'Low', 3 => 'Average', 4 => 'High', 5 => 'Very High'];

    public function build(GuidanceAppointment $appointment): array
    {
        $appointment->loadMissing(['applicant', 'serviceRequest', 'response', 'batch', 'sourceBatch']);
        $summary = $appointment->response?->testSummaries()['bfpi'] ?? [];
        $scores = $summary['scores'] ?? [];
        $rows = [];
        foreach (self::DESCRIPTIONS as $trait => [$leftDescription, $rightDescription]) {
            $sourceTrait = $trait === 'Emotional Stability' ? 'Neuroticism' : $trait;
            $score = $scores[$sourceTrait] ?? null;
            $score = is_numeric($score) && (float) $score >= 1 && (float) $score <= 5 ? (float) $score : null;
            $interpretation = $summary['interpretation'][$sourceTrait] ?? null;
            if ($trait === 'Emotional Stability') {
                $score = $score === null ? null : 6 - $score;
                $interpretation = match ($interpretation) {
                    'Very High' => 'Very Low',
                    'High' => 'Low',
                    'Low' => 'High',
                    'Very Low' => 'Very High',
                    default => $interpretation,
                };
            }
            $levelKey = array_search($interpretation, self::LEVELS, true);
            $selected = $score === null ? null : ($levelKey !== false ? (int) $levelKey : (int) max(1, min(5, round($score))));
            $rows[] = [
                'label' => $trait,
                'leftDescription' => $leftDescription,
                'rightDescription' => $rightDescription,
                'selected' => $selected,
                'interpretation' => $interpretation ?? ($score === null ? 'Not scored' : (self::LEVELS[$selected] ?? 'Recorded')),
            ];
        }

        $request = $appointment->serviceRequest;
        $batch = $appointment->batch ?? $appointment->sourceBatch;
        $section = $appointment->origin_section ?? $batch?->year_section ?? $request?->year_section;
        $name = trim(implode(' ', array_filter([
            $appointment->last_name ? $appointment->last_name.',': null,
            $appointment->first_name,
            $appointment->middle_name,
        ])));
        $sealPath = public_path('images/psu-logo.png');
        $titlePath = public_path('images/psu-template/psu_title_gothic.png');
        $imageDataUri = static fn (string $path): string => is_file($path) ? 'data:image/png;base64,'.base64_encode((string) file_get_contents($path)) : '';

        return [
            'view' => 'guidance.personality-assessment-report',
            'orientation' => 'portrait',
            'appointment' => $appointment,
            'title' => 'Personality Assessment',
            'brand' => [
                'seal' => $imageDataUri($sealPath), 'universityTitle' => $imageDataUri($titlePath),
                'sealPath' => is_file($sealPath) ? $sealPath : null,
                'universityTitlePath' => is_file($titlePath) ? $titlePath : null,
                'campus' => 'San Carlos City, Pangasinan', 'website' => 'www.psu.edu.ph',
                'telephone' => '(075) 206 0802', 'telefax' => '(075) 522 4201 / 4057',
            ],
            'fields' => [
                'Name' => $name !== '' ? mb_strtoupper($name, 'UTF-8') : '____________________',
                'Sex' => $appointment->applicant?->gender ?: ($request?->gender ?: '____________________'),
                'Course Yr. and Section' => trim($appointment->courseLabel().($section ? ' / '.$section : '')),
                'Test Administered' => 'BIG FIVE PERSONALITY INDICATOR',
                'Date of Examination' => $appointment->response?->created_at?->timezone('Asia/Manila')->format('F j, Y') ?? '____________________',
                'Purpose' => $request?->purpose ?: ($batch?->reason_for_request ?: 'For Field Study'),
            ],
            'rows' => $rows,
            'legend' => self::LEVELS,
            'complete' => count(array_filter($rows, static fn (array $row): bool => $row['selected'] !== null)) === count(self::DESCRIPTIONS),
            'remarks' => $appointment->remarks ?: 'No significant manifestation of personality disorder or gross mental disturbance at the time of examination.',
            'counselor' => GuidanceSetting::valueOf('counselor_name') ?: 'Ms. Noemi C. Carlos',
            'orNumber' => $appointment->or_number ?: ($request?->or_number ?: '____________________'),
            'orDate' => ($appointment->or_date ?? $request?->or_date)?->format('F j, Y') ?? '____________________',
        ];
    }
}
