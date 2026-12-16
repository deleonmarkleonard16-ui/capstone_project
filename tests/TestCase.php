<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    protected function submitGuidanceSections(string $token, array $answers)
    {
        $appointment = \App\Models\GuidanceTestQrCode::where('token', $token)->firstOrFail()->appointment;
        $snapshot = [];
        foreach (app(\App\Services\GuidanceAssessmentSessionService::class)->sections($appointment) as $index => $section) {
            foreach ($section['items'] as $item) $snapshot[$section['test']][$item] = $answers[$section['test']][$item];
            if (in_array($section['test'], ['phq9', 'gad7'], true)) $snapshot[$section['test']]['difficulty_rating'] = $answers[$section['test']]['difficulty_rating'] ?? 0;
            $response = $this->postJson(route('guidance.submit', $token), ['answers' => $snapshot, 'section_index' => $index])->assertOk();
        }
        return $response;
    }
}
