<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>PSU-CAT Masterlist — {{ $batch->batch_name }}</title>
    <style>
        @page { size: A4 portrait; margin: 0; }
        * { box-sizing: border-box; }
        body { margin: 0; background: #e9edf3; font-family: Arial, Helvetica, sans-serif; color: #111; }
        .toolbar { width: 210mm; margin: 10px auto; text-align: right; }
        .toolbar button { padding: 9px 15px; color: #fff; background: #123c85; border: 0; border-radius: 4px; font-weight: 700; cursor: pointer; }
        .paper { position: relative; width: 210mm; min-height: 297mm; margin: 0 auto; padding: 0 13mm 24mm; background: #fff; overflow: hidden; }
        .session-page { break-after: page; page-break-after: always; }
        .session-page:last-of-type { break-after: auto; page-break-after: auto; }
        .header-band { margin: 0 -13mm; padding: 0; background: #fff; }
        .title { margin: 6mm 0 4mm; text-align: center; font-size: 10.5pt; font-weight: 700; text-transform: uppercase; }
        .schedule { display: grid; grid-template-columns: 1.3fr 1.3fr .8fr; gap: 4mm; margin: 0 8mm 4mm; font-size: 8.5pt; font-weight: 700; text-transform: uppercase; }
        .schedule .value { color: #1174ba; text-decoration: underline; }
        .content { width: 100%; }
        table.masterlist { width: 100%; margin: 0 auto; border-collapse: collapse; table-layout: fixed; font-size: 7pt; }
        .masterlist th, .masterlist td { border: .25mm solid #575757; padding: 1px 2px; height: 4.1mm; vertical-align: middle; }
        .masterlist th { text-align: center; font-size: 6.7pt; font-weight: 700; text-transform: uppercase; }
        .masterlist td:first-child { text-align: center; }
        .name { text-transform: uppercase; }
        .note { position: absolute; right: 20mm; bottom: 25mm; left: 20mm; border: .35mm solid #666; padding: 3mm 5mm; text-align: center; font-size: 8.4pt; line-height: 1.25; text-transform: uppercase; }
        .note strong { display: inline; margin-right: 1.5mm; }
        .footer-band { position: absolute; right: 0; bottom: 2mm; left: 0; padding: 0; background: #fff; }
        .footer-band img { display: block; width: 100%; height: auto; }
        .letterhead-header { display: block; width: 100%; height: auto; }
        .empty { padding: 8mm; text-align: center; }
        @media print { body { background: #fff; } .toolbar { display: none; } .paper { width: 210mm; min-height: 297mm; margin: 0; } .header-band, .yellow-rule, .footer-band { -webkit-print-color-adjust: exact; print-color-adjust: exact; } }
    </style>
</head>
<body>
@php
    $headerPath = public_path('images/admission/download-letterhead-header.png');
    $headerImage = is_file($headerPath) ? 'data:image/png;base64,'.base64_encode(file_get_contents($headerPath)) : '';
    $footerPath = public_path('images/psu-template/image8.png');
    if (!is_file($footerPath)) $footerPath = public_path('images/psu-template/image8.jpg');
    $footer = is_file($footerPath) ? 'data:image/'.(str_ends_with($footerPath, '.png') ? 'png' : 'jpeg').';base64,'.base64_encode(file_get_contents($footerPath)) : '';
@endphp
<div class="toolbar"><button type="button" onclick="window.print()">Print Masterlist</button></div>
@forelse($sessions as $session)
<main class="paper session-page">
    <header class="header-band"><img class="letterhead-header" src="{{ $headerImage }}" alt="Pangasinan State University letterhead"></header>
    <h1 class="title">List of Examinees for PSU-SC CAT ({{ $batch->batch_name }})</h1>
    <div class="schedule">
        <div>Date of Test: <span class="value">{{ optional($batch->batch_date)->format('F d, Y') ?: 'Not set' }}</span></div>
        <div>Venue: <span class="value">{{ $batch->room ?: 'Not set' }}</span></div>
        <div>Time: <span class="value">{{ optional($session->start_time)->format('h:i A') ?: 'Not set' }}</span></div>
    </div>
    <section class="content">
        <table class="masterlist">
            <colgroup><col style="width:7%"><col style="width:23%"><col style="width:33%"><col style="width:24%"><col style="width:13%"></colgroup>
            <thead><tr><th>No.</th><th>Last Name</th><th>Given Name</th><th>Middle Name</th><th>Course</th></tr></thead>
            <tbody>
                @forelse($session->applicants as $applicant)
                    <tr><td>{{ $loop->iteration }}</td><td class="name">{{ $applicant->last_name }}</td><td class="name">{{ $applicant->first_name }}</td><td class="name">{{ $applicant->middle_name }}</td><td class="name">{{ $applicant->course_choice }}</td></tr>
                @empty
                    <tr><td colspan="5" class="empty">No examinees are assigned to {{ $session->session_name }}.</td></tr>
                @endforelse
            </tbody>
        </table>
        <aside class="note"><strong>Note:</strong>Those applicants whose names are not included in the list must check their application status and follow the given instruction to qualify for the last batch of examination.</aside>
    </section>
    <footer class="footer-band">
        @if($footer)<img src="{{ $footer }}" alt="Pangasinan State University footer">@endif
</footer>
</main>
@empty
<main class="paper"><div class="empty">No sessions are assigned to this batch.</div></main>
@endforelse
</body>
</html>
