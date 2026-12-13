<?php

namespace App\Support;

use App\Models\GuidanceSetting;
use Illuminate\Support\Facades\Storage;

class AssessmentReportTemplate
{
    public static function dataUri(): string
    {
        if (self::pdfPath()) {
            return '';
        }

        $path = GuidanceSetting::valueOf('assessment_report.template_path');
        $disk = Storage::disk('public');
        if ($path && $disk->exists($path) && in_array($disk->mimeType($path), ['image/png', 'image/jpeg'], true)) {
            $mime = $disk->mimeType($path) ?: 'image/png';

            return 'data:'.$mime.';base64,'.base64_encode($disk->get($path));
        }

        $default = public_path('images/admission/download-letterhead.png');

        return is_file($default) ? 'data:image/png;base64,'.base64_encode((string) file_get_contents($default)) : '';
    }

    public static function pdfPath(): ?string
    {
        $path = GuidanceSetting::valueOf('assessment_report.template_pdf_path');

        return $path && Storage::disk('public')->exists($path)
            ? Storage::disk('public')->path($path)
            : null;
    }

    public static function sourcePath(): ?string
    {
        $path = GuidanceSetting::valueOf('assessment_report.template_path');

        return $path && Storage::disk('public')->exists($path) ? $path : null;
    }

    public static function sourceUrl(): ?string
    {
        $path = self::sourcePath();

        return $path ? Storage::disk('public')->url($path) : null;
    }
}
