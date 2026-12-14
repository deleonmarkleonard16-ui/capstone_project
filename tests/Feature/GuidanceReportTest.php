<?php

namespace Tests\Feature;

use App\Models\Applicant;
use App\Models\GuidanceAppointment;
use App\Models\Role;
use App\Models\ServiceRequest;
use App\Models\User;
use App\Services\DocumentExportService;
use App\Services\PsychologicalReportService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class GuidanceReportTest extends TestCase
{
    use RefreshDatabase;

    private function login(string $role = 'admin'): void
    {
        $this->actingAs(User::factory()->create([
            'name' => 'Juan Dela Cruz',
            'role_id' => Role::where('slug', $role)->value('id'),
        ]));
    }

    private function appointment(?array $tests = null): GuidanceAppointment
    {
        $applicant = Applicant::create(['first_name' => 'Ana & <Student>', 'last_name' => 'Santos', 'application_number' => 'PSY-'.uniqid(), 'gender' => 'female', 'status' => 'registered']);
        $request = ServiceRequest::create(['service' => 'testing', 'student_status' => 'student', 'reference' => ServiceRequest::newReference('testing'), 'first_name' => 'Ana', 'last_name' => 'Santos', 'course' => 'BSIT', 'purpose' => 'Practicum', 'or_number' => 'OR-12345', 'or_date' => '2026-09-28', 'status' => 'completed']);
        $appointment = GuidanceAppointment::create(['applicant_id' => $applicant->id, 'service_request_id' => $request->id, 'request_code' => 'G-'.uniqid(), 'test_type' => 'dass21', 'test_category' => 'psychological', 'test_types' => ['dass21', 'phq9', 'gad7'], 'status' => 'Completed', 'payment_slip_path' => '', 'origin_course' => 'BSIT', 'origin_section' => '3A']);
        $appointment->response()->create(['applicant_id' => $applicant->id, 'answers' => [], 'score_summary' => ['tests' => $tests ?? $this->normalTests()]]);

        return $appointment;
    }

    private function normalTests(): array
    {
        return [
            'dass21' => ['scores' => ['depression' => 0, 'anxiety' => 0, 'stress' => 0], 'interpretation' => ['depression' => 'Normal', 'anxiety' => 'Normal', 'stress' => 'Normal']],
            'phq9' => ['scores' => ['total' => 0], 'interpretation' => ['severity' => 'Minimal']],
            'gad7' => ['scores' => ['total' => 0], 'interpretation' => ['severity' => 'Minimal']],
        ];
    }

    public function test_preview_requires_authentication_and_matching_role(): void
    {
        $appointment = $this->appointment();
        $this->get('/admin/guidance/report/preview/'.$appointment->getKey())->assertRedirect('/login');
        $this->login('staff');
        $this->get('/admin/guidance/report/preview/'.$appointment->getKey())->assertForbidden();
        $this->get('/staff/guidance/report/preview/'.$appointment->getKey())->assertOk()->assertHeader('Referrer-Policy', 'no-referrer');
        $this->get('/staff/guidance/report/download/'.$appointment->getKey().'?format=docx')->assertOk()->assertDownload();
    }

    public function test_all_assessment_pdfs_contain_only_the_official_single_page_report(): void
    {
        foreach ([
            [\App\Services\PsychologicalReportService::class, 'dass21', $this->normalTests()],
            [\App\Services\PersonalityAssessmentReportService::class, 'bfpi', ['bfpi' => ['scores' => ['Extraversion' => 3], 'raw_sums' => ['Extraversion' => 30], 'interpretation' => ['Extraversion' => 'Average'], 'total_items' => 50]]],
            [\App\Services\CareerAssessmentReportService::class, 'career', ['career' => ['scores' => ['Realistic' => 4], 'interpretation' => ['Realistic' => 'High'], 'total_items' => 60]]],
        ] as [$service, $test, $summaries]) {
            $appointment = $this->appointment($summaries);
            $appointment->response->update(['answers' => [$test => [1 => 0, 2 => 2]]]);
            $document = app($service)->build($appointment);
            $document += ['format' => 'pdf', 'autoPrint' => false, 'administeredBy' => 'Guidance Staff', 'administeredPosition' => 'Staff'];
            $html = view($document['view'], $document)->render();
            $this->assertStringNotContainsString('Assessment Rubric &amp; Interpretation', $html);
            $this->assertStringNotContainsString('Raw Item Choices', $html);
            $this->assertStringContainsString('OFFICE OF ADMISSION AND GUIDANCE SERVICES', $html);
            $this->assertStringContainsString('assessment-letterhead', $html);
            $pdf = app(DocumentExportService::class)->render($document, 'pdf');
            $this->assertStringStartsWith('%PDF-', $pdf);
            $this->assertSame(1, preg_match_all('/\/Type\s*\/Page\b/', $pdf));
        }
    }

    public function test_archive_actions_open_results_and_the_matching_official_pdf_for_admin_and_staff(): void
    {
        foreach (['admin', 'staff'] as $role) {
            $this->login($role);
            foreach (['psychological' => ['dass21', $this->normalTests()],
                'personality' => ['bfpi', ['bfpi' => ['scores' => ['Extraversion' => 3], 'interpretation' => ['Extraversion' => 'Average']]]],
                'career' => ['career', ['career' => ['scores' => ['Realistic' => 4], 'interpretation' => ['Realistic' => 'High']]]],
            ] as $category => [$type, $summaries]) {
                $appointment = $this->appointment($summaries);
                $appointment->update(['test_category' => $category, 'test_type' => $type, 'test_types' => [$type], 'is_archived' => true, 'archived_at' => now()]);
                $appointment->serviceRequest->update(['tests' => [$category], 'archived_at' => now()]);
                $pdfUrl = route($role.($category === 'career' ? '.guidance-appointments.career-report' : '.guidance.report.download'), ['appointment' => $appointment->getKey(), 'format' => 'pdf']);
                foreach ([$role.'.guidance-appointments.archive', $role.'.'.$category.'.archive'] as $route) {
                    $this->get(route($route))->assertOk()->assertSee('View / Print PDF')
                        ->assertSee($pdfUrl, false)->assertSee('Review Result')
                        ->assertSee(route($role.'.guidance-appointments.show-results', $appointment), false);
                }
                $this->get($pdfUrl)->assertOk()->assertHeader('Content-Type', 'application/pdf')
                    ->assertHeader('Cache-Control', 'no-store, private');
            }
        }
    }

    public function test_official_preview_populates_profile_marks_and_print_controls(): void
    {
        $this->login();
        $appointment = $this->appointment();
        $response = $this->get('/admin/guidance/report/preview/'.$appointment->getKey().'?auto_print=1')->assertOk()
            ->assertSee('OFFICE OF ADMISSION AND GUIDANCE SERVICES')->assertSee('Ana & <Student> Santos')->assertDontSee('<Student>', false)
            ->assertSee('3A')->assertSee('Practicum')->assertSee('OR-12345')->assertSee('September 28, 2026')
            ->assertSee('[X] Fit for deployment')->assertSee('NOT VALID WITHOUT UNIVERSITY SEAL')
            ->assertSee('Juan Dela Cruz')->assertSee('Noemi C. Carlos, RGC')
            ->assertSee('Depression: Very Low selected')->assertSee('PHQ-9: Minimal selected')->assertSee('GAD-7: Minimal selected')
            ->assertSee('@media print', false)->assertSee('window.print()', false);
        $this->assertStringContainsString('no-store', $response->headers->get('Cache-Control'));
    }

    public function test_appointment_results_use_the_requested_assessment_type_without_export_bar(): void
    {
        $this->login();

        foreach ([
            ['psychological', 'dass21', 'Psychological Assessment Results', 'Official scoring summary and interpretation for Guidance Counselor review.', 'Official psychological assessment report', 'CONFIDENTIAL PSYCHOLOGICAL ASSESSMENT REPORT'],
            ['career', 'career', 'Career Assessment Results', 'Official RIASEC trait scoring summary and career interest interpretation.', 'Career assessment report / PDF', 'CONFIDENTIAL CAREER ASSESSMENT REPORT'],
            ['personality', 'bfpi', 'Personality Assessment Results', 'Official Big Five Personality Inventory scoring summary and trait evaluation.', 'Personality assessment report / PDF', 'CONFIDENTIAL PERSONALITY ASSESSMENT REPORT'],
        ] as [$category, $type, $title, $subtitle, $badge, $header]) {
            $appointment = $this->appointment();
            $appointment->update(['test_category' => $category, 'test_type' => $type, 'test_types' => [$type]]);
            $appointment->response->update(['score_summary' => ['tests' => []]]);

            $this->get(route('admin.guidance-appointments.show-results', $appointment))
                ->assertOk()
                ->assertSee($title)
                ->assertSee($subtitle)
                ->assertDontSee($badge)
                ->assertSee($header)
                ->assertSee('Print Assessment Result')
                ->assertSee(route($category === 'career' ? 'admin.guidance-appointments.career-report' : 'admin.guidance.report.download', ['appointment' => $appointment->getKey(), 'format' => 'pdf']))
                ->assertDontSee('onclick="window.print()"', false)
                ->assertDontSee('Print Report')
                ->assertDontSee('Print official report')
                ->assertDontSee('Export PDF')
                ->assertDontSee('Export DOCX')
                ->assertDontSee('Export CSV');
        }
    }

    public function test_submission_results_support_counselor_evaluation_and_archiving_for_each_category(): void
    {
        foreach (['admin', 'staff'] as $role) {
            $this->login($role);
            foreach (['psychological' => 'Fit for deployment with Reservation', 'personality' => null, 'career' => 'For Career Counseling'] as $category => $recommendation) {
                $appointment = $this->appointment([]);
                $appointment->update(['status' => 'Under review', 'test_category' => $category, 'remarks' => 'Existing notes.', 'recommendations' => $recommendation]);
                $appointment->serviceRequest->update(['status' => 'under_review', 'tests' => [$category]]);
                $resultsUrl = route($role.'.guidance-appointments.show-results', $appointment);
                $evaluateUrl = route($role.'.guidance-appointments.evaluate', $appointment);

                $page = $this->get($resultsUrl)->assertOk()
                    ->assertSee('Counselor Evaluation')->assertSee('Existing notes.')
                    ->assertSee('Save &amp; Move to Archive', false)
                    ->assertDontSee('Edit remarks')->assertDontSee('data-review-evaluate', false);
                if ($category === 'personality') {
                    $page->assertDontSee('name="recommendations"', false)
                        ->assertDontSee('IV. Recommendation')
                        ->assertDontSee('Recommendation: select a disposition.')
                        ->assertSee('Save Remarks')
                        ->assertDontSee('Save Remarks and Recommendation');
                } else {
                    $page->assertSee('type="radio" name="recommendations"', false)
                        ->assertSee($recommendation)->assertSee('checked', false)
                        ->assertSee('Save Remarks and Recommendation');
                }
                foreach ([$role.'.guidance-appointments.index', $role.'.'.$category.'.index'] as $queueRoute) {
                    $this->get(route($queueRoute, ['status' => $queueRoute === $role.'.guidance-appointments.index' ? 'Under review' : 'under_review']))->assertOk()
                        ->assertSee($resultsUrl, false)->assertSee('Review Student Submission')
                        ->assertDontSee('Review Details</button>', false);
                }

                $evaluation = [
                    'action' => 'save', 'remarks' => 'Updated counselor notes.',
                ];
                if ($recommendation !== null) {
                    $evaluation['recommendations'] = $recommendation;
                }
                $evaluation['administered_by'] = 'jenny_mae_pascua';
                if ($category === 'psychological') $evaluation['interpretation'] = 'both_normal';
                $this->from($resultsUrl)->post($evaluateUrl, $evaluation)->assertRedirect($resultsUrl)->assertSessionHasNoErrors();
                $appointment->refresh();
                $this->assertSame('Under review', $appointment->status);
                $this->assertFalse($appointment->is_archived);
                $this->assertSame('Updated counselor notes.', $appointment->remarks);
                $this->assertSame($recommendation, $appointment->recommendations);

                $evaluation = [
                    'action' => 'complete_and_archive', 'review_confirmed' => 1, 'remarks' => 'Final notes.',
                ];
                if ($recommendation !== null) {
                    $evaluation['recommendations'] = $recommendation;
                }
                $evaluation['administered_by'] = 'jenny_mae_pascua';
                if ($category === 'psychological') $evaluation['interpretation'] = 'both_normal';
                $this->from($resultsUrl)->post($evaluateUrl, $evaluation)->assertRedirect($resultsUrl)->assertSessionHasNoErrors();
                $appointment->refresh();
                $this->assertSame('Completed', $appointment->status);
                $this->assertTrue($appointment->is_archived);
                $this->assertSame('completed', $appointment->serviceRequest->fresh()->status);
                $archivedPage = $this->get($resultsUrl)->assertOk()->assertSee('Final notes.')->assertDontSee('Counselor Evaluation');
                if ($category === 'personality') {
                    $archivedPage->assertSee('Counselor Remarks:')->assertDontSee('Counselor Remarks &amp; Recommendations:', false);
                }
            }
        }
    }

    public function test_psychological_interpretation_uses_the_examinee_name_and_is_saved_before_finalizing(): void
    {
        $this->login();
        $appointment = $this->appointment();
        $appointment->update(['status' => 'Under review']);
        $evaluateUrl = route('admin.guidance-appointments.evaluate', $appointment);

        $this->get(route('admin.guidance-appointments.show-results', $appointment))->assertOk()
            ->assertSee('III. Interpretation')
            ->assertSee('name="interpretation"', false)
            ->assertSee('name="administered_by"', false)
            ->assertSee('JENNY MAE P. PASCUA, RPm - Guidance Designate')
            ->assertSee("Mrs. Ana Santos's scores across the tests are consistent and within normal or minimal range.");

        $this->postJson($evaluateUrl, [
            'action' => 'save', 'review_confirmed' => 1,
            'remarks' => 'Reviewed.', 'recommendations' => 'Fit for deployment',
        ])->assertUnprocessable()->assertJsonValidationErrors(['interpretation', 'administered_by']);

        $this->postJson($evaluateUrl, [
            'action' => 'save', 'review_confirmed' => 1, 'interpretation' => 'both_normal', 'administered_by' => 'jenny_mae_pascua',
            'remarks' => 'Reviewed.', 'recommendations' => 'Fit for deployment',
        ])->assertOk();

        $appointment->refresh();
        $this->assertSame('both_normal', $appointment->interpretation);
        $this->assertSame('jenny_mae_pascua', $appointment->administered_by);
        $this->assertTrue($appointment->evaluationIsComplete());
        $this->assertStringContainsString("Mrs. Ana Santos's scores", $appointment->interpretationText());
        $this->assertSame($appointment->interpretationText(), app(PsychologicalReportService::class)->build($appointment)['interpretation']);
        $document = app(PsychologicalReportService::class)->build($appointment) + [
            'format' => 'pdf', 'autoPrint' => false, 'administeredBy' => 'Guidance Staff', 'administeredPosition' => 'Staff',
        ];
        $pdf = app(DocumentExportService::class)->render($document, 'pdf');
        $this->assertSame(1, preg_match_all('/\/Type\s*\/Page\b/', $pdf));
    }

    public function test_evaluation_prefills_editable_test_specific_remarks_and_preserves_counselor_changes(): void
    {
        $defaults = [
            'psychological' => "Psychological assessment responses are recorded for counselor review. Interpret the screening results together with the student's interview and current concerns.",
            'personality' => "The personality profile describes the student's reported traits. Discuss the identified strengths and areas for development during counselor feedback.",
            'career' => 'Interest ratings describe career preferences. Discuss courses and occupations aligned with the recorded interests; review all tied RIASEC traits.',
        ];
        foreach (['admin', 'staff'] as $role) {
            $this->login($role);
            foreach (['psychological' => 'dass21', 'personality' => 'bfpi', 'career' => 'career'] as $category => $type) {
                $appointment = $this->appointment([]);
                $appointment->update(['status' => 'Under review', 'test_category' => $category, 'test_type' => $type, 'remarks' => null, 'administered_by' => 'jenny_mae_pascua']);
                $resultsUrl = route($role.'.guidance-appointments.show-results', $appointment);
                $page = $this->get($resultsUrl)->assertOk()->assertSee($defaults[$category])
                    ->assertSee('name="remarks"', false)
                    ->assertSee($category === 'personality' ? 'Save Remarks' : 'Save Remarks and Recommendation')
                    ->assertSee('Administered By:');
                $page->assertSee('name="administered_by"', false);
                if ($category === 'psychological') $page->assertSee('name="interpretation"', false)->assertSee("Mrs. Ana Santos's scores");
                $review = $this->getJson(route($role.'.guidance-appointments.review', $appointment))->assertOk();
                $this->assertStringContainsString(e($defaults[$category]), $review->json('html'));
                $this->assertNull($appointment->fresh()->remarks);

                $this->from($resultsUrl)->post(route($role.'.guidance-appointments.evaluate', $appointment), [
                    'action' => 'save', 'remarks' => 'Counselor revised these notes.',
                ])->assertRedirect($resultsUrl)->assertSessionHasNoErrors();
                $this->assertSame('Counselor revised these notes.', $appointment->fresh()->remarks);
                $this->get($resultsUrl)->assertOk()->assertSee('Counselor revised these notes.')
                    ->assertDontSee($defaults[$category]);

                // Previously entered text survives validation errors, including an intentionally cleared field.
                foreach (['Unsaved counselor draft.', ''] as $draft) {
                    $page = $this->withSession(['_old_input' => ['remarks' => $draft]])->get($resultsUrl)->assertOk();
                    preg_match('/<textarea[^>]*name="remarks"[^>]*>(.*?)<\/textarea>/s', $page->getContent(), $matches);
                    $this->assertSame(e($draft), $matches[1] ?? null);
                    session()->forget('_old_input');
                }
                $appointment->update(['test_category' => null]);
                $this->assertSame($defaults[$category], $appointment->defaultEvaluationRemarks());
            }
        }
    }

    public function test_archived_results_are_read_only_and_reject_direct_evaluation_updates(): void
    {
        foreach (['admin', 'staff'] as $role) {
            $this->login($role);
            foreach (['psychological', 'personality', 'career'] as $category) {
                $appointment = $this->appointment([]);
                $appointment->update([
                    'test_category' => $category, 'is_archived' => true, 'archived_at' => now(),
                    'remarks' => 'Final counselor notes.', 'recommendations' => 'For Counseling',
                ]);
                $original = $appointment->fresh()->getAttributes();
                $resultsPage = $this->get(route($role.'.guidance-appointments.show-results', $appointment))->assertOk()
                    ->assertSee('Final counselor notes.')
                    ->assertDontSee('Edit remarks')->assertDontSee('name="remarks"', false)
                    ->assertDontSee('name="recommendations"', false)->assertDontSee('Counselor Evaluation');
                if ($category === 'personality') {
                    $resultsPage->assertDontSee('For Counseling')->assertDontSee('Recommendation:');
                } else {
                    $resultsPage->assertSee('For Counseling');
                }
                foreach (['save', 'archive', 'complete_and_archive', 'move_to_review'] as $action) {
                    $this->postJson(route($role.'.guidance-appointments.evaluate', $appointment), [
                        'action' => $action, 'remarks' => 'Changed notes.', 'recommendations' => 'Changed recommendation.',
                    ])->assertConflict();
                    $this->assertSame($original, $appointment->fresh()->getAttributes());
                }
                // Older archive records may have only the archive timestamp.
                $appointment->update(['is_archived' => false, 'status' => 'Under review']);
                $this->get(route($role.'.guidance-appointments.show-results', $appointment))->assertOk()
                    ->assertDontSee('Edit remarks')->assertDontSee('name="remarks"', false)
                    ->assertDontSee('Counselor Evaluation');
                $this->postJson(route($role.'.guidance-appointments.evaluate', $appointment), [
                    'action' => 'save', 'remarks' => '', 'recommendations' => '',
                ])->assertConflict();
                $this->assertSame('Final counselor notes.', $appointment->fresh()->remarks);
            }
        }
    }

    public function test_archiving_requires_a_complete_explicitly_confirmed_evaluation_and_shows_history(): void
    {
        foreach (['admin', 'staff'] as $role) {
            $this->login($role);
            $appointment = $this->appointment([]);
            $appointment->update(['status' => 'Under review', 'remarks' => 'Previously saved notes.', 'recommendations' => 'For Counseling']);
            $url = route($role.'.guidance-appointments.evaluate', $appointment);
            $this->get(route($role.'.guidance-appointments.show-results', $appointment))->assertOk()
                ->assertSee('Evaluation checklist')->assertSee('name="review_confirmed"', false);
            $this->postJson($url, ['action' => 'complete_and_archive'])->assertUnprocessable()->assertJsonValidationErrors('review_confirmed');
            $this->postJson($url, ['action' => 'complete_and_archive', 'review_confirmed' => 1, 'remarks' => '', 'recommendations' => ''])
                ->assertUnprocessable()->assertJsonValidationErrors(['remarks', 'interpretation', 'administered_by', 'recommendations']);
            $this->assertFalse($appointment->fresh()->is_archived);
            $this->assertNull($appointment->fresh()->reviewed_at);
            $this->postJson($url, ['action' => 'save', 'remarks' => 'Draft notes.'])->assertOk();
            $this->assertNull($appointment->fresh()->reviewed_at);
            $this->postJson($url, ['action' => 'save', 'review_confirmed' => 1, 'remarks' => 'Confirmed notes.', 'interpretation' => 'both_normal', 'administered_by' => 'jenny_mae_pascua', 'recommendations' => 'For Counseling'])->assertOk();
            $this->assertTrue($appointment->fresh()->evaluationIsComplete());
            $this->postJson($url, ['action' => 'complete_and_archive', 'review_confirmed' => 1])->assertOk();
            $appointment->refresh();
            $this->get(route($role.'.guidance-appointments.show-results', $appointment))->assertOk()
                ->assertSee('Reviewed by')->assertSee('Reviewed on')->assertSee('Archived on')
                ->assertSee(auth()->user()->name)->assertSee($appointment->archived_at->timezone('Asia/Manila')->format('M d, Y g:i A'))
                ->assertDontSee('Edit remarks');
        }
    }

    public function test_counselor_can_edit_and_clear_remarks_from_the_results_page(): void
    {
        $this->login('admin');
        $appointment = $this->appointment();

        $this->get(route('admin.guidance-appointments.show-results', $appointment))
            ->assertOk()
            ->assertSee('Edit remarks')
            ->assertSee('Save remarks')
            ->assertSee(route('admin.guidance-appointments.evaluate', $appointment), false);

        $this->from(route('admin.guidance-appointments.show-results', $appointment))
            ->post(route('admin.guidance-appointments.evaluate', $appointment), [
                'action' => 'save',
                'remarks' => 'Student discussed coping strategies.',
                'recommendations' => 'Schedule a follow-up session.',
            ])
            ->assertRedirect(route('admin.guidance-appointments.show-results', $appointment))
            ->assertSessionHas('success');

        $this->assertDatabaseHas('guidance_appointments', [
            'guidance_appointment_id' => $appointment->getKey(),
            'remarks' => 'Student discussed coping strategies.',
            'recommendations' => 'Schedule a follow-up session.',
        ]);

        $this->get(route('admin.guidance-appointments.show-results', $appointment))
            ->assertOk()
            ->assertSee('Student discussed coping strategies.')
            ->assertSee('Schedule a follow-up session.');

        $this->post(route('admin.guidance-appointments.evaluate', $appointment), [
            'action' => 'save',
            'remarks' => '',
            'recommendations' => '',
        ])->assertRedirect();

        $appointment->refresh();
        $this->assertNull($appointment->remarks);
        $this->assertNull($appointment->recommendations);
    }

    public function test_psychological_certificate_is_printable_and_only_available_for_completed_assessments(): void
    {
        $appointment = $this->appointment();
        $appointment->serviceRequest->update(['student_number' => '23-SC-4111']);
        $url = '/admin/psychological/certificate/'.$appointment->getKey();

        $this->get($url)->assertRedirect('/login');
        $this->login('staff');
        $this->get($url)->assertForbidden();
        $this->login('admin');
        $this->get($url)->assertOk()
            ->assertSee('Certificate of Psychological Assessment')
            ->assertSee('Ana &amp; &lt;Student&gt; Santos', false)
            ->assertSee('23-SC-4111')
            ->assertSee('Bachelor of Science in Information Technology (BSIT)')
            ->assertSee('Practicum')
            ->assertSee('Guidance Counselor')
            ->assertSee('border: 4px double #000', false)
            ->assertSee('window.print()', false);
        $this->get(route('admin.guidance-appointments.show-results', $appointment))
            ->assertOk()->assertSee('target="_blank"', false)->assertSee('Print Assessment Result')
            ->assertDontSee('Print Report');

        $appointment->update(['status' => 'Approved']);
        $this->get($url)->assertNotFound();
        $appointment->update(['status' => 'Completed', 'test_category' => 'career', 'test_type' => 'career']);
        $this->get($url)->assertNotFound();
    }

    public function test_personality_and_career_certificates_use_their_own_titles_and_routes(): void
    {
        $this->login('admin');
        foreach ([
            ['personality', 'bfpi', 'Personality Assessment'],
            ['career', 'career', 'Career Assessment'],
        ] as [$category, $testType, $label]) {
            $appointment = $this->appointment();
            $appointment->update(['test_category' => $category, 'test_type' => $testType, 'test_types' => [$testType]]);
            $url = route('admin.'.$category.'.certificate', $appointment);

            $this->get(route('admin.guidance-appointments.show-results', $appointment))
                ->assertOk()->assertSee(route($category === 'career' ? 'admin.guidance-appointments.career-report' : 'admin.guidance.report.download', ['appointment' => $appointment->getKey(), 'format' => 'pdf']), false)->assertSee('Print Assessment Result')->assertDontSee('Print Report');
            $this->get($url)->assertOk()
                ->assertSee('Certificate of '.$label)
                ->assertSee('certificate of '.strtolower($label).' completion')
                ->assertDontSee('Recommendation')
                ->assertSee('window.print()', false);
            if ($category === 'personality') {
                $appointment->response->update(['score_summary' => ['tests' => ['bfpi' => ['scores' => ['Extraversion' => 3], 'interpretation' => ['Extraversion' => 'Average']]]]]);
                $this->get(route('admin.guidance.report.preview', $appointment))
                    ->assertOk()
                    ->assertSee('PERSONALITY ASSESSMENT')
                    ->assertDontSee('Recommendation');
            }
            $this->get(route('admin.psychological.certificate', $appointment))->assertNotFound();
        }
    }

    public function test_all_dass_levels_use_institutional_columns_and_recommendations(): void
    {
        foreach (['Normal' => ['Very Low', 'Fit for deployment'], 'Mild' => ['Low', 'Fit for deployment with Reservation'], 'Moderate' => ['Average', 'Fit for deployment with Reservation'], 'Severe' => ['High', 'For Counseling'], 'Extremely Severe' => ['Very High', 'For Counseling']] as $level => [$column, $recommendation]) {
            $tests = $this->normalTests();
            $tests['dass21']['interpretation'] = array_fill_keys(['depression', 'anxiety', 'stress'], $level);
            $document = app(PsychologicalReportService::class)->build($this->appointment($tests));
            $this->assertSame([$column, $column, $column], array_column($document['matrices'][0]['rows'], 'selected'));
            $this->assertSame($recommendation, $document['recommendation']);
        }
    }

    public function test_phq_and_gad_levels_select_the_correct_cells_and_flag_counseling(): void
    {
        foreach (['phq9' => ['Minimal', 'Mild', 'Moderate', 'Moderately Severe', 'Severe'], 'gad7' => ['Minimal', 'Mild', 'Moderate', 'Severe']] as $test => $levels) {
            foreach ($levels as $level) {
                $tests = $this->normalTests();
                $tests[$test]['interpretation']['severity'] = $level;
                $document = app(PsychologicalReportService::class)->build($this->appointment($tests));
                $this->assertSame($level, $document['matrices'][$test === 'phq9' ? 1 : 2]['rows'][0]['selected']);
                $this->assertSame(in_array($level, ['Severe', 'Moderately Severe']) ? 'For Counseling' : ($level === 'Minimal' ? 'Fit for deployment' : 'Fit for deployment with Reservation'), $document['recommendation']);
            }
        }
    }

    public function test_partial_unknown_and_incomplete_results_never_recommend_fit(): void
    {
        $this->login();
        foreach ([['gad7' => null], ['gad7' => ['completion' => 'Incomplete']], ['gad7' => ['scores' => ['total' => 0], 'interpretation' => ['severity' => 'Unknown']]], ['gad7' => ['scores' => ['total' => -1], 'interpretation' => ['severity' => 'Minimal']]]] as $override) {
            $appointment = $this->appointment(array_replace($this->normalTests(), $override));
            $this->get('/admin/guidance/report/preview/'.$appointment->getKey())->assertOk()->assertSee('Incomplete assessment')->assertDontSee('[X] Fit for deployment');
        }
        $tests = $this->normalTests();
        unset($tests['gad7']);
        $tests['phq9']['scores']['total'] = 27;
        $tests['phq9']['interpretation']['severity'] = 'Severe';
        $document = app(PsychologicalReportService::class)->build($this->appointment($tests));
        $this->assertSame('For Counseling', $document['recommendation']);
        $this->assertFalse($document['complete']);
    }

    public function test_missing_unscored_and_wrong_category_appointments_are_rejected(): void
    {
        $this->login();
        $this->get('/admin/guidance/report/preview/999999')->assertNotFound();
        $appointment = $this->appointment([]);
        foreach (['preview', 'download'] as $action) {
            $this->get('/admin/guidance/report/'.$action.'/'.$appointment->getKey())->assertRedirect('/admin/exports')->assertSessionHas('error');
        }
        $appointment = $this->appointment();
        $appointment->update(['status' => 'In-Progress']);
        $this->get('/admin/guidance/report/preview/'.$appointment->getKey())->assertRedirect('/admin/exports');
        $appointment->update(['status' => 'Completed', 'test_category' => 'career', 'test_type' => 'career']);
        $this->get('/admin/guidance/report/preview/'.$appointment->getKey())->assertNotFound();
    }

    public function test_actual_pdf_and_docx_contain_the_official_report(): void
    {
        $this->login();
        $appointment = $this->appointment();
        $pdf = $this->get('/admin/guidance/report/download/'.$appointment->getKey().'?format=pdf')->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->assertStringStartsWith('%PDF-', $pdf->getContent());
        $this->assertSame(1, preg_match_all('/\/Type\s*\/Page\b/', $pdf->getContent()), 'The standard report should fit on one A4 page.');
        $response = $this->get('/admin/guidance/report/download/'.$appointment->getKey().'?format=docx')->assertOk()->assertDownload()->assertHeader('Content-Type', 'application/vnd.openxmlformats-officedocument.wordprocessingml.document');
        $path = tempnam(sys_get_temp_dir(), 'psych_report_test_');
        try {
            file_put_contents($path, $response->getContent());
            $zip = new \ZipArchive();
            $this->assertTrue($zip->open($path));
            $xml = $zip->getFromName('word/document.xml');
            $this->assertStringContainsString('<w:tblW w:w="5000" w:type="pct"', $xml);
            $this->assertStringNotContainsString('<w:tblW w:w="100" w:type="pct"', $xml);
            $this->assertNotFalse(simplexml_load_string($xml));
            $this->assertStringContainsString('OFFICE OF ADMISSION AND GUIDANCE SERVICES', $xml);
            $this->assertStringContainsString('Ana &amp; &lt;Student&gt; Santos', $xml);
            $this->assertStringContainsString('[X] Fit for deployment', $xml);
            $this->assertStringContainsString('Doc. Stamp Tax Paid', $xml);
            $this->assertSame(6, substr_count($xml, '[X]'));
            $zip->close();
        } finally {
            unlink($path);
        }
    }

    public function test_legacy_single_test_summaries_are_supported_without_claiming_full_completion(): void
    {
        $this->login();
        $appointment = $this->appointment();
        $appointment->response->update(['score_summary' => ['test_type' => 'phq9', 'scores' => ['total' => 27]]]);
        $this->get('/admin/guidance/report/preview/'.$appointment->getKey())->assertOk()->assertSee('PHQ-9: Severe selected')->assertSee('[X] For Counseling')->assertSee('Incomplete assessment');
    }

    public function test_invalid_format_and_generation_failures_are_handled(): void
    {
        $this->login();
        $appointment = $this->appointment();
        $this->getJson('/admin/guidance/report/download/'.$appointment->getKey().'?format=exe')->assertUnprocessable();
        $this->mock(DocumentExportService::class, fn ($mock) => $mock->shouldReceive('render')->once()->andThrow(new \Error('Sensitive path')));
        $this->get('/admin/guidance/report/download/'.$appointment->getKey().'?format=docx')->assertRedirect('/admin/exports')->assertSessionHas('error', 'Unable to generate the document. Please contact the system administrator or try another format.');
    }

    public function test_reports_support_batch_metadata_without_a_linked_request(): void
    {
        $this->login();
        $appointment = $this->appointment();
        $batch = \App\Models\GuidanceTestBatch::create(['batch_name' => 'Source Class', 'batch_token' => str_repeat('c', 64), 'course' => 'BSIT', 'year_section' => '4B', 'test_type' => 'Psychological Assessment', 'reason_for_request' => 'Internship']);
        $appointment->update(['service_request_id' => null, 'source_batch_id' => $batch->getKey(), 'origin_course' => null, 'origin_section' => null]);
        $this->get('/admin/guidance/report/preview/'.$appointment->getKey())->assertOk()->assertSee('4B')->assertSee('Internship')->assertDontSee('OR-12345');
        $appointment->update(['source_batch_id' => null]);
        $this->get('/admin/guidance/report/preview/'.$appointment->getKey())->assertOk()->assertSee('Not specified');
    }
}
