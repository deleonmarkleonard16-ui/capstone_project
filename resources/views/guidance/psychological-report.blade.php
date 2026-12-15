@unless($embedded ?? false)
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $title }}</title>
    <style>@include('guidance.partials.psychological-report-css')
        @page { margin-bottom: 18mm; }
        .psychological-report .signatures { margin-top: 12mm; margin-bottom: 4mm; }
        .psychological-report footer { margin-top: -4mm; }
    </style>
</head>
<body>
    @include('guidance.partials.assessment-letterhead')
@endunless
    @if($format === 'html')
        <nav class="no-print" aria-label="Report actions">
            <a href="{{ route(auth()->user()->role.'.guidance.report.download', ['appointment' => $appointment->getKey(), 'format' => 'pdf']) }}" target="_blank" rel="noopener">View / Print PDF</a>
            @foreach(['pdf', 'docx'] as $exportFormat)
                <a href="{{ route(auth()->user()->role.'.guidance.report.download', ['appointment' => $appointment->getKey(), 'format' => $exportFormat]) }}">Download {{ strtoupper($exportFormat) }}</a>
            @endforeach
        </nav>
    @endif
    <article class="assessment-report psychological-report">
        <header class="letterhead">
            <div class="letterhead-copy">
                <span class="republic">Republic of the Philippines</span>
                @if($brand['universityTitle'])
                    <img class="university-title" src="{{ $brand['universityTitle'] }}" alt="Pangasinan State University">
                @else
                    <h1 class="university-name">Pangasinan State University</h1>
                @endif
                <strong>{{ $brand['campus'] }}</strong>
                <span>Website: {{ $brand['website'] }} &nbsp; Telephone: {{ $brand['telephone'] }} &nbsp; Telefax: {{ $brand['telefax'] }}</span>
            </div>
            @if($brand['seal'])<img class="university-seal" src="{{ $brand['seal'] }}" alt="Pangasinan State University seal">@endif
        </header>
        <div class="office-heading">
            <h2>OFFICE OF ADMISSION AND GUIDANCE SERVICES</h2>
            <h3>PSYCHOLOGICAL ASSESSMENT</h3>
        </div>
        <table class="profile" aria-label="Student profile">
            <tr><td><strong>Name:</strong> <span class="field">{{ $fields['Name'] }}</span></td><td><strong>Test Administered:</strong> <span class="field">{{ $fields['Test Administered'] }}</span></td></tr>
            <tr><td><strong>Sex:</strong> <span class="field">{{ $fields['Sex'] }}</span></td><td><strong>Date of Examination:</strong> <span class="field">{{ $fields['Date of Examination'] }}</span></td></tr>
            <tr><td><strong class="course-label">Course Yr. and Section:</strong><span class="course-value"><span class="field">{{ $fields['Course Yr. and Section'] }}</span></span></td><td><strong>Purpose:</strong> <span class="field">{{ $fields['Purpose'] }}</span></td></tr>
        </table>
        @foreach($matrices as $matrix)
            <section>
                <h3>{{ $matrix['title'] }}</h3>
                <table class="matrix">
                    <thead><tr><th scope="col" class="scale">SCALE</th>@foreach($matrix['columns'] as $column)<th scope="col">{{ $column }}</th>@endforeach</tr></thead>
                    <tbody>
                        @foreach($matrix['rows'] as $row)
                            <tr><th scope="row" class="scale">{{ $row['label'] }}@if($row['description'])<span class="description">({{ $row['description'] }})</span>@endif</th>
                                @foreach($matrix['columns'] as $column)<td class="mark" aria-label="{{ $row['label'].': '.$column.($row['selected'] === $column ? ' selected' : '') }}">{{ $row['selected'] === $column ? '[X]' : '' }}</td>@endforeach
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </section>
        @endforeach

        @php
            $hasInterpretation = filled($interpretation);
            $remarksSectionNumber = $hasInterpretation ? 'V' : 'IV';
            $recommendationSectionNumber = $hasInterpretation ? 'VI' : 'V';
        @endphp
        @if($interpretation)
        <section class="remarks">
            <h3>IV. Interpretation:</h3>
            <p>{{ $interpretation }}</p>
        </section>
        @endif

        {{-- Remarks follows the optional interpretation section. --}}
        <section class="remarks">
            <h3>{{ $remarksSectionNumber }}. Remarks:</h3>
            @if($remarks)
                <p>{{ $remarks }}</p>
            @else
                <p class="field-blank">____________________________________________________________________________________</p>
                <p class="field-blank">____________________________________________________________________________________</p>
            @endif
        </section>

        {{-- Recommendation follows the remarks section. --}}
        <section class="recommendations">
            <h3>{{ $recommendationSectionNumber }}. Recommendation:</h3>
            @foreach(\App\Services\PsychologicalReportService::RECOMMENDATIONS as $option)
                <p>{{ $recommendation === $option ? '[X]' : '[ ]' }} {{ $option }}</p>
            @endforeach
            @unless($complete)<p class="incomplete">Incomplete assessment: blank cells indicate unavailable results. Counselor review required.</p>@endunless
        </section>

        <p class="note">{{ \App\Services\PsychologicalReportService::NOTE }}</p>
        <table class="signatures"><tr>
            @if($administeredAndInterpretedBy ?? false)
                <td colspan="2"><strong>Administered and Interpreted By:</strong><div class="signature-details"><div class="signature-line">{{ mb_strtoupper($counselor, 'UTF-8') }}</div><div>Guidance Counselor</div></div></td>
            @else
                <td><strong>Administered by:</strong><div class="signature-details"><div class="signature-line">{{ mb_strtoupper($administeredBy, 'UTF-8') }}</div>@if($administeredPosition)<div>{{ $administeredPosition }}</div>@endif</div></td>
                <td><strong>Interpreted by:</strong><div class="signature-details"><div class="signature-line">{{ mb_strtoupper($counselor, 'UTF-8') }}</div><div>Guidance Counselor</div></div></td>
            @endif
        </tr></table>
        <p class="educational-disclaimer"><strong><em>This result is intended for educational purposes only and should not be understood to constitute any type of diagnosis or clinical recommendation.</em></strong></p>
        <footer><strong>*NOT VALID WITHOUT UNIVERSITY SEAL</strong><p>O.R. #: {{ $orNumber }}</p><p>Date: {{ $orDate }}</p><p>Doc. Stamp Tax Paid</p><div class="footer-accent">Pangasinan State University · San Carlos Campus</div></footer>
    </article>
    @if($autoPrint && $format === 'html')<script>window.onload = function() { window.print(); };</script>@endif
@unless($embedded ?? false)
</body>
</html>
@endunless
