<?php

namespace App\Services;

use PhpOffice\PhpWord\PhpWord;
use PhpOffice\PhpWord\IOFactory;
use PhpOffice\PhpWord\SimpleType\JcTable;

class AssessmentSummaryExportService
{
    private const HEADERS = ['No.', 'NAME OF STUDENT', 'O', 'C', 'E', 'A', 'N', 'INTERPRETATION', 'REMARKS'];

    public function render(string $generatedAt, array $rows, string $format): string
    {
        return $format === 'xlsx' ? $this->xlsx($generatedAt, $rows) : $this->docx($generatedAt, $rows);
    }

    public function renderGeneral(string $generatedAt, string $title, array $rows, string $format): string
    {
        return $format === 'xlsx'
            ? $this->generalXlsx($generatedAt, $title, $rows)
            : $this->generalDocx($generatedAt, $title, $rows);
    }

    private function generalDocx(string $generatedAt, string $title, array $rows): string
    {
        if (!class_exists(PhpWord::class) || !class_exists(\ZipArchive::class) || !class_exists(\XMLWriter::class)) {
            throw new \RuntimeException('Word export dependencies are unavailable.');
        }
        $headers = ['No.', 'NAME OF STUDENT', 'SCORES', 'INTERPRETATION', 'DATE'];
        $widths = [650, 3000, 4400, 5000, 1500];
        $word = new PhpWord();
        $word->setDefaultFontName('Arial Narrow');
        $word->setDefaultFontSize(10);
        $section = $word->addSection([
            'paperSize' => 'A4', 'orientation' => 'landscape',
            'marginTop' => 850, 'marginBottom' => 850, 'marginLeft' => 700, 'marginRight' => 700,
        ]);
        $section->addText($title, ['bold' => true, 'size' => 14], ['alignment' => 'center', 'spaceAfter' => 0]);
        $section->addText($generatedAt, ['bold' => true, 'size' => 12], ['alignment' => 'center', 'spaceAfter' => 220]);
        $table = $section->addTable(['layout' => 'fixed', 'alignment' => JcTable::CENTER, 'width' => array_sum($widths), 'unit' => 'dxa', 'borderSize' => 8, 'borderColor' => '404040', 'cellMargin' => 60]);
        $table->addRow(420, ['tblHeader' => true]);
        foreach ($headers as $i => $header) {
            $table->addCell($widths[$i], ['bgColor' => 'D9E1F2', 'valign' => 'center'])->addText($header, ['bold' => true, 'size' => 9], ['alignment' => 'center']);
        }
        foreach ($rows as $row) {
            $table->addRow(null, ['cantSplit' => true]);
            foreach ($row as $i => $value) {
                $table->addCell($widths[$i], ['valign' => 'center'])->addText((string) ($value ?? ''), ['size' => 9], ['alignment' => $i === 0 || $i === 4 ? 'center' : 'left']);
            }
        }
        if ($rows === []) {
            $table->addRow(360);
            $table->addCell(array_sum($widths), ['gridSpan' => count($headers)])->addText('No completed assessment results found.', ['italic' => true, 'color' => '666666']);
        }

        return $this->wordBytes($word);
    }

    private function generalXlsx(string $generatedAt, string $title, array $rows): string
    {
        if (!class_exists(\ZipArchive::class)) throw new \RuntimeException('Excel export requires ZipArchive.');
        $headers = ['No.', 'NAME OF STUDENT', 'SCORES', 'INTERPRETATION', 'DATE'];
        $zip = new \ZipArchive();
        $path = tempnam(sys_get_temp_dir(), 'assessment-excel-');
        if ($path === false || $zip->open($path, \ZipArchive::CREATE | \ZipArchive::OVERWRITE) !== true) throw new \RuntimeException('Unable to create the Excel workbook.');
        $escape = static fn ($value): string => htmlspecialchars((string) ($value ?? ''), ENT_XML1 | ENT_COMPAT, 'UTF-8');
        $cell = static function (string $ref, $value, int $style = 0) use ($escape): string {
            return '<c r="'.$ref.'" s="'.$style.'" t="inlineStr"><is><t xml:space="preserve">'.$escape($value).'</t></is></c>';
        };
        $xmlRows = [
            '<row r="1">'.$cell('A1', $title, 1).'</row>',
            '<row r="2">'.$cell('A2', $generatedAt, 2).'</row>',
        ];
        $headerCells = [];
        foreach ($headers as $index => $header) $headerCells[] = $cell(chr(65 + $index).'4', $header, 3);
        $xmlRows[] = '<row r="4">'.implode('', $headerCells).'</row>';
        foreach ($rows as $index => $row) {
            $number = $index + 5;
            $cells = [];
            foreach ($row as $column => $value) $cells[] = $cell(chr(65 + $column).$number, $value, 9);
            $xmlRows[] = '<row r="'.$number.'">'.implode('', $cells).'</row>';
        }
        $lastRow = max(4, count($rows) + 4);
        $sheet = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
            .'<sheetPr><pageSetUpPr fitToPage="1"/></sheetPr><dimension ref="A1:E'.$lastRow.'"/>'
            .'<sheetViews><sheetView workbookViewId="0" showGridLines="0"><pageLayoutView/></sheetView></sheetViews>'
            .'<cols><col min="1" max="1" width="7" customWidth="1"/><col min="2" max="2" width="30" customWidth="1"/><col min="3" max="4" width="52" customWidth="1"/><col min="5" max="5" width="16" customWidth="1"/></cols>'
            .'<sheetData>'.implode('', $xmlRows).'</sheetData><mergeCells count="2"><mergeCell ref="A1:E1"/><mergeCell ref="A2:E2"/></mergeCells><printOptions horizontalCentered="1" verticalCentered="0"/>'
            .'<pageMargins left="0.25" right="0.25" top="0.5" bottom="0.5" header="0.2" footer="0.2"/><pageSetup orientation="landscape" paperSize="9" fitToWidth="1" fitToHeight="0"/></worksheet>';
        $zip->addFromString('[Content_Types].xml', '<?xml version="1.0" encoding="UTF-8"?><Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"><Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/><Default Extension="xml" ContentType="application/xml"/><Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/><Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/><Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/></Types>');
        $zip->addFromString('_rels/.rels', '<?xml version="1.0" encoding="UTF-8"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/></Relationships>');
        $zip->addFromString('xl/workbook.xml', '<?xml version="1.0" encoding="UTF-8"?><workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships"><sheets><sheet name="Assessment Summary" sheetId="1" r:id="rId1"/></sheets></workbook>');
        $zip->addFromString('xl/_rels/workbook.xml.rels', '<?xml version="1.0" encoding="UTF-8"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/><Relationship Id="rId2" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/></Relationships>');
        $zip->addFromString('xl/styles.xml', $this->stylesXml());
        $zip->addFromString('xl/worksheets/sheet1.xml', $sheet);
        if (!$zip->close()) throw new \RuntimeException('Unable to finalize the Excel workbook.');
        $bytes = file_get_contents($path);
        unlink($path);
        if ($bytes === false) throw new \RuntimeException('Unable to read the generated Excel workbook.');
        return $bytes;
    }

    private function docx(string $generatedAt, array $rows): string
    {
        if (!class_exists(PhpWord::class) || !class_exists(\ZipArchive::class) || !class_exists(\XMLWriter::class)) {
            throw new \RuntimeException('Word export dependencies are unavailable.');
        }
        $word = new PhpWord();
        $word->setDefaultFontName('Arial Narrow');
        $word->setDefaultFontSize(10);
        $section = $word->addSection([
            'paperSize' => 'A4', 'orientation' => 'landscape',
            'marginTop' => 850, 'marginBottom' => 850, 'marginLeft' => 700, 'marginRight' => 700,
        ]);
        $section->addText('PERSONALITY TEST RESULT FOR FIELD STUDY DEPLOYMENT', ['bold' => true, 'size' => 14], ['alignment' => 'center', 'spaceAfter' => 0]);
        $section->addText($generatedAt, ['bold' => true, 'size' => 12], ['alignment' => 'center', 'spaceAfter' => 220]);
        $widths = [550, 2900, 1300, 1300, 1300, 1300, 1300, 2300, 2350];
        $table = $section->addTable(['layout' => 'fixed', 'alignment' => JcTable::CENTER, 'width' => 14600, 'unit' => 'dxa', 'borderSize' => 8, 'borderColor' => '404040', 'cellMargin' => 60]);
        $table->addRow(360, ['tblHeader' => true]);
        foreach (self::HEADERS as $i => $header) {
            $fill = [2 => '70AD47', 3 => 'ED7D31', 4 => '4472C4', 5 => 'FFD966', 6 => 'C00000'][$i] ?? 'D9E1F2';
            $table->addCell($widths[$i], ['bgColor' => $fill, 'valign' => 'center'])->addText($header, ['bold' => true, 'size' => 9], ['alignment' => 'center']);
        }
        foreach ($rows as $row) {
            $table->addRow(340, ['cantSplit' => true]);
            foreach ($row as $i => $value) {
                $table->addCell($widths[$i], ['valign' => 'center'])->addText((string) ($value ?: ''), ['size' => 9], ['alignment' => 'center']);
            }
        }
        if ($rows === []) {
            $table->addRow(340);
            $table->addCell(array_sum($widths), ['gridSpan' => count(self::HEADERS)])->addText('No completed BFPI assessment results found.', ['italic' => true, 'color' => '666666']);
        }

        return $this->wordBytes($word);
    }

    private function wordBytes(PhpWord $word): string
    {
        $path = tempnam(sys_get_temp_dir(), 'bfpi-word-');
        if ($path === false) throw new \RuntimeException('Unable to create a temporary Word file.');
        try {
            IOFactory::createWriter($word, 'Word2007')->save($path);
            $bytes = file_get_contents($path);
            if ($bytes === false || $bytes === '') throw new \RuntimeException('Word export returned an empty file.');
            return $bytes;
        } finally {
            if (is_file($path)) unlink($path);
        }
    }

    private function xlsx(string $generatedAt, array $rows): string
    {
        if (!class_exists(\ZipArchive::class)) throw new \RuntimeException('Excel export requires ZipArchive.');
        $zip = new \ZipArchive();
        $path = tempnam(sys_get_temp_dir(), 'bfpi-excel-');
        if ($path === false || $zip->open($path, \ZipArchive::CREATE | \ZipArchive::OVERWRITE) !== true) throw new \RuntimeException('Unable to create the Excel workbook.');
        $escape = static fn ($value): string => htmlspecialchars((string) ($value ?? ''), ENT_XML1 | ENT_COMPAT, 'UTF-8');
        $cell = static function (string $ref, $value, int $style = 0) use ($escape): string {
            return '<c r="'.$ref.'" s="'.$style.'" t="inlineStr"><is><t xml:space="preserve">'.$escape($value).'</t></is></c>';
        };
        $xmlRows = [];
        $xmlRows[] = '<row r="1">'.$cell('A1', 'PERSONALITY TEST RESULT FOR FIELD STUDY DEPLOYMENT', 1).'</row>';
        $xmlRows[] = '<row r="2">'.$cell('A2', $generatedAt, 2).'</row>';
        $headerCells = [];
        foreach (self::HEADERS as $i => $header) {
            $ref = chr(65 + $i).'4';
            $headerCells[] = $cell($ref, $header, [2 => 4, 3 => 5, 4 => 6, 5 => 7, 6 => 8][$i] ?? 3);
        }
        $xmlRows[] = '<row r="4">'.implode('', $headerCells).'</row>';
        foreach ($rows as $i => $row) {
            $number = $i + 5;
            $cells = [];
            foreach ($row as $column => $value) $cells[] = $cell(chr(65 + $column).$number, $value, 9);
            $xmlRows[] = '<row r="'.$number.'">'.implode('', $cells).'</row>';
        }
        $lastRow = max(4, count($rows) + 4);
        $sheet = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
            .'<sheetPr><pageSetUpPr fitToPage="1"/></sheetPr><dimension ref="A1:I'.$lastRow.'"/>'
            .'<sheetViews><sheetView workbookViewId="0" showGridLines="0"><pageLayoutView/></sheetView></sheetViews>'
            .'<cols><col min="1" max="1" width="7" customWidth="1"/><col min="2" max="2" width="30" customWidth="1"/><col min="3" max="7" width="17" customWidth="1"/><col min="8" max="8" width="30" customWidth="1"/><col min="9" max="9" width="30" customWidth="1"/></cols>'
            .'<sheetData>'.implode('', $xmlRows).'</sheetData><mergeCells count="2"><mergeCell ref="A1:I1"/><mergeCell ref="A2:I2"/></mergeCells><printOptions horizontalCentered="1" verticalCentered="0"/>'
            .'<pageMargins left="0.25" right="0.25" top="0.5" bottom="0.5" header="0.2" footer="0.2"/><pageSetup orientation="landscape" paperSize="9" fitToWidth="1" fitToHeight="0"/></worksheet>';
        $zip->addFromString('[Content_Types].xml', '<?xml version="1.0" encoding="UTF-8"?><Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"><Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/><Default Extension="xml" ContentType="application/xml"/><Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/><Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/><Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/></Types>');
        $zip->addFromString('_rels/.rels', '<?xml version="1.0" encoding="UTF-8"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/></Relationships>');
        $zip->addFromString('xl/workbook.xml', '<?xml version="1.0" encoding="UTF-8"?><workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships"><sheets><sheet name="BFPI Summary" sheetId="1" r:id="rId1"/></sheets></workbook>');
        $zip->addFromString('xl/_rels/workbook.xml.rels', '<?xml version="1.0" encoding="UTF-8"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/><Relationship Id="rId2" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/></Relationships>');
        $zip->addFromString('xl/styles.xml', $this->stylesXml());
        $zip->addFromString('xl/worksheets/sheet1.xml', $sheet);
        if (!$zip->close()) throw new \RuntimeException('Unable to finalize the Excel workbook.');
        $bytes = file_get_contents($path);
        unlink($path);
        if ($bytes === false) throw new \RuntimeException('Unable to read the generated Excel workbook.');
        return $bytes;
    }

    private function stylesXml(): string
    {
        return '<?xml version="1.0" encoding="UTF-8"?><styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
            .'<fonts count="3"><font><sz val="10"/><name val="Arial Narrow"/></font><font><b/><sz val="14"/><name val="Arial Narrow"/></font><font><b/><sz val="11"/><name val="Arial Narrow"/></font></fonts>'
            .'<fills count="8"><fill><patternFill patternType="none"/></fill><fill><patternFill patternType="gray125"/></fill><fill><patternFill patternType="solid"><fgColor rgb="FFD9E1F2"/></patternFill></fill><fill><patternFill patternType="solid"><fgColor rgb="FF70AD47"/></patternFill></fill><fill><patternFill patternType="solid"><fgColor rgb="FFED7D31"/></patternFill></fill><fill><patternFill patternType="solid"><fgColor rgb="FF4472C4"/></patternFill></fill><fill><patternFill patternType="solid"><fgColor rgb="FFFFD966"/></patternFill></fill><fill><patternFill patternType="solid"><fgColor rgb="FFC00000"/></patternFill></fill></fills>'
            .'<borders count="2"><border><left/><right/><top/><bottom/><diagonal/></border><border><left style="thin"><color rgb="FF404040"/></left><right style="thin"><color rgb="FF404040"/></right><top style="thin"><color rgb="FF404040"/></top><bottom style="thin"><color rgb="FF404040"/></bottom><diagonal/></border></borders>'
            .'<cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs>'
            .'<cellXfs count="10"><xf fontId="0" fillId="0" borderId="0" xfId="0"/><xf fontId="1" fillId="0" borderId="0" xfId="0" applyAlignment="1"><alignment horizontal="center" vertical="center"/></xf><xf fontId="2" fillId="0" borderId="0" xfId="0" applyAlignment="1"><alignment horizontal="center"/></xf><xf fontId="2" fillId="2" borderId="1" xfId="0" applyAlignment="1"><alignment horizontal="center" vertical="center" wrapText="1"/></xf><xf fontId="2" fillId="3" borderId="1" xfId="0" applyAlignment="1"><alignment horizontal="center"/></xf><xf fontId="2" fillId="4" borderId="1" xfId="0" applyAlignment="1"><alignment horizontal="center"/></xf><xf fontId="2" fillId="5" borderId="1" xfId="0" applyAlignment="1"><alignment horizontal="center"/></xf><xf fontId="2" fillId="6" borderId="1" xfId="0" applyAlignment="1"><alignment horizontal="center"/></xf><xf fontId="2" fillId="7" borderId="1" xfId="0" applyAlignment="1"><alignment horizontal="center"/></xf><xf fontId="0" fillId="0" borderId="1" xfId="0" applyAlignment="1"><alignment horizontal="center" vertical="center" wrapText="1"/></xf></cellXfs></styleSheet>';
    }
}
