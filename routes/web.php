<?php

use App\Http\Controllers\AnswerSheetController;
use App\Http\Controllers\ApplicantController;
use App\Http\Controllers\AttendanceController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\PasswordResetController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\ExamMonitoringController;
use App\Http\Controllers\ExamResultController;
use App\Http\Controllers\QrCheckinController;
use App\Http\Controllers\SessionApplicantController;
use App\Http\Controllers\TestSessionController;
use App\Http\Controllers\StudentPortalController;
use App\Http\Controllers\PsychologicalRequestController;
use App\Http\Controllers\GuidanceAssessmentController;
use App\Http\Controllers\AdmissionEvaluationController;
use Illuminate\Support\Facades\Route;
use App\Http\Middleware\PreventBackHistory;

Route::redirect('/', '/portal');
// Read-only exports remain available for historical cycles as well as active ones.
foreach (['admin', 'staff'] as $exportRole) {
    Route::middleware(['auth', PreventBackHistory::class, 'role:'.$exportRole, \App\Http\Middleware\PrivateGuidanceResponse::class])
        ->prefix($exportRole)->name($exportRole.'.')->group(function () use ($exportRole) {
            $exports = \App\Http\Controllers\DocumentExportController::class;
            Route::get('/exports', [$exports, 'index'])->name('exports.index');
            Route::get('/analytics/export', [\App\Http\Controllers\AnalyticsController::class, 'exportReport'])->name('analytics.export');
            foreach (array_keys(\App\Services\ExportReportService::TYPES) as $module) {
                if ($module === 'admission' && $exportRole !== 'admin') continue;
                Route::get('/'.$module.'/export', [$exports, 'export'])->defaults('module', $module)->name($module.'.export');
                Route::get('/'.$module.'/print-masterlist', [$exports, 'printMasterlist'])->defaults('module', $module)->name($module.'.print-masterlist');
            }
        });
}
Route::middleware(['auth', PreventBackHistory::class, 'role:admin,staff'])->prefix('api/notifications')->name('api.notifications.')->group(function (): void {
    Route::post('/{notification}/read', [\App\Http\Controllers\GuidanceNotificationController::class, 'read'])->name('read');
    Route::post('/clear-module', [\App\Http\Controllers\GuidanceNotificationController::class, 'clearModule'])->name('clear-module');
});
Route::middleware(\App\Http\Middleware\PrivateGuidanceResponse::class)->group(function () {
    $batch = \App\Http\Controllers\GuidanceBatchController::class;
    Route::get('/test/batch-join/{token}', [$batch, 'join'])->name('guidance.batch.join');
    Route::post('/test/batch-join/{token}/verify', [$batch, 'verify'])->name('guidance.batch.verify');
    Route::post('/test/batch-join/{token}/receipt', [$batch, 'receipt'])->middleware('throttle:guidance-exam')->name('guidance.batch.receipt');
    Route::get('/test/batch-join/{token}/state', [$batch, 'state'])->middleware('throttle:guidance-exam')->name('guidance.batch.state');
    foreach (['staff', 'admin'] as $role) {
        Route::middleware(['auth', PreventBackHistory::class, 'role:'.$role])->prefix($role.'/guidance-batches')->name($role.'.guidance-batches.')->group(function () use ($batch) {
            Route::get('/', [$batch, 'index'])->name('index');
            Route::post('/', [$batch, 'store'])->name('store');
            Route::post('/{batch}/action', [$batch, 'action'])->name('action');
            Route::post('/{batch}/roster', [$batch, 'uploadRoster'])->name('roster');
            Route::post('/{batch}/students', [$batch, 'addStudent'])->name('students');
            Route::patch('/{batch}/archive', [\App\Http\Controllers\GuidanceArchiveManagementController::class, 'updateBatch'])->name('archive.update');
            Route::post('/{batch}/restore', [\App\Http\Controllers\GuidanceArchiveManagementController::class, 'restoreBatch'])->name('archive.restore');
            Route::get('/{batch}/qr', [$batch, 'qr'])->name('qr');
            Route::get('/{batch}/print', \App\Http\Controllers\GuidanceBatchPrintController::class)->name('print');
        });
    }
});
Route::get('/portal', [StudentPortalController::class, 'index'])->name('portal.index');
Route::middleware(\App\Http\Middleware\PrivateGuidanceResponse::class)->prefix('request/batch-join/{token}')->name('document.batch.')->group(function () {
    $controller = \App\Http\Controllers\DocumentRequestController::class;
    Route::get('/', [$controller, 'join'])->name('join');
    Route::post('/verify', [$controller, 'verify'])->middleware('throttle:guidance-identity')->name('verify');
    Route::post('/receipt', [$controller, 'receipt'])->middleware('throttle:guidance-exam')->name('receipt');
});
Route::post('/portal/requests', [StudentPortalController::class, 'store'])->middleware('throttle:10,1')->name('portal.store');
Route::get('/portal/requests', fn () => redirect('/portal'));
Route::post('/portal/track', [StudentPortalController::class, 'track'])->middleware('throttle:10,1')->name('portal.track');
Route::get('/portal/track', fn () => redirect('/portal#track'));
Route::post('/portal/psychological/receipt', [PsychologicalRequestController::class, 'upload'])->middleware('throttle:10,1')->name('portal.receipt');
Route::get('/portal/psychological/receipt', fn () => redirect('/portal#track'));

// Guidance online assessments (student-facing, no auth required — gated by reference)
Route::get('/portal/assessment/{reference}/{test}', fn () => redirect('/portal?service=good-moral#track')->with('portal_notice', 'Use your verified guidance QR pass to take an assessment.'))->name('guidance.test.show');
Route::post('/portal/assessment/{reference}/{test}', fn () => abort(410, 'Use a verified guidance QR pass.'))->name('guidance.test.submit');

Route::middleware(\App\Http\Middleware\PrivateGuidanceResponse::class)->group(function () {
    $controller = \App\Http\Controllers\GuidanceAppointmentController::class;
    Route::post('/api/test/log-strike', [\App\Http\Controllers\GuidanceSecurityController::class, 'store'])->middleware('throttle:guidance-strikes')->name('guidance.log-strike');
    Route::get('/test/take/{token}/complete', [$controller, 'complete'])->name('guidance.complete');
    Route::post('/api/submit-request', [StudentPortalController::class, 'store'])->middleware('throttle:10,1')->name('api.submit-request');
    Route::post('/api/upload-receipt', [\App\Http\Controllers\GuidanceTrackingController::class, 'uploadReceipt'])->middleware('throttle:10,1')->name('api.upload-receipt');
    Route::post('/api/track-request', \App\Http\Controllers\GuidanceTrackingController::class)->middleware('throttle:10,1')->name('api.track-request');
    Route::post('/portal/guidance/receipt', [\App\Http\Controllers\GuidanceTrackingController::class, 'uploadReceipt'])->middleware('throttle:10,1')->name('guidance.receipt');
    Route::get('/portal/guidance/request', [$controller, 'create'])->name('guidance.request');
    Route::post('/portal/guidance/request', [$controller, 'store'])->middleware('throttle:10,1')->name('guidance.request.store');
    Route::post('/portal/guidance/track', [$controller, 'track'])->middleware('throttle:10,1')->name('guidance.track');
    Route::get('/test/take/{token}', [$controller, 'take'])->middleware('throttle:guidance-exam')->name('guidance.take');
    Route::post('/test/take/{token}/start', [$controller, 'start'])->middleware('throttle:guidance-exam')->name('guidance.start');
    Route::post('/test/take/{token}/progress', [$controller, 'saveProgress'])->middleware('throttle:guidance-exam')->name('guidance.progress');
    Route::get('/test/take/{token}/state', [$controller, 'state'])->middleware('throttle:guidance-exam')->name('guidance.state');
    Route::post('/test/take/{token}', [$controller, 'submit'])->middleware('throttle:guidance-exam')->name('guidance.submit');
    foreach (['staff', 'admin'] as $role) Route::middleware(['auth', PreventBackHistory::class, 'role:'.$role])->prefix($role.'/guidance-appointments')->name($role.'.guidance-appointments.')->group(function () {
        $controller = \App\Http\Controllers\AdminGuidanceController::class;
        Route::get('/', [$controller, 'index'])->name('index');
        Route::get('/archive', [$controller, 'index'])->name('archive');
        Route::get('/archive/export', [$controller, 'export'])->name('export');
        Route::post('/archive', [$controller, 'archiveSelected'])->name('archive-selected');
        Route::get('/analytics', [\App\Http\Controllers\AnalyticsController::class, 'index'])->name('analytics');
        Route::get('/results', [$controller, 'results'])->name('results');
        Route::get('/completed', [$controller, 'completed'])->name('completed');
        Route::get('/security-incidents', [\App\Http\Controllers\GuidanceSecurityController::class, 'feed'])->name('security-incidents');
        Route::post('/{appointment}/terminate', [\App\Http\Controllers\GuidanceSecurityController::class, 'terminate'])->name('terminate');
        Route::get('/{appointment}/results', [$controller, 'showResults'])->name('show-results');
        Route::get('/{appointment}/career-report', \App\Http\Controllers\CareerReportController::class)->name('career-report');
        Route::get('/{appointment}/review', [$controller, 'review'])->name('review');
        Route::patch('/{appointment}/student', [\App\Http\Controllers\GuidanceArchiveManagementController::class, 'updateAppointment'])->name('student.update');
        Route::post('/{appointment}/restore', [\App\Http\Controllers\GuidanceArchiveManagementController::class, 'restoreAppointment'])->name('restore');
        Route::delete('/{appointment}/archive', [\App\Http\Controllers\GuidanceArchiveManagementController::class, 'deleteAppointment'])->name('archive.destroy');
        Route::post('/{appointment}/evaluate', [$controller, 'evaluate'])->name('evaluate');
        Route::post('/{appointment}/resume', [$controller, 'resumeTerminated'])->name('resume');
        Route::post('/{appointment}/verify', [$controller, 'verify'])->name('verify');
        Route::get('/{appointment}/receipt', [$controller, 'receipt'])->name('receipt');
    });
});

Route::middleware([PreventBackHistory::class, 'guest'])->group(function (): void {
    Route::get('/login', [AuthController::class, 'create'])->name('login');
    Route::post('/login', [AuthController::class, 'store'])->name('login.store');
    Route::get('/forgot-password', [PasswordResetController::class, 'request'])->name('password.request');
    Route::post('/forgot-password', [PasswordResetController::class, 'email'])
        ->middleware('throttle:6,1')
        ->name('password.email');
    Route::get('/reset-password/{token}', [PasswordResetController::class, 'reset'])->name('password.reset');
    Route::post('/reset-password', [PasswordResetController::class, 'update'])->name('password.update');
});

Route::post('/logout', [AuthController::class, 'destroy'])
    ->middleware(['auth', PreventBackHistory::class])
    ->name('logout');

Route::get('/check-in/{token}', [QrCheckinController::class, 'show'])->name('checkin.show');
Route::post('/check-in/{token}', [QrCheckinController::class, 'verify'])->name('checkin.verify');
Route::get('/waiting', [QrCheckinController::class, 'waiting'])->name('checkin.waiting');
Route::get('/answer-sheet', [AnswerSheetController::class, 'show'])->name('answers.show');
Route::post('/answer-sheet/save-progress', [AnswerSheetController::class, 'saveProgress'])->name('answers.save-progress');
Route::post('/answer-sheet', [AnswerSheetController::class, 'submit'])->name('answers.submit');
Route::get('/answer-sheet/completed', [AnswerSheetController::class, 'complete'])->name('answers.complete');

Route::middleware([PreventBackHistory::class, \App\Http\Middleware\PrivateGuidanceResponse::class])->prefix('admission/checkin')->name('admission.checkin.')->group(function () {
    Route::get('/{session_token}', [\App\Http\Controllers\AdmissionCheckinController::class, 'show'])->name('show');
    Route::post('/{session_token}', [\App\Http\Controllers\AdmissionCheckinController::class, 'verify'])->name('verify');
    Route::post('/{session_token}/verify', [\App\Http\Controllers\AdmissionCheckinController::class, 'verify']);
    Route::get('/{session_token}/waiting', [\App\Http\Controllers\AdmissionCheckinController::class, 'waiting'])->name('waiting');
    Route::get('/{session_token}/state', [\App\Http\Controllers\AdmissionCheckinController::class, 'state'])->name('state');
});
Route::middleware([PreventBackHistory::class, \App\Http\Middleware\PrivateGuidanceResponse::class])->group(function () {
    Route::get('/admission/waiting/{session_token}', [\App\Http\Controllers\AdmissionCheckinController::class, 'waiting'])->name('admission.waiting');
    Route::get('/admission/waiting/{session_token}/state', [\App\Http\Controllers\AdmissionCheckinController::class, 'state'])->name('admission.waiting.state');
});
Route::middleware(['auth', PreventBackHistory::class, 'role:admin'])->group(function () {
    Route::get('/admission/check-in/{session_token}', [\App\Http\Controllers\AdmissionCheckinController::class, 'show']);
    Route::post('/admission/check-in/{session_token}', [\App\Http\Controllers\AdmissionCheckinController::class, 'verify']);
    Route::post('/admission/check-in/{session_token}/verify', [\App\Http\Controllers\AdmissionCheckinController::class, 'verify']);
    Route::get('/admission/check-in/{session_token}/waiting', [\App\Http\Controllers\AdmissionCheckinController::class, 'waiting']);
});

Route::middleware([PreventBackHistory::class, \App\Http\Middleware\PrivateGuidanceResponse::class])->prefix('admission/take/{token}')->name('admission.')->group(function () {
    $exam = \App\Http\Controllers\AdmissionExamController::class;
    Route::get('/', [$exam, 'take'])->name('take');
    Route::get('/state', [$exam, 'state'])->name('state');
    Route::post('/', [$exam, 'submit'])->middleware('throttle:guidance-exam')->name('submit');
    Route::post('/strike', [$exam, 'strike'])->middleware('throttle:guidance-strikes')->name('strike');
});
Route::get('/admission/complete', fn () => view('admin.admission.complete'))
    ->middleware([PreventBackHistory::class, \App\Http\Middleware\PrivateGuidanceResponse::class])
    ->name('admission.complete');
Route::get('/admission/terminated', [\App\Http\Controllers\AdmissionExamController::class, 'terminated'])
    ->middleware([PreventBackHistory::class, \App\Http\Middleware\PrivateGuidanceResponse::class])
    ->name('admission.terminated');

Route::middleware(['auth', PreventBackHistory::class, 'role:staff'])->prefix('staff')->name('staff.settings.')->group(function (): void {
    Route::get('/settings', [\App\Http\Controllers\StaffSettingsController::class, 'index'])->name('index');
    Route::post('/settings', [\App\Http\Controllers\StaffSettingsController::class, 'update'])->name('update');
});

Route::middleware(['auth', PreventBackHistory::class, 'role:staff'])->prefix('staff')->name('staff.')->group(function (): void {
    Route::get('/password-choice', [\App\Http\Controllers\StaffSettingsController::class, 'passwordChoice'])->name('password-choice');
    Route::post('/password-choice/keep', [\App\Http\Controllers\StaffSettingsController::class, 'keepTemporaryPassword'])->name('password-choice.keep');
});

foreach (['staff', 'admin'] as $role) Route::middleware(['auth', PreventBackHistory::class, 'role:'.$role])->prefix($role)->name($role.'.')->group(function (): void {
    Route::get('/notifications', [\App\Http\Controllers\GuidanceNotificationController::class, 'index'])->name('notifications.index');
    Route::post('/notifications/{notification}/read', [\App\Http\Controllers\GuidanceNotificationController::class, 'read'])->name('notifications.read');
    Route::get('/notifications/{notification}/review', [\App\Http\Controllers\GuidanceNotificationController::class, 'review'])->name('notifications.review');
    Route::get('/requests/{serviceRequest}/details', [\App\Http\Controllers\GuidanceNotificationController::class, 'details'])->name('requests.details');
    Route::get('/dashboard', DashboardController::class)->name('dashboard');
    Route::get('/archive', [\App\Http\Controllers\AdminArchiveController::class, 'index'])->name('archive');
    Route::patch('/archive/testing/{serviceRequest}', [\App\Http\Controllers\GuidanceArchiveManagementController::class, 'updateRequest'])->name('archive.testing.update');
    Route::post('/archive/testing/{serviceRequest}/restore', [\App\Http\Controllers\GuidanceArchiveManagementController::class, 'restoreRequest'])->name('archive.testing.restore');
    Route::delete('/archive/requests/{serviceRequest}', [\App\Http\Controllers\AdminArchiveController::class, 'destroyRequest'])->name('archive.requests.destroy');
    Route::delete('/archive/batches/{batch}', [\App\Http\Controllers\AdminArchiveController::class, 'destroyBatch'])->name('archive.batches.destroy');
    Route::get('/analytics', [\App\Http\Controllers\AnalyticsController::class, 'dashboard'])->name('analytics');
    Route::get('/analytics/export/pdf', [\App\Http\Controllers\AnalyticsController::class, 'exportPdf'])->name('analytics.export.pdf');
    Route::get('/analytics/export/excel', [\App\Http\Controllers\AnalyticsController::class, 'exportExcel'])->name('analytics.export.excel');
    Route::get('/analytics/assessment-summary/{format}', [\App\Http\Controllers\AnalyticsController::class, 'exportAssessmentSummary'])->whereIn('format', ['xlsx', 'docx'])->name('analytics.assessment-summary.export');
    Route::get('/analytics/confidential-profile/{response}', [\App\Http\Controllers\AnalyticsController::class, 'confidentialProfile'])->name('analytics.confidential-profile');
    Route::post('/analytics/intervention/{appointment}', [\App\Http\Controllers\AnalyticsController::class, 'updateIntervention'])->name('analytics.intervention');
    Route::post('/analytics/proctor-action/{appointment}', [\App\Http\Controllers\AnalyticsController::class, 'proctorAction'])->name('analytics.proctor-action');
    Route::post('/analytics/toggle-proctor-override', [\App\Http\Controllers\AnalyticsController::class, 'toggleProctorOverride'])->name('analytics.toggle-proctor-override');
    Route::get('/analytics/live-stats', [\App\Http\Controllers\AnalyticsController::class, 'liveStats'])->name('analytics.live-stats');
    Route::get('/psychological', [PsychologicalRequestController::class, 'index'])->middleware(\App\Http\Middleware\PrivateGuidanceResponse::class)->name('psychological.index');
    Route::get('/psychological/batches', [\App\Http\Controllers\GuidanceBatchController::class, 'index'])->defaults('module', 'psychological')->name('psychological.batches');
    Route::post('/psychological/batches', [\App\Http\Controllers\GuidanceBatchController::class, 'store'])->defaults('module', 'psychological')->name('psychological.batches.store');
    Route::get('/psychological/analytics', [\App\Http\Controllers\AnalyticsController::class, 'index'])->middleware(\App\Http\Middleware\PrivateGuidanceResponse::class)->name('psychological.analytics');
    Route::get('/psychological/archive', [PsychologicalRequestController::class, 'index'])->defaults('mode', 'archive')->middleware(\App\Http\Middleware\PrivateGuidanceResponse::class)->name('psychological.archive');
    Route::get('/psychological/certificate/{appointment}', \App\Http\Controllers\AssessmentCertificateController::class)
        ->defaults('certificate_type', 'psychological')->whereNumber('appointment')
        ->middleware(\App\Http\Middleware\PrivateGuidanceResponse::class)->name('psychological.certificate');
    Route::patch('/psychological/{serviceRequest}', [PsychologicalRequestController::class, 'update'])->name('psychological.update');
    Route::get('/psychological/{serviceRequest}/receipt', [PsychologicalRequestController::class, 'proof'])->name('psychological.proof');

    Route::get('/guidance-testing', [\App\Http\Controllers\AdminGuidanceController::class, 'index'])->middleware(\App\Http\Middleware\PrivateGuidanceResponse::class)->name('guidance.index');
    Route::get('/guidance/report', [\App\Http\Controllers\AdminGuidanceController::class, 'report'])->name('guidance.report');
    Route::get('/guidance/report/preview/{appointment}', [\App\Http\Controllers\GuidanceReportController::class, 'preview'])->whereNumber('appointment')->middleware(\App\Http\Middleware\PrivateGuidanceResponse::class)->name('guidance.report.preview');
    Route::get('/guidance/report/download/{appointment}', [\App\Http\Controllers\GuidanceReportController::class, 'download'])->whereNumber('appointment')->middleware(\App\Http\Middleware\PrivateGuidanceResponse::class)->name('guidance.report.download');
    Route::get('/guidance/answer-sheet/{appointment}', \App\Http\Controllers\AssessmentAnswerSheetController::class)->whereNumber('appointment')->middleware(\App\Http\Middleware\PrivateGuidanceResponse::class)->name('guidance.answer-sheet');
    Route::get('/documents/report', [\App\Http\Controllers\DocumentRequestController::class, 'report'])->name('documents.report');
    Route::get('/guidance-testing/submissions/{submission}', [GuidanceAssessmentController::class, 'staffReview'])->name('guidance.submission.show');
    Route::patch('/guidance-testing/submissions/{submission}/notes', [GuidanceAssessmentController::class, 'staffNotes'])->name('guidance.submission.notes');
    foreach (['good-moral', 'exit-form'] as $documentModule) {
        $document = \App\Http\Controllers\DocumentRequestController::class;
        Route::get('/'.$documentModule, [$document, 'index'])->defaults('module', $documentModule)->name($documentModule);
        Route::get('/'.$documentModule.'/batches', [$document, 'batches'])->defaults('module', $documentModule)->name($documentModule.'.batches');
        Route::post('/'.$documentModule.'/batches', [$document, 'store'])->defaults('module', $documentModule)->name($documentModule.'.batches.store');
        Route::get('/'.$documentModule.'/archive', [$document, 'index'])->defaults('module', $documentModule)->defaults('mode', 'archive')->name($documentModule.'.archive');
        Route::get('/'.$documentModule.'/analytics', [$document, 'analytics'])->defaults('module', $documentModule)->name($documentModule.'.analytics');
        Route::patch('/'.$documentModule.'/{serviceRequest}', [$document, 'update'])->defaults('module', $documentModule)->name($documentModule.'.update');
    }
    Route::get('/document-requests/{serviceRequest}/receipt', [\App\Http\Controllers\DocumentRequestController::class, 'proof'])->name('documents.proof');
    // Personality Module (Process & UI Parity)
    Route::get('/personality', [PsychologicalRequestController::class, 'index'])->defaults('module', 'personality')->middleware(\App\Http\Middleware\PrivateGuidanceResponse::class)->name('personality.index');
    Route::get('/personality/batches', [\App\Http\Controllers\GuidanceBatchController::class, 'index'])->defaults('module', 'personality')->name('personality.batches');
    Route::post('/personality/batches', [\App\Http\Controllers\GuidanceBatchController::class, 'store'])->defaults('module', 'personality')->name('personality.batches.store');
    Route::get('/personality/analytics', [\App\Http\Controllers\AnalyticsController::class, 'index'])->defaults('module', 'personality')->middleware(\App\Http\Middleware\PrivateGuidanceResponse::class)->name('personality.analytics');
    Route::get('/personality/archive', [PsychologicalRequestController::class, 'index'])->defaults('mode', 'archive')->defaults('module', 'personality')->middleware(\App\Http\Middleware\PrivateGuidanceResponse::class)->name('personality.archive');
    Route::get('/personality/certificate/{appointment}', \App\Http\Controllers\AssessmentCertificateController::class)
        ->defaults('certificate_type', 'personality')->whereNumber('appointment')
        ->middleware(\App\Http\Middleware\PrivateGuidanceResponse::class)->name('personality.certificate');
    Route::patch('/personality/{serviceRequest}', [PsychologicalRequestController::class, 'update'])->name('personality.update');
    Route::get('/personality/{serviceRequest}/receipt', [PsychologicalRequestController::class, 'proof'])->name('personality.proof');

    // Career Module (Process & UI Parity)
    Route::get('/career', [PsychologicalRequestController::class, 'index'])->defaults('module', 'career')->middleware(\App\Http\Middleware\PrivateGuidanceResponse::class)->name('career.index');
    Route::get('/career/batches', [\App\Http\Controllers\GuidanceBatchController::class, 'index'])->defaults('module', 'career')->name('career.batches');
    Route::post('/career/batches', [\App\Http\Controllers\GuidanceBatchController::class, 'store'])->defaults('module', 'career')->name('career.batches.store');
    Route::get('/career/analytics', [\App\Http\Controllers\AnalyticsController::class, 'index'])->defaults('module', 'career')->middleware(\App\Http\Middleware\PrivateGuidanceResponse::class)->name('career.analytics');
    Route::get('/career/archive', [PsychologicalRequestController::class, 'index'])->defaults('mode', 'archive')->defaults('module', 'career')->middleware(\App\Http\Middleware\PrivateGuidanceResponse::class)->name('career.archive');
    Route::get('/career/certificate/{appointment}', \App\Http\Controllers\AssessmentCertificateController::class)
        ->defaults('certificate_type', 'career')->whereNumber('appointment')
        ->middleware(\App\Http\Middleware\PrivateGuidanceResponse::class)->name('career.certificate');
    Route::patch('/career/{serviceRequest}', [PsychologicalRequestController::class, 'update'])->name('career.update');
    Route::get('/career/{serviceRequest}/receipt', [PsychologicalRequestController::class, 'proof'])->name('career.proof');

    // Backward compatibility aliases
    Route::get('/personality-queue', [PsychologicalRequestController::class, 'index'])->defaults('module', 'personality')->name('personality');
    Route::get('/career-queue', [PsychologicalRequestController::class, 'index'])->defaults('module', 'career')->name('career');
    Route::get('/testing-requests', [StudentPortalController::class, 'inbox'])->defaults('service', 'testing')->name('testing-requests');
    Route::patch('/requests/{serviceRequest}', [StudentPortalController::class, 'update'])->name('requests.update');
});

Route::middleware(['auth', PreventBackHistory::class, 'role:admin'])->prefix('admin')->name('admin.')->group(function (): void {
    Route::get('/audit-logs', [\App\Http\Controllers\AdminAuditLogController::class, 'index'])->name('audit-logs');
    Route::prefix('admission')->name('admission.')->middleware('admission.cycle')->group(function () {
        Route::get('/analytics', [\App\Http\Controllers\AdmissionOverviewController::class, 'analytics'])->name('analytics');
        Route::get('/archive', [\App\Http\Controllers\AdmissionOverviewController::class, 'archive'])->name('archive');
        $c = \App\Http\Controllers\AdmissionPipelineController::class;
        Route::get('/', [$c, 'index'])->name('index');
        Route::post('/cycles/{cycle?}', [$c, 'cycle'])->name('cycles.save');
        Route::post('/cycles/{cycle}/activate', [$c, 'activate'])->name('cycles.activate');
        Route::post('/cycles/{cycle}/archive', [$c, 'archive'])->name('cycles.archive');
        Route::post('/cycles/{cycle}/complete', [$c, 'complete'])->name('cycles.complete');
        Route::post('/quotas', [$c, 'quota'])->name('quotas.save');
        Route::get('/answer-key', [$c, 'answerKey'])->name('answer-key.index');
        Route::post('/answer-key', [$c, 'key'])->name('answer-key.save');
        Route::get('/masterlist', [$c, 'masterlist'])->name('masterlist');
        Route::post('/batches', [\App\Http\Controllers\AdmissionSessionController::class, 'storeBatch'])->name('batches.store');
        Route::put('/batches/{batch}', [\App\Http\Controllers\AdmissionSessionController::class, 'updateBatch'])->name('batches.update');
        Route::delete('/batches/{batch}', [\App\Http\Controllers\AdmissionSessionController::class, 'destroyBatch'])->name('batches.destroy');
        Route::get('/batches/{batch}/print-masterlist', [\App\Http\Controllers\AdmissionSessionController::class, 'printBatchMasterlist'])->name('batches.print-masterlist');
        Route::get('/batches/{batch}/print-paper-answer-sheets', [\App\Http\Controllers\AdmissionSessionController::class, 'printBatchPaperAnswerSheets'])->name('batches.print-paper-answer-sheets');
        Route::get('/sessions/{session}/print-masterlist', [\App\Http\Controllers\AdmissionSessionController::class, 'printMasterlist'])->name('sessions.print-masterlist');
        Route::get('/sessions/{session}/print-paper-answer-sheets', [\App\Http\Controllers\AdmissionSessionController::class, 'printPaperAnswerSheets'])->name('sessions.print-paper-answer-sheets');
        Route::get('/sessions/{session}/print-qr', [\App\Http\Controllers\AdmissionSessionController::class, 'printQr'])->name('sessions.print-qr');
        Route::get('/sessions/{session}/poll', [\App\Http\Controllers\AdmissionSessionController::class, 'monitorPoll'])->name('sessions.poll');
        Route::post('/sessions/{session}/reassign/{applicant}', [\App\Http\Controllers\AdmissionSessionController::class, 'reassignApplicant'])->name('sessions.reassign-applicant');
        Route::post('/sessions/{session}/reassign-absent-bulk', [\App\Http\Controllers\AdmissionSessionController::class, 'reassignAbsentBulk'])->name('sessions.reassign-absent-bulk');
        Route::post('/sessions/{session}/checkin/{applicant}', [\App\Http\Controllers\AdmissionSessionController::class, 'checkinApplicant'])->name('sessions.checkin-applicant');
        Route::post('/sessions/{session}/mark-absent/{applicant}', [\App\Http\Controllers\AdmissionSessionController::class, 'markAbsentApplicant'])->name('sessions.mark-absent-applicant');
        Route::post('/sessions/unterminate/{applicant}', [\App\Http\Controllers\AdmissionSessionController::class, 'unterminate'])->name('sessions.unterminate');
        Route::post('/api/admission/reset-strikes/{applicant}', [\App\Http\Controllers\AdmissionSessionController::class, 'unterminate'])->name('api.reset-strikes');
        Route::resource('sessions', \App\Http\Controllers\AdmissionSessionController::class);
        Route::post('/sessions/scan-omr', [\App\Http\Controllers\AdmissionSessionController::class, 'scanOmr'])->name('sessions.scan-omr');
        Route::post('/sessions/{session}/status', [\App\Http\Controllers\AdmissionSessionController::class, 'updateStatus'])->name('sessions.status');
        Route::post('/sessions/{session}/complete', [\App\Http\Controllers\AdmissionSessionController::class, 'complete'])->name('sessions.complete');
        Route::post('/sessions/assign-range', [$c, 'assignSessionRange'])->name('sessions.assign-range');
        Route::get('/encoding-sheet', [$c, 'encodingSheet'])->name('encoding-sheet');
        Route::get('/encoding-sheet/export', [$c, 'exportApplicants'])->name('encoding-sheet.export');
        Route::post('/encoding-sheet', [$c, 'saveEncodingSheet'])->name('encoding-sheet.save');
        Route::post('/applicants/store-batch-encoded', [\App\Http\Controllers\AdmissionApplicantController::class, 'storeBatchEncoded'])->name('applicants.store-batch-encoded');
        Route::post('/applicants/import', [$c, 'import'])->name('applicants.import');
        Route::post('/applicants/{applicant?}', [$c, 'saveApplicant'])->name('applicants.save');
        Route::post('/applicants/{applicant}/interview-score', [$c, 'saveInterviewScore'])->name('applicants.interview-score');
        Route::post('/applicants/{applicant}/token', [$c, 'issueToken'])->name('applicants.token');
        Route::get('/applicants/{applicant}/paper', [$c, 'paper'])->name('paper');
        Route::get('/scan-paper', [$c, 'scanner'])->name('scan-paper');
        Route::post('/scan-paper', [$c, 'scan'])->name('scan-paper.lookup');
        Route::get('/applicants/{applicant}/encode', [$c, 'encode'])->name('encode');
        Route::post('/applicants/{applicant}/encode', [$c, 'submitPaper'])->name('encode.submit');
        Route::get('/applicants/{applicant}/certificate', [$c, 'certificate'])->name('applicants.certificate');
        Route::get('/report', [$c, 'report'])->name('report');
        $reports = \App\Http\Controllers\AdmissionReportController::class;
        Route::post('/program-settings', [$reports, 'saveSettings'])->name('program-settings.save');
        Route::get('/reports/psu-cat-qualifiers', [$reports, 'psuCatQualifiers'])->name('reports.psu-cat-qualifiers');
        Route::match(['get', 'post'], '/reports/interview-qualifiers', [$reports, 'interviewQualifiers'])->name('reports.interview-qualifiers');
        Route::get('/reports/interview-non-qualifiers', [$reports, 'interviewNonQualifiers'])->name('reports.interview-non-qualifiers');
        Route::get('/reports/final-enrollment-qualified', [$reports, 'finalEnrollmentQualified'])->name('reports.final-enrollment-qualified');
        Route::get('/reports/final-enrollment-waitlisted', [$reports, 'finalEnrollmentWaitlisted'])->name('reports.final-enrollment-waitlisted');
        Route::get('/proctoring', fn () => view('admin.admission.incidents'))->name('proctoring');
        Route::get('/security-incidents', [\App\Http\Controllers\AdmissionExamController::class, 'incidents'])->name('incidents');
    });
    $settings = \App\Http\Controllers\GuidanceSettingsController::class;
    Route::get('/system-settings', [$settings, 'index'])->name('settings.index');
    Route::post('/system-settings/assessment-layout', [$settings, 'saveAssessmentLayouts'])->name('settings.assessment-layout.save');
    Route::post('/system-settings/assessment-layout/report-template', [$settings, 'uploadAssessmentReportTemplate'])->name('settings.assessment-layout.template');
    Route::post('/system-settings/courses/{course?}', [$settings, 'course'])->name('settings.course');
    Route::post('/system-settings/courses/{course}/toggle', [$settings, 'toggleCourse'])->name('settings.course.toggle');
    Route::post('/system-settings/users/{user?}', [$settings, 'user'])->name('settings.user');
    Route::delete('/system-settings/users/{user}', [$settings, 'destroyUser'])->name('settings.user.destroy');
    Route::view('/admission-cycle', 'staff.admission-cycle')->name('admission-cycle');
    Route::get('/admission-evaluation', [AdmissionEvaluationController::class, 'index'])->name('admission-evaluation.index');
    Route::post('/admission-evaluation', [AdmissionEvaluationController::class, 'store'])->name('admission-evaluation.store');
    Route::get('/admission-evaluation/passers', [AdmissionEvaluationController::class, 'passers'])->name('admission-evaluation.passers');

    Route::resource('applicants', ApplicantController::class)
        ->only(['index', 'create', 'store', 'edit', 'update']);
    Route::post('/applicants/import', [ApplicantController::class, 'import'])->name('applicants.import');

    Route::middleware('admission.cycle')->group(function () {
        Route::resource('sessions', TestSessionController::class)
            ->only(['index', 'create', 'store', 'edit', 'update', 'destroy']);

        Route::get('/sessions/{session}/assignments', [SessionApplicantController::class, 'index'])->name('sessions.assignments.index');
        Route::post('/sessions/{session}/assignments', [SessionApplicantController::class, 'store'])->name('sessions.assignments.store');
        Route::delete('/sessions/{session}/assignments/{assignment}', [SessionApplicantController::class, 'destroy'])->name('sessions.assignments.destroy');
        Route::post('/sessions/{session}/regenerate-qr', [SessionApplicantController::class, 'regenerateQr'])->name('sessions.regenerate-qr');

        Route::get('/sessions/{session}/monitoring', [ExamMonitoringController::class, 'show'])->name('sessions.monitoring.show');
        Route::post('/sessions/{session}/start', [ExamMonitoringController::class, 'start'])->name('sessions.monitoring.start');
        Route::get('/sessions/{session}/stats', [ExamMonitoringController::class, 'stats'])->name('sessions.monitoring.stats');
        Route::get('/sessions/{session}/attendance', [AttendanceController::class, 'index'])->name('sessions.attendance.index');
        Route::get('/sessions/{session}/answer-key', [ExamResultController::class, 'editAnswerKey'])->name('sessions.answer-key.edit');
        Route::post('/sessions/{session}/answer-key', [ExamResultController::class, 'updateAnswerKey'])->name('sessions.answer-key.update');
        Route::get('/sessions/{session}/results', [ExamResultController::class, 'index'])->name('sessions.results.index');
        Route::get('/sessions/{session}/results/{answerSheet}', [ExamResultController::class, 'show'])->name('sessions.results.show');
    });
});

Route::middleware(['auth', PreventBackHistory::class, 'role:admin,staff'])->get('/dashboard', function () {
    return redirect()->route(auth()->user()->role.'.dashboard');
})->name('dashboard');
