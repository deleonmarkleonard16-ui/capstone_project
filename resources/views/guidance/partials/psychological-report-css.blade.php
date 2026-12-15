@page { size: A4 portrait; margin: 50mm 13mm 25mm; }
body { font-family: 'DejaVu Sans', Arial, sans-serif; color: #111; font-size: 10px; line-height: 1.25; margin: 0; }
.assessment-letterhead { position: fixed; top: -50mm; left: -13mm; width: 210mm; height: 297mm; z-index: -1000; }
.assessment-report { width: 100%; max-width: 184mm; margin: 0 auto; }
.letterhead { display: none; }
.letterhead-copy { display: table-cell; width: 86%; text-align: center; vertical-align: middle; }
.letterhead-copy span, .letterhead-copy strong { display: block; }
.letterhead-copy .republic { font-size: 8px; margin-bottom: 1mm; }
.university-title { display: block; width: 77mm; max-height: 9mm; height: auto; object-fit: contain; margin: 0 auto 1mm; }
.university-name { color: #17305f; font-family: Georgia, serif; font-size: 18px; margin: 0 0 1mm; }
.letterhead-copy strong { font-size: 9px; }
.letterhead-copy span:last-child { font-size: 7px; margin-top: 1mm; }
.university-seal { display: table-cell; width: 22mm; height: 22mm; object-fit: contain; vertical-align: middle; }
.office-heading { text-align: center; border-bottom: 1px solid #333; margin-bottom: 2mm; padding-bottom: 1mm; }
h1, h2 { font-size: 10px; margin: 1px 0; }
.office-heading h2 { font-size: 9px; text-decoration: underline; }
.office-heading h3 { font-size: 14px; margin: 2px 0 0; }
h3 { font-size: 8px; margin: 2mm 0 .5mm; }
table { width: 100%; border-collapse: collapse; table-layout: fixed; }
.profile td { width: 50%; padding: 2px 4px 2px 0; vertical-align: top; }
.personality-report .profile td:first-child, .career-report .profile td:first-child, .psychological-report .profile td:first-child { padding-right: 5mm; }
.personality-report .profile td:last-child, .career-report .profile td:last-child, .psychological-report .profile td:last-child { padding-right: 0; padding-left: 5mm; }
.profile .course-label { display: inline-block; width: 38mm; vertical-align: top; }
.profile .course-value { display: inline-block; width: calc(100% - 38mm); vertical-align: top; }
.field { border-bottom: 1px solid #555; overflow-wrap: break-word; }
.personality-title { text-align: center; font-size: 16px; margin: 0 0 5mm; }
.personality-summary { border-top: 3px double #222; }
.personality-summary h3 { font-size: 12px; margin: 2mm 0 1mm; border-bottom: 1px solid #222; padding-bottom: 1mm; }
.personality-matrix { width: 100%; border-collapse: collapse; table-layout: fixed; }
.personality-matrix th, .personality-matrix td { border: 1px solid #222; padding: 2mm 1.5mm; vertical-align: middle; }
.personality-matrix thead th { text-align: center; font-weight: normal; }
.personality-matrix thead th:first-child { width: 19%; text-align: left; }
.personality-matrix thead th:nth-child(2), .personality-matrix .personality-description { width: 25%; }
.personality-matrix thead th:nth-child(n+3):nth-child(-n+7) { width: 4.5%; }
.personality-matrix thead th:last-child { width: 33.5%; }
.personality-matrix tbody th { font-weight: normal; text-align: left; font-size: 9px; }
.personality-description { font-size: 8px; font-style: italic; }
.personality-rating { width: 4.5%; text-align: center; font-size: 15px; padding: 1mm !important; }
.personality-legend { font-size: 9px; margin: 3mm 0; white-space: nowrap; }
.personality-remarks p { font-size: 10px; }
.personality-note { font-size: 9px; margin-top: 5mm; }
.matrix th, .matrix td { border: 1px solid #222; padding: 2px 3px; vertical-align: middle; }
.matrix .scale { width: 43%; text-align: left; }
.career-matrix thead th:nth-child(1) { width: 24%; }
.career-matrix thead th:nth-child(2) { width: 33%; }
.career-matrix thead th:nth-child(n+3):nth-child(-n+7) { width: 5%; }
.career-matrix thead th:nth-child(8) { width: 18%; }
.career-matrix .scale { width: 24%; }
.matrix th, .matrix td { overflow-wrap: break-word; }
.career-matrix .career-description, .career-matrix .career-interpretation { font-size: 9px; }
.career-matrix .mark { font-size: 10px; padding: 2px 1px; }
.top-code { margin: 0 0 1mm; }
.legend { margin: 1mm 0 0; font-size: 7px; }
.matrix thead .scale { text-align: center; }
.matrix th { font-weight: bold; }
.description { display: block; font-weight: normal; font-size: 7px; }
.mark { text-align: center; font-weight: bold; font-size: 10px; }
tr, .recommendations, .signatures, footer { page-break-inside: avoid; }
thead { display: table-header-group; }
h3 { page-break-after: avoid; }
.recommendations p { margin: 2px 0; }
.remarks p { margin: 1px 0; font-size: 8px; line-height: 1.1; }
.note, .incomplete { font-size: 8px; }
.signatures { margin: 28mm 0 3px; }
.signatures td { width: 50%; padding-right: 24px; vertical-align: top; }
.career-report .signatures, .psychological-report .signatures { margin-top: 4mm; }
.career-report .signature-line, .psychological-report .signature-line { margin-top: 8mm; padding: 0; border-bottom: 0; font-weight: 700; }
.career-report .signature-line + div, .psychological-report .signature-line + div { margin-top: -2px; line-height: 1; }
.career-report footer, .psychological-report footer { position: static; transform: none; margin-top: 0; }
.signatures td > strong { display: block; }
.signatures td[colspan="2"] { text-align: left; }
.signature-details { display: inline-block; text-align: center; }
.signature-line { display: inline-block; width: auto; max-width: 100%; border-bottom: 1px solid #222; min-height: 13px; margin-top: 5mm; padding: 2px 0; }
.personality-report .signatures { margin-top: 4mm; }
.personality-report .signature-line { margin-top: 8mm; padding: 0; border-bottom: 0; font-weight: 700; }
.personality-report .signature-line + div { margin-top: -2px; line-height: 1; }
.personality-report footer { transform: translateY(12mm); }
footer { font-size: 8px; margin-top: 3px; }
footer p { margin: 2px 0 0; }
.footer-accent { display: none; }
.no-print { padding: 15px; text-align: center; }
.no-print a, .no-print button { margin: 0 6px; }
.assessment-result-details { page-break-before: auto; }
.assessment-result-details h2 { font-size: 14px; color: #17305f; margin: 5mm 0 3mm; page-break-after: avoid; }
.result-detail-table { margin-bottom: 4mm; }
.result-detail-table th, .result-detail-table td { border: 1px solid #999; padding: 4px; overflow-wrap: break-word; }
.result-detail-table th { background: #e8edf5; text-align: left; }
.raw-item-choices th:first-child { width: 18%; }
@media print {
    .no-print { display: none !important; }
    body { margin: 0; }
    .assessment-report { max-width: none; margin: 0; }
}
.psychological-report .signature-line + div { margin-top: 1mm; line-height: 1.2; }
.psychological-report .signature-line { position: relative; top: -2mm; }
.psychological-report footer { margin-top: 5mm; }
.psychological-report footer p { margin-top: 1.5mm; }

.psychological-report .note { font-style: italic; }
.psychological-report .educational-disclaimer { border: 1px solid #222; font-size: 8px; font-style: italic; margin: 3mm 0 2mm; padding: 2mm; }
.psychological-report footer .educational-disclaimer strong { display: inline; margin-bottom: 0; }
.psychological-report footer > strong { margin-bottom: 1mm; }
.psychological-report footer p { margin: 0.5mm 0 0; line-height: 1.1; }
.psychological-report footer p.educational-disclaimer { margin: 1mm 0; padding: 1mm 2mm; }
