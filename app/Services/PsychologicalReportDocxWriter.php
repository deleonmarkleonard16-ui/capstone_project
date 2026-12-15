<?php

namespace App\Services;

use PhpOffice\PhpWord\PhpWord;

class PsychologicalReportDocxWriter
{
    public function write(PhpWord $word, array $document): void
    {
        $word->setDefaultFontName('Arial');
        $word->setDefaultFontSize(9);
        $word->setDefaultParagraphStyle(['spaceAfter' => 60]);
        $section = $word->addSection(['paperSize' => 'A4', 'marginTop' => 480, 'marginBottom' => 480, 'marginLeft' => 737, 'marginRight' => 737]);
        $brand = $document['brand'] ?? [];
        $letterhead = $section->addTable(['layout' => 'fixed', 'width' => 5000, 'unit' => 'pct', 'borderSize' => 0, 'borderBottomSize' => 14, 'borderBottomColor' => '17305F']);
        $letterhead->addRow(null, ['cantSplit' => true]);
        $brandCell = $letterhead->addCell(12000, ['bgColor' => 'F6DC4B', 'valign' => 'center']);
        $brandCell->addText('Republic of the Philippines', ['size' => 8], ['alignment' => 'center', 'spaceAfter' => 0]);
        if (! empty($brand['universityTitlePath'])) {
            $brandCell->addImage($brand['universityTitlePath'], ['width' => 330, 'height' => 33.3, 'alignment' => 'center']);
        } else {
            $brandCell->addText('Pangasinan State University', ['bold' => true, 'size' => 18, 'color' => '17305F'], ['alignment' => 'center']);
        }
        $brandCell->addText($brand['campus'] ?? 'San Carlos City, Pangasinan', ['bold' => true, 'size' => 9], ['alignment' => 'center', 'spaceAfter' => 0]);
        $brandCell->addText('Website: '.($brand['website'] ?? 'www.psu.edu.ph').'    Telephone: '.($brand['telephone'] ?? '(075) 206 0802').'    Telefax: '.($brand['telefax'] ?? '(075) 522 4201 / 4057'), ['size' => 7], ['alignment' => 'center', 'spaceAfter' => 0]);
        $sealCell = $letterhead->addCell(1800, ['bgColor' => 'F6DC4B', 'valign' => 'center']);
        if (! empty($brand['sealPath'])) {
            $sealCell->addImage($brand['sealPath'], ['width' => 55, 'height' => 55, 'alignment' => 'center']);
        }
        $section->addText('OFFICE OF ADMISSION AND GUIDANCE SERVICES', ['bold' => true, 'size' => 10, 'underline' => 'single'], ['alignment' => 'center', 'spaceBefore' => 90, 'spaceAfter' => 40]);
        $section->addText('PSYCHOLOGICAL ASSESSMENT', ['bold' => true, 'size' => 11], ['alignment' => 'center', 'spaceAfter' => 120]);
        $profile = $section->addTable(['layout' => 'fixed', 'width' => 5000, 'unit' => 'pct']);
        foreach (array_chunk($document['fields'], 2, true) as $pair) {
            $profile->addRow(null, ['cantSplit' => true]);
            foreach ($pair as $label => $value) {
                $profile->addCell(5000)->addText($label.': '.$value);
            }
        }
        foreach ($document['matrices'] as $matrix) {
            $section->addText($matrix['title'], ['bold' => true], ['spaceBefore' => 120, 'keepNext' => true]);
            $table = $section->addTable(['borderSize' => 6, 'borderColor' => '222222', 'cellMargin' => 60, 'layout' => 'fixed', 'width' => 5000, 'unit' => 'pct']);
            $table->addRow(null, ['tblHeader' => true, 'cantSplit' => true]);
            $table->addCell(4200)->addText('SCALE', ['bold' => true], ['alignment' => 'center']);
            $width = (int) (5600 / count($matrix['columns']));
            foreach ($matrix['columns'] as $column) {
                $table->addCell($width)->addText($column, ['bold' => true, 'size' => 8], ['alignment' => 'center']);
            }
            foreach ($matrix['rows'] as $row) {
                $table->addRow(null, ['cantSplit' => true]);
                $cell = $table->addCell(4200);
                $cell->addText($row['label'], ['bold' => true]);
                if ($row['description']) {
                    $cell->addText('('.$row['description'].')', ['size' => 8]);
                }
                foreach ($matrix['columns'] as $column) {
                    $table->addCell($width, ['vAlign' => 'center'])->addText($row['selected'] === $column ? '[X]' : '', ['bold' => true], ['alignment' => 'center']);
                }
            }
        }
        $hasInterpretation = filled($document['interpretation'] ?? null);
        if ($hasInterpretation) {
            $section->addText('IV. Interpretation:', ['bold' => true], ['spaceBefore' => 120, 'keepNext' => true]);
            $section->addText($document['interpretation'], [], ['spaceAfter' => 60]);
        }
        $remarksNumber = $hasInterpretation ? 'V' : 'IV';
        $recommendationNumber = $hasInterpretation ? 'VI' : 'V';
        $section->addText($remarksNumber.'. Remarks:', ['bold' => true], ['spaceBefore' => 120, 'keepNext' => true]);
        if (! empty($document['remarks'])) {
            $section->addText($document['remarks'], [], ['spaceAfter' => 60]);
        } else {
            $section->addText('________________________________________________________________________', ['size' => 9], ['spaceAfter' => 40]);
            $section->addText('________________________________________________________________________', ['size' => 9], ['spaceAfter' => 60]);
        }
        $section->addText($recommendationNumber.'. Recommendation:', ['bold' => true], ['spaceBefore' => 120, 'keepNext' => true]);
        foreach (PsychologicalReportService::RECOMMENDATIONS as $option) {
            $section->addText(($document['recommendation'] === $option ? '[X]' : '[ ]').' '.$option);
        }
        if (! $document['complete']) {
            $section->addText('Incomplete assessment: blank cells indicate unavailable results. Counselor review required.', ['size' => 8]);
        }
        $section->addText(PsychologicalReportService::NOTE, ['size' => 8], ['spaceBefore' => 100, 'spaceAfter' => 180]);
        $section->addTextBreak(5);
        $signatures = $section->addTable(['layout' => 'fixed', 'width' => 5000, 'unit' => 'pct']);
        $signatures->addRow(null, ['cantSplit' => true]);
        if ($document['administeredAndInterpretedBy'] ?? false) {
            $combined = $signatures->addCell(10000, ['valign' => 'center']);
            $combined->addText('Administered and Interpreted By:', ['bold' => true]);
            $combined->addText(mb_strtoupper($document['counselor'] ?: '____________________________', 'UTF-8'), ['underline' => 'single'], ['spaceBefore' => 360]);
            $combined->addText('Guidance Counselor');
        } else {
            $administered = $signatures->addCell(5000);
            $administered->addText('Administered by:');
            $administered->addText(mb_strtoupper($document['administeredBy'], 'UTF-8'), ['underline' => 'single'], ['alignment' => 'center', 'spaceBefore' => 360]);
            $administered->addText($document['administeredPosition'], [], ['alignment' => 'center']);
            $reviewed = $signatures->addCell(5000);
            $reviewed->addText('Interpreted by:');
            $reviewed->addText(mb_strtoupper($document['counselor'] ?: '____________________________', 'UTF-8'), ['underline' => 'single'], ['alignment' => 'center', 'spaceBefore' => 360]);
            $reviewed->addText('Guidance Counselor', [], ['alignment' => 'center']);
        }
        $section->addText('*NOT VALID WITHOUT UNIVERSITY SEAL', ['bold' => true, 'size' => 8], ['spaceBefore' => 100]);
        $section->addText('O.R. #: '.$document['orNumber'], ['size' => 8], ['spaceAfter' => 0]);
        $section->addText('Date: '.$document['orDate'], ['size' => 8], ['spaceAfter' => 0]);
        $section->addText('Doc. Stamp Tax Paid', ['size' => 8], ['spaceAfter' => 0]);
        $footer = $section->addTable(['layout' => 'fixed', 'width' => 5000, 'unit' => 'pct', 'borderSize' => 0]);
        $footer->addRow();
        $footer->addCell(13800, ['bgColor' => 'F6DC4B'])->addText('Pangasinan State University · San Carlos Campus', ['bold' => true, 'size' => 8, 'color' => '17305F'], ['alignment' => 'center']);
    }
}
