@extends('layouts.app')

@section('content')
<div class="d-flex justify-content-between align-items-center flex-wrap gap-3 mb-4">
    <div>
        <h1 class="h3 mb-1">Guidance Print Formats</h1>
        <p class="text-muted mb-0 small">Upload a separate HTML print layout for each Guidance Testing assessment.</p>
    </div>
    <a class="btn btn-outline-secondary btn-sm" href="{{ route('admin.settings.index') }}">Back to System Settings</a>
</div>

<div class="alert alert-info">
    Add <code>&#123;&#123;report&#125;&#125;</code> to the HTML file where the assessment result should appear. The layout is used for PDF and browser print reports, including batch printing. HTML files must be under 512 KB and cannot contain scripts or external resources.
</div>

@foreach(\App\Services\GuidancePrintTemplateService::CATEGORIES as $category => $label)
    <div class="card page-card shadow-sm mb-3">
        <div class="card-body">
            <h2 class="h5">{{ $label }}</h2>
            <p class="small text-muted">Current format: {{ $printTemplates[$category] ? 'Custom HTML template uploaded' : 'System default' }}</p>
            <form method="post" enctype="multipart/form-data" action="{{ route('admin.settings.print-template', $category) }}">
                @csrf
                <label class="form-label" for="template-{{ $category }}">Upload HTML template (.html or .htm, max 512 KB)</label>
                <input class="form-control" id="template-{{ $category }}" name="template" type="file" accept=".html,.htm,text/html">
                @error('template')<div class="text-danger small mt-1">{{ $message }}</div>@enderror
                <div class="d-flex gap-2 mt-3">
                    <button class="btn btn-primary btn-sm" type="submit">Upload / Replace Format</button>
                    @if($printTemplates[$category])
                        <button class="btn btn-outline-secondary btn-sm" type="submit" name="remove_template" value="1" formnovalidate>Restore System Default</button>
                    @endif
                </div>
            </form>
        </div>
    </div>
@endforeach
@endsection
