@unless($embedded ?? false)
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $title }}</title>
    <style>@include('guidance.partials.psychological-report-css')</style>
</head>
<body>
    @include('guidance.partials.assessment-letterhead')
@endunless
    @if($format === 'html')
        <nav class="no-print" aria-label="Report actions">
            <a href="{{ route(auth()->user()->role.'.guidance-appointments.career-report', ['appointment' => $appointment->getKey(), 'format' => 'pdf']) }}" target="_blank" rel="noopener">View / Print PDF</a>
            @foreach(['pdf', 'docx'] as $exportFormat)
                <a href="{{ route(auth()->user()->role.'.guidance-appointments.career-report', ['appointment' => $appointment->getKey(), 'format' => $exportFormat]) }}">Download {{ strtoupper($exportFormat) }}</a>
            @endforeach
        </nav>
    @endif
    <article class="assessment-report career-report">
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
            <h3>CAREER ASSESSMENT</h3>
        </div>
        <table class="profile" aria-label="Student profile">
            <tr><td><strong>Name:</strong> <span class="field">{{ $fields['Name'] }}</span></td><td><strong>Test Administered:</strong> <span class="field">{{ $fields['Test Administered'] }}</span></td></tr>
            <tr><td><strong>Sex:</strong> <span class="field">{{ $fields['Sex'] }}</span></td><td><strong>Date of Examination:</strong> <span class="field">{{ $fields['Date of Examination'] }}</span></td></tr>
            <tr><td><strong class="course-label">Course Yr. and Section:</strong><span class="course-value"><span class="field">{{ $fields['Course Yr. and Section'] }}</span></span></td><td><strong>Purpose:</strong> <span class="field">{{ $fields['Purpose'] }}</span></td></tr>
        </table>

        <section>
            <h3>I. Summary of Career Interest Profile</h3>
            <p class="top-code"><strong>RIASEC Interest Code:</strong> {{ $topCode ?: 'Pending counselor review' }}</p>
            <table class="matrix career-matrix" aria-label="RIASEC scores">
                <thead><tr><th class="scale">Interest Area</th><th>Description</th>@foreach([1, 2, 3, 4, 5] as $rating)<th>{{ $rating }}</th>@endforeach<th>Interpretation</th></tr></thead>
                <tbody>
                    @foreach($rows as $row)
                        <tr>
                            <th scope="row" class="scale">{{ strtoupper($row['label']) }}</th>
                            <td class="career-description">{{ $row['description'] }}</td>
                            @foreach([1, 2, 3, 4, 5] as $rating)<td class="mark">{{ $row['selected'] === $rating ? '☒' : '□' }}</td>@endforeach
                            <td class="career-interpretation">{{ $row['interpretation'] }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
            <p class="legend"><strong>Legend:</strong> @foreach($legend as $rating => $label){{ $rating }} – {{ $label }}@if(!$loop->last) &nbsp; · &nbsp; @endif @endforeach</p>
        </section>

        <section class="remarks">
            <h3>II. Remarks:</h3>
            <p>{{ $remarks }}</p>
            @unless($complete)<p class="incomplete">Some ratings are unavailable; counselor review is required.</p>@endunless
        </section>
        <section class="recommendations"><h3>III. Recommendation:</h3><p>{{ $recommendation }}</p></section>
        <p class="note">Career interest results support educational and career exploration. Discuss the profile with the Guidance Counselor for further interpretation.</p>
        <table class="signatures"><tr>
            @if($administeredAndInterpretedBy ?? false)
                <td colspan="2"><strong>Administered and Interpreted By:</strong><div class="signature-details"><div class="signature-line">{{ mb_strtoupper($counselor, 'UTF-8') }}</div><div>Guidance Counselor</div></div></td>
            @else
                <td><strong>Administered by:</strong><div class="signature-details"><div class="signature-line">{{ mb_strtoupper($administeredBy, 'UTF-8') }}</div>@if($administeredPosition)<div>{{ $administeredPosition }}</div>@endif</div></td>
                <td><strong>Interpreted by:</strong><div class="signature-details"><div class="signature-line">{{ mb_strtoupper($counselor, 'UTF-8') }}</div><div>Guidance Counselor</div></div></td>
            @endif
        </tr></table>
        <footer><strong>*NOT VALID WITHOUT UNIVERSITY SEAL</strong><p>O.R. #: {{ $orNumber }} &nbsp; Date: {{ $orDate }} &nbsp; Doc. Stamp Tax Paid</p><div class="footer-accent">Pangasinan State University · San Carlos Campus</div></footer>
    </article>
    @if($autoPrint && $format === 'html')<script>window.onload = function() { window.print(); };</script>@endif
@unless($embedded ?? false)
</body>
</html>
@endunless
