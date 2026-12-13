<?php

namespace App\Support;

use App\Models\GuidanceSetting;
use Illuminate\Support\Facades\Storage;

class AssessmentReportTemplate
{
    public static function partDataUri(string $part): string
    {
        abort_unless(in_array($part, ['header', 'footer'], true), 404);
        $path = GuidanceSetting::valueOf('assessment_report.'.$part.'_path');
        $disk = Storage::disk('public');
        if ($path && $disk->exists($path) && in_array($disk->mimeType($path), ['image/png', 'image/jpeg'], true)) {
            return 'data:'.$disk->mimeType($path).';base64,'.base64_encode($disk->get($path));
        }
        $default = public_path('images/admission/download-letterhead-'.$part.'.png');

        return is_file($default) ? 'data:image/png;base64,'.base64_encode((string) file_get_contents($default)) : '';
    }

    public static function configuredPartDataUri(string $part): string
    {
        abort_unless(in_array($part, ['header', 'footer'], true), 404);
        $path = GuidanceSetting::valueOf('assessment_report.'.$part.'_path');
        $disk = Storage::disk('public');
        if (! $path || ! $disk->exists($path) || ! in_array($disk->mimeType($path), ['image/png', 'image/jpeg'], true)) return '';

        return 'data:'.$disk->mimeType($path).';base64,'.base64_encode($disk->get($path));
    }

    public static function partPath(string $part): ?string
    {
        abort_unless(in_array($part, ['header', 'footer'], true), 404);
        $path = GuidanceSetting::valueOf('assessment_report.'.$part.'_path');

        if ($path && Storage::disk('public')->exists($path)) {
            return Storage::disk('public')->path($path);
        }
        $default = public_path('images/admission/download-letterhead-'.$part.'.png');

        return is_file($default) ? $default : null;
    }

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
