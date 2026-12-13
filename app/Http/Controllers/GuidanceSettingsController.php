<?php

namespace App\Http\Controllers;

use App\Mail\AccountCreatedMail;
use App\Models\Course;
use App\Models\GuidanceSetting;
use App\Models\User;
use App\Support\AssessmentReportTemplate;
use App\Support\CourseCatalog;
use Illuminate\Http\Request;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class GuidanceSettingsController extends Controller
{
    public function index()
    {
        // Seed standard courses if table is empty
        if (Course::count() === 0) {
            foreach (CourseCatalog::OPTIONS as $code => $name) {
                Course::firstOrCreate(['code' => $code], ['name' => $name, 'is_active' => true]);
            }
        }

        return view('staff.guidance-settings', [
            'courses' => Course::orderBy('code')->get(),
            'users' => User::whereHas('roleLookup', fn ($query) => $query->whereIn('slug', ['admin', 'staff']))
                ->with('roleLookup')->orderBy('name')->get(),
            'assessmentLayouts' => collect(['psychological', 'personality', 'career'])->mapWithKeys(fn ($module) => [$module => [
                'columns' => (int) GuidanceSetting::valueOf('assessment_layout.'.$module.'.columns', '1'),
                'spacing' => GuidanceSetting::valueOf('assessment_layout.'.$module.'.spacing', 'comfortable'),
            ]]),
            'reportTemplatePreview' => AssessmentReportTemplate::dataUri(),
            'reportTemplateUrl' => AssessmentReportTemplate::sourceUrl(),
            'reportHeaderPreview' => AssessmentReportTemplate::partDataUri('header'),
            'reportFooterPreview' => AssessmentReportTemplate::partDataUri('footer'),
        ]);
    }

    public function uploadAssessmentReportTemplate(Request $request)
    {
        $data = $request->validate([
            'report_template' => ['required', 'file', 'mimes:pdf,docx,png,jpg,jpeg', 'max:20480'],
        ]);

        $disk = Storage::disk('public');
        $file = $data['report_template'];
        $extension = strtolower($file->extension());
        $storedPath = $file->storeAs('assessment-layout', 'report-template-'.Str::uuid().'.'.$extension, 'public');
        abort_if(! $storedPath, 500, 'The report layout could not be saved.');

        $newPaths = [$storedPath];
        try {
            $pdfStoredPath = null;
            if ($extension === 'pdf') {
                $this->assertSinglePagePdf($disk->path($storedPath));
                $pdfStoredPath = $storedPath;
            } elseif ($extension === 'docx') {
                $renderedPdf = $this->convertWordTemplateToPdf($disk->path($storedPath));
                $pdfStoredPath = 'assessment-layout/report-template-rendered-'.Str::uuid().'.pdf';
                abort_unless($disk->put($pdfStoredPath, $renderedPdf), 500, 'The Word report layout could not be converted.');
                $newPaths[] = $pdfStoredPath;
            }

            $oldSource = GuidanceSetting::valueOf('assessment_report.template_path');
            $oldPdf = GuidanceSetting::valueOf('assessment_report.template_pdf_path');
            \Illuminate\Support\Facades\DB::transaction(function () use ($storedPath, $pdfStoredPath): void {
                GuidanceSetting::updateOrCreate(['key' => 'assessment_report.template_path'], ['value' => $storedPath]);
                if ($pdfStoredPath) {
                    GuidanceSetting::updateOrCreate(['key' => 'assessment_report.template_pdf_path'], ['value' => $pdfStoredPath]);
                } else {
                    GuidanceSetting::query()->whereKey('assessment_report.template_pdf_path')->delete();
                }
            });

            foreach (array_unique(array_filter([$oldSource, $oldPdf])) as $oldPath) {
                if (! in_array($oldPath, $newPaths, true)) {
                    $disk->delete($oldPath);
                }
            }
        } catch (\Throwable $exception) {
            foreach ($newPaths as $newPath) {
                $disk->delete($newPath);
            }
            throw $exception;
        }

        return redirect()->route('admin.settings.index', ['tab' => 'assessment-layout'])
            ->with('success', 'Shared assessment report layout updated. Psychological, career, and personality printouts and batch PDFs will use it.');
    }

    public function uploadAssessmentReportPart(Request $request, string $part)
    {
        abort_unless(in_array($part, ['header', 'footer'], true), 404);
        $field = $part.'_template';
        $data = $request->validate([$field => ['required', 'file', 'mimes:png,jpg,jpeg', 'max:20480']]);
        $disk = Storage::disk('public');
        $file = $data[$field];
        $path = $file->storeAs('assessment-layout', 'report-'.$part.'-'.Str::uuid().'.'.$file->extension(), 'public');
        abort_if(! $path, 500, 'The report '.$part.' could not be saved.');
        $key = 'assessment_report.'.$part.'_path';
        $oldPath = GuidanceSetting::valueOf($key);
        try {
            GuidanceSetting::updateOrCreate(['key' => $key], ['value' => $path]);
        } catch (\Throwable $exception) {
            $disk->delete($path);
            throw $exception;
        }
        if ($oldPath && $oldPath !== $path) $disk->delete($oldPath);

        return redirect()->route('admin.settings.index', ['tab' => 'assessment-layout'])
            ->with('success', 'Shared assessment report '.$part.' updated.');
    }

    private function assertSinglePagePdf(string $path): void
    {
        try {
            $pdf = new \setasign\Fpdi\Fpdi;
            abort_unless($pdf->setSourceFile($path) === 1, 422, 'Upload a one-page report layout.');
            $page = $pdf->importPage(1);
            $size = $pdf->getTemplateSize($page);
            abort_unless($size['width'] > 0 && $size['height'] > 0, 422, 'The PDF layout page is invalid.');
        } catch (\Throwable $exception) {
            if ($exception instanceof \Symfony\Component\HttpKernel\Exception\HttpException) {
                throw $exception;
            }
            throw \Illuminate\Validation\ValidationException::withMessages([
                'report_template' => 'The PDF is invalid or uses unsupported encryption/compression. Upload a standard, unprotected, one-page PDF.',
            ]);
        }
    }

    private function convertWordTemplateToPdf(string $docxPath): string
    {
        $htmlPath = tempnam(sys_get_temp_dir(), 'assessment-template-');
        if ($htmlPath === false) {
            throw new \RuntimeException('Unable to create a temporary layout file.');
        }
        try {
            $word = \PhpOffice\PhpWord\IOFactory::load($docxPath);
            \PhpOffice\PhpWord\IOFactory::createWriter($word, 'HTML')->save($htmlPath);
            $options = new \Dompdf\Options;
            $options->set('isRemoteEnabled', false);
            $options->set('isPhpEnabled', false);
            $pdf = new \Dompdf\Dompdf($options);
            $pdf->loadHtml((string) file_get_contents($htmlPath), 'UTF-8');
            $pdf->setPaper('A4', 'portrait');
            $pdf->render();
            $bytes = $pdf->output();
            $pdfPath = tempnam(sys_get_temp_dir(), 'assessment-template-pdf-');
            if ($pdfPath === false || $bytes === '') {
                throw new \RuntimeException('The Word layout could not be converted to PDF.');
            }
            file_put_contents($pdfPath, $bytes);
            $this->assertSinglePagePdf($pdfPath);

            return $bytes;
        } catch (\Throwable $exception) {
            if ($exception instanceof \Illuminate\Validation\ValidationException) {
                throw $exception;
            }

            throw \Illuminate\Validation\ValidationException::withMessages([
                'report_template' => 'The DOCX layout could not be read or converted. Upload a valid, unprotected Word document with a single A4 portrait page.',
            ]);
        } finally {
            @unlink($htmlPath);
            if (isset($pdfPath) && is_string($pdfPath)) {
                @unlink($pdfPath);
            }
        }
    }


    public function saveAssessmentLayouts(Request $request)
    {
        $data = $request->validate([
            'layouts' => ['required', 'array:psychological,personality,career'],
            'layouts.psychological' => ['required', 'array:columns,spacing'],
            'layouts.personality' => ['required', 'array:columns,spacing'],
            'layouts.career' => ['required', 'array:columns,spacing'],
            'layouts.psychological.columns' => ['required', 'integer', 'in:1,2,3'],
            'layouts.personality.columns' => ['required', 'integer', 'in:1,2,3'],
            'layouts.career.columns' => ['required', 'integer', 'in:1,2,3'],
            'layouts.psychological.spacing' => ['required', 'in:compact,comfortable'],
            'layouts.personality.spacing' => ['required', 'in:compact,comfortable'],
            'layouts.career.spacing' => ['required', 'in:compact,comfortable'],
        ]);

        \Illuminate\Support\Facades\DB::transaction(function () use ($data) {
            foreach ($data['layouts'] as $module => $layout) {
                foreach ($layout as $setting => $value) {
                    GuidanceSetting::updateOrCreate(
                        ['key' => "assessment_layout.{$module}.{$setting}"],
                        ['value' => (string) $value]
                    );
                }
            }
        });

        return redirect()->route('admin.settings.index', ['tab' => 'assessment-layout'])
            ->with('success', 'Assessment layouts saved. New assessment pages will use these display settings.');
    }

    public function course(Request $request, ?Course $course = null)
    {
        $data = $request->validate([
            'code' => ['required', 'string', 'max:50', Rule::unique('courses', 'code')->ignore($course?->id)],
            'name' => 'required|string|max:255',
            'is_active' => 'nullable',
        ]);

        $code = strtoupper(trim($data['code']));
        $isActive = $request->boolean('is_active', true);

        // Official campus programs cannot be disabled
        if ($course && array_key_exists($course->code, CourseCatalog::OPTIONS) && ! $isActive) {
            abort(422, 'Official campus programs cannot be disabled.');
        }

        // Only official campus programs can be added
        if (! $course && ! array_key_exists($code, CourseCatalog::OPTIONS)) {
            return back()->with('error', 'Only official campus programs may be configured.');
        }

        if ($course) {
            $course->update([
                'code' => $code,
                'name' => trim($data['name']),
                'is_active' => $isActive,
            ]);
            $msg = "Program '{$course->code}' updated successfully.";
        } else {
            Course::create([
                'code' => $code,
                'name' => trim($data['name']),
                'is_active' => $isActive,
            ]);
            $msg = "New program '{$code}' added successfully.";
        }

        return back()->with('success', $msg);
    }

    public function toggleCourse(Request $request, Course $course)
    {
        $course->update(['is_active' => !$course->is_active]);

        $statusStr = $course->is_active ? 'activated' : 'deactivated';

        if ($request->wantsJson()) {
            return response()->json([
                'success' => true,
                'is_active' => $course->is_active,
                'message' => "Program {$course->code} has been {$statusStr}.",
            ]);
        }

        return back()->with('success', "Program {$course->code} has been {$statusStr}.");
    }

    public function destroyCourse(Course $course)
    {
        return back()->with('error', 'Hard deletion is disabled to preserve historical records in Archives and Analytics. Please use the Active / Inactive toggle switch instead.');
    }

    public function user(Request $request, ?User $user = null)
    {
        if ($user) abort_unless(in_array($user->role, ['admin', 'staff'], true), 404);

        if (! $user) {
            return $this->createUser($request);
        }

        abort_if(! $user->is($request->user()) && $request->filled('password'), 403, 'You cannot reset another account\'s password.');

        $data = $request->validate([
            'name' => 'required|string|max:255',
            'email' => ['required', 'email', 'max:255', Rule::unique('users')->ignore($user?->id)],
            'is_active' => 'required|boolean',
            'password' => ['nullable', 'string', 'min:8'],
        ]);

        abort_if(! $user->is($request->user()) && $data['email'] !== $user->email, 403, 'You cannot change another account\'s email address.');

        if ($user->is($request->user()) && ! (bool) $data['is_active']) {
            return back()->with('error', 'You cannot disable the account you are currently using.');
        }

        if (empty($data['password'])) unset($data['password']);
        $user->update($data);

        return back()->with('success', ucfirst($user->role).' account updated.');
    }

    public function destroyUser(Request $request, User $user)
    {
        abort_unless(in_array($user->role, ['admin', 'staff'], true), 404);

        if ($user->is($request->user())) {
            return back()->with('error', 'You cannot delete the account you are currently using.');
        }

        if ($user->role === 'admin') {
            $adminCount = User::whereHas(
                'roleLookup',
                fn ($query) => $query->where('slug', 'admin')
            )->count();

            if ($adminCount <= 1) {
                return back()->with('error', 'The last administrator account cannot be deleted.');
            }
        }

        $name = $user->name;
        $role = $user->role;

        try {
            $user->delete();
        } catch (QueryException $exception) {
            report($exception);

            return back()->with('error', ucfirst($role).' account "'.$name.'" has protected historical activity and cannot be permanently deleted. Disable the account instead.');
        }

        return back()->with('success', ucfirst($role).' account "'.$name.'" was permanently deleted.');
    }

    private function createUser(Request $request)
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255', Rule::unique('users')],
            'role' => ['required', Rule::in(['admin', 'staff'])],
            'admin_password' => ['required', 'current_password'],
        ], [
            'admin_password.current_password' => 'The administrator password is incorrect. The account was not approved.',
        ]);

        // Email-safe while retaining strong entropy; avoids copy/paste issues caused by
        // HTML-sensitive symbols in temporary credentials.
        $temporaryPassword = Str::password(16, symbols: false);

        $account = User::create([
            'name' => trim($data['name']),
            'email' => strtolower(trim($data['email'])),
            'role' => $data['role'],
            'password' => $temporaryPassword,
            // The account cannot log in until Brevo accepts the credentials.
            'is_active' => false,
            'email_verified_at' => now(),
            'password_setup_required' => $data['role'] === 'staff',
        ]);

        try {
            Mail::to($account->email)->send(new AccountCreatedMail($account, $temporaryPassword));
            $account->update(['is_active' => true]);
        } catch (\Throwable $exception) {
            report($exception);

            // This is a brand-new, inactive account with no related activity.
            // Removing it lets the admin retry with the same email address.
            $account->delete();

            return back()->withInput($request->except('admin_password'))
                ->with('error', 'The email could not be sent to '.$account->email.'. The account was not created. Please try again.');
        }

        return redirect()->route('admin.settings.index', ['tab' => 'staff'])
            ->with('success', ucfirst($account->role).' account approved. Login credentials were sent to '.$account->email.'.');
    }
}
