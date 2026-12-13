@php
    $letterheadSrc = \App\Support\AssessmentReportTemplate::dataUri();
    $reportHeaderSrc = \App\Support\AssessmentReportTemplate::configuredPartDataUri('header');
    $reportFooterSrc = \App\Support\AssessmentReportTemplate::configuredPartDataUri('footer');
@endphp
@if($letterheadSrc)<img class="assessment-letterhead" src="{{ $letterheadSrc }}" alt="Shared assessment report letterhead">@endif
@if($reportHeaderSrc)<img class="assessment-letterhead-part assessment-letterhead-header" src="{{ $reportHeaderSrc }}" alt="Shared assessment report header">@endif
@if($reportFooterSrc)<img class="assessment-letterhead-part assessment-letterhead-footer" src="{{ $reportFooterSrc }}" alt="Shared assessment report footer">@endif
