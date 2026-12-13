@php
    $letterheadSrc = \App\Support\AssessmentReportTemplate::dataUri();
@endphp
@if($letterheadSrc)<img class="assessment-letterhead" src="{{ $letterheadSrc }}" alt="Shared assessment report letterhead">@endif
