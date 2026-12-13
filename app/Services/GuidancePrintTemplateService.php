<?php

namespace App\Services;

use App\Models\GuidanceSetting;
use Illuminate\Support\Facades\Storage;

class GuidancePrintTemplateService
{
    public const CATEGORIES = [
        'psychological' => 'Psychological Assessment',
        'career' => 'Career Assessment',
        'personality' => 'Personality Assessment',
    ];

    /** Wrap a standard report fragment in the admin supplied HTML print layout. */
    public function apply(array $document, string $category): array
    {
        $path = GuidanceSetting::valueOf('guidance_print_template_'.$category);
        if (! $path || ! Storage::disk('local')->exists($path)) return $document;

        $template = Storage::disk('local')->get($path);
        $fragmentDocument = $document;
        $fragmentDocument['format'] = 'pdf';
        $fragmentDocument['embedded'] = true;
        $fragmentDocument['autoPrint'] = false;
        $fragment = view($document['view'], $fragmentDocument)->render();
        $style = view('guidance.partials.psychological-report-css')->render();
        $actions = ($document['format'] ?? 'pdf') === 'html'
            ? '<nav class="no-print"><button type="button" onclick="window.print()">Print Report</button></nav>'
            : '';
        $autoPrint = ! empty($document['autoPrint']) ? '<script>window.onload=function(){window.print();};</script>' : '';
        $document['customHtml'] = '<!doctype html><html lang="en"><head><meta charset="utf-8"><title>'.e($document['title'] ?? 'Guidance Assessment Report').'</title><style>'.$style.'</style></head><body>'.$actions.str_replace('{{report}}', $fragment, $template).$autoPrint.'</body></html>';

        return $document;
    }
}
