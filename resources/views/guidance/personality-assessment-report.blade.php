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
        <nav class="no-print" aria-label="Assessment actions">
            <a href="{{ route(auth()->user()->role.'.guidance.report.download', ['appointment' => $appointment->getKey(), 'format' => 'pdf']) }}" target="_blank" rel="noopener">View / Print PDF</a>
            @foreach(['pdf'] as $exportFormat)
                <a href="{{ route(auth()->user()->role.'.guidance.report.download', ['appointment' => $appointment->getKey(), 'format' => $exportFormat]) }}">Download {{ strtoupper($exportFormat) }}</a>
            @endforeach
        </nav>
    @endif
    <article class="assessment-report personality-report">
        <h1 class="personality-title">PERSONALITY ASSESSMENT</h1>
        <table class="profile" aria-label="Student profile">
            <tr><td><strong>Name:</strong> <span class="field">{{ $fields['Name'] }}</span></td><td><strong>Test Administered:</strong> <span class="field">{{ $fields['Test Administered'] }}</span></td></tr>
            <tr><td><strong>Sex:</strong> <span class="field">{{ $fields['Sex'] }}</span></td><td><strong>Date of Examination:</strong> <span class="field">{{ $fields['Date of Examination'] }}</span></td></tr>
            <tr><td><strong class="course-label">Course Yr. and Section:</strong><span class="course-value"><span class="field">{{ $fields['Course Yr. and Section'] }}</span></span></td><td><strong>Purpose:</strong> <span class="field">{{ $fields['Purpose'] }}</span></td></tr>
        </table>
        <section class="personality-summary">
            <h3>I. Summary of Personality Profile</h3>
            <table class="personality-matrix" aria-label="Big Five personality profile">
                <thead><tr><th>Big Five Dimension</th><th></th>@foreach([1, 2, 3, 4, 5] as $rating)<th>{{ $rating }}</th>@endforeach<th></th></tr></thead>
                <tbody>@foreach($rows as $row)<tr>
                    <th scope="row">{{ strtoupper($row['label']) }}</th><td class="personality-description">{{ $row['leftDescription'] }}</td>
                    @foreach([1, 2, 3, 4, 5] as $rating)<td class="personality-rating">{!! $row['selected'] === $rating ? '&#9745;' : '&#9744;' !!}</td>@endforeach
                    <td class="personality-description">{{ $row['rightDescription'] }}</td>
                </tr>@endforeach</tbody>
            </table>
            <p class="personality-legend">Legend: 1 &#8211; Very low &nbsp;&nbsp;&nbsp; 2- Low &nbsp;&nbsp;&nbsp; 3- Average &nbsp;&nbsp;&nbsp; 4. High &nbsp;&nbsp;&nbsp; 5. Very High</p>
        </section>
        <section class="remarks personality-remarks"><h3>II. Remarks:</h3><p>{{ $remarks }}</p></section>
        <p class="note personality-note"><strong>NOTE:</strong> Should you wish to further understand the descriptions of the above remarks, you are advised to see the Psychometrician/Guidance Director/Psychologist</p>
        <table class="signatures"><tr>
            @if($administeredAndInterpretedBy ?? false)
                <td colspan="2"><strong>Administered and Interpreted By:</strong><div class="signature-details"><div class="signature-line">{{ mb_strtoupper($counselor, 'UTF-8') }}</div><div>Guidance Counselor</div></div></td>
            @else
                <td><strong>Administered by:</strong><div class="signature-details"><div class="signature-line">{{ mb_strtoupper($administeredBy, 'UTF-8') }}</div>@if($administeredPosition)<div>{{ $administeredPosition }}</div>@endif</div></td><td><strong>Interpreted by:</strong><div class="signature-details"><div class="signature-line">{{ mb_strtoupper($counselor, 'UTF-8') }}</div><div>Guidance Counselor</div></div></td>
            @endif
        </tr></table>
        <footer><strong>*NOT VALID WITHOUT UNIVERSITY SEAL</strong><p>O.R. #: {{ $orNumber }}</p><p>Date: {{ $orDate }}</p><p>Doc. Stamp Tax Paid</p></footer>
    </article>
    @if($autoPrint && $format === 'html')<script>window.onload = function () { window.print(); };</script>@endif
@unless($embedded ?? false)
</body>
</html>
@endunless
