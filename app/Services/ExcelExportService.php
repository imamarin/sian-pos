<?php

namespace App\Services;

use RuntimeException;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use ZipArchive;

/**
 * Lightweight, zero-dependency native OpenXML (.xlsx) generator.
 * Produces genuine .xlsx files with styled headers, borders, auto-fit column widths,
 * numeric cells (ready for SUM/Pivot in Excel & Google Sheets), and multi-sheet support.
 */
class ExcelExportService
{
    public const STYLE_DEFAULT = 0;
    public const STYLE_TITLE = 1;
    public const STYLE_SUBTITLE = 2;
    public const STYLE_HEADER = 3;
    public const STYLE_TEXT = 4;
    public const STYLE_CENTER = 5;
    public const STYLE_INT = 6;
    public const STYLE_CURRENCY = 7;
    public const STYLE_DECIMAL = 8;
    public const STYLE_TOTAL_TEXT = 9;
    public const STYLE_TOTAL_CURRENCY = 10;
    public const STYLE_TOTAL_INT = 11;

    /**
     * Build a styled .xlsx file and return a download response.
     *
     * @param  string  $filename  Filename ending in .xlsx
     * @param  array<int, array{
     *     name: string,
     *     title?: string,
     *     subtitle?: string,
     *     headers: array<int, string>,
     *     rows: array<int, array<int, mixed>>,
     *     totals?: array<int, mixed>,
     *     column_types?: array<int, string>
     * }>  $sheets
     */
    public function download(string $filename, array $sheets): BinaryFileResponse
    {
        if (!str_ends_with(strtolower($filename), '.xlsx')) {
            $filename .= '.xlsx';
        }

        $tempPath = tempnam(sys_get_temp_dir(), 'xlsx_');
        if ($tempPath === false) {
            throw new RuntimeException('Gagal membuat file sementara untuk ekspor Excel.');
        }

        $xlsxPath = $tempPath . '.xlsx';
        @unlink($tempPath);

        $this->buildXlsxFile($xlsxPath, $sheets);

        return response()->download($xlsxPath, $filename, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'Cache-Control' => 'max-age=0',
        ])->deleteFileAfterSend(true);
    }

    /**
     * Create the .xlsx archive on disk.
     */
    public function buildXlsxFile(string $filePath, array $sheets): void
    {
        $zip = new ZipArchive();
        if ($zip->open($filePath, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            throw new RuntimeException('Gagal membuka arsip Zip untuk file Excel (.xlsx).');
        }

        if (empty($sheets)) {
            $sheets = [['name' => 'Data', 'headers' => [], 'rows' => []]];
        }

        // Sanitize sheet names (max 31 chars, no invalid Excel chars, unique)
        $usedNames = [];
        $normalizedSheets = [];
        foreach ($sheets as $idx => $sheet) {
            $rawName = (string) ($sheet['name'] ?? ('Sheet' . ($idx + 1)));
            $cleanName = preg_replace('/[\\\\\/\?\*\[\]\:]/', '', $rawName);
            $cleanName = mb_substr(trim($cleanName ?: ('Sheet' . ($idx + 1))), 0, 31);
            $finalName = $cleanName;
            $suffix = 2;
            while (in_array(strtolower($finalName), $usedNames, true)) {
                $finalName = mb_substr($cleanName, 0, 28) . ' ' . $suffix++;
            }
            $usedNames[] = strtolower($finalName);
            $sheet['name'] = $finalName;
            $normalizedSheets[] = $sheet;
        }

        $zip->addFromString('[Content_Types].xml', $this->buildContentTypesXml(count($normalizedSheets)));
        $zip->addFromString('_rels/.rels', $this->buildRootRelsXml());
        $zip->addFromString('xl/workbook.xml', $this->buildWorkbookXml($normalizedSheets));
        $zip->addFromString('xl/_rels/workbook.xml.rels', $this->buildWorkbookRelsXml(count($normalizedSheets)));
        $zip->addFromString('xl/styles.xml', $this->buildStylesXml());

        foreach ($normalizedSheets as $idx => $sheet) {
            $sheetNum = $idx + 1;
            $zip->addFromString("xl/worksheets/sheet{$sheetNum}.xml", $this->buildWorksheetXml($sheet));
        }

        $zip->close();
    }

    private function buildContentTypesXml(int $sheetCount): string
    {
        $overrides = '';
        for ($i = 1; $i <= $sheetCount; $i++) {
            $overrides .= '<Override PartName="/xl/worksheets/sheet' . $i . '.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>';
        }

        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
            . '<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>'
            . '<Default Extension="xml" ContentType="application/xml"/>'
            . '<Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>'
            . '<Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/>'
            . $overrides
            . '</Types>';
    }

    private function buildRootRelsXml(): string
    {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            . '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/>'
            . '</Relationships>';
    }

    private function buildWorkbookXml(array $sheets): string
    {
        $sheetTags = '';
        foreach ($sheets as $idx => $sheet) {
            $num = $idx + 1;
            $name = $this->escapeXml($sheet['name']);
            $sheetTags .= '<sheet name="' . $name . '" sheetId="' . $num . '" r:id="rId' . $num . '"/>';
        }

        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" '
            . 'xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">'
            . '<sheets>' . $sheetTags . '</sheets>'
            . '</workbook>';
    }

    private function buildWorkbookRelsXml(int $sheetCount): string
    {
        $rels = '';
        for ($i = 1; $i <= $sheetCount; $i++) {
            $rels .= '<Relationship Id="rId' . $i . '" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet' . $i . '.xml"/>';
        }
        $stylesId = $sheetCount + 1;
        $rels .= '<Relationship Id="rId' . $stylesId . '" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/>';

        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            . $rels
            . '</Relationships>';
    }

    private function buildStylesXml(): string
    {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
            . '<numFmts count="3">'
            . '<numFmt numFmtId="164" formatCode="#,##0"/>'
            . '<numFmt numFmtId="165" formatCode="#,##0.00"/>'
            . '<numFmt numFmtId="166" formatCode="#,##0"/>'
            . '</numFmts>'
            . '<fonts count="4">'
            . '<font><sz val="10"/><name val="Calibri"/></font>'
            . '<font><b/><sz val="13"/><color rgb="FF0F172A"/><name val="Calibri"/></font>'
            . '<font><i/><sz val="9"/><color rgb="FF64748B"/><name val="Calibri"/></font>'
            . '<font><b/><sz val="10"/><color rgb="FF0F172A"/><name val="Calibri"/></font>'
            . '</fonts>'
            . '<fills count="4">'
            . '<fill><patternFill patternType="none"/></fill>'
            . '<fill><patternFill patternType="gray125"/></fill>'
            . '<fill><patternFill patternType="solid"><fgColor rgb="FFE2E8F0"/><bgColor indexed="64"/></patternFill></fill>'
            . '<fill><patternFill patternType="solid"><fgColor rgb="FFF1F5F9"/><bgColor indexed="64"/></patternFill></fill>'
            . '</fills>'
            . '<borders count="2">'
            . '<border><left/><right/><top/><bottom/><diagonal/></border>'
            . '<border>'
            . '<left style="thin"><color rgb="FFCBD5E1"/></left>'
            . '<right style="thin"><color rgb="FFCBD5E1"/></right>'
            . '<top style="thin"><color rgb="FFCBD5E1"/></top>'
            . '<bottom style="thin"><color rgb="FFCBD5E1"/></bottom>'
            . '<diagonal/>'
            . '</border>'
            . '</borders>'
            . '<cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs>'
            . '<cellXfs count="12">'
            // 0: default
            . '<xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0"/>'
            // 1: title
            . '<xf numFmtId="0" fontId="1" fillId="0" borderId="0" xfId="0" applyFont="1"/>'
            // 2: subtitle
            . '<xf numFmtId="0" fontId="2" fillId="0" borderId="0" xfId="0" applyFont="1"/>'
            // 3: table header
            . '<xf numFmtId="0" fontId="3" fillId="2" borderId="1" xfId="0" applyFont="1" applyFill="1" applyBorder="1" applyAlignment="1"><alignment horizontal="center" vertical="center" wrapText="1"/></xf>'
            // 4: text cell
            . '<xf numFmtId="0" fontId="0" fillId="0" borderId="1" xfId="0" applyBorder="1" applyAlignment="1"><alignment horizontal="left" vertical="center"/></xf>'
            // 5: centered text cell
            . '<xf numFmtId="0" fontId="0" fillId="0" borderId="1" xfId="0" applyBorder="1" applyAlignment="1"><alignment horizontal="center" vertical="center"/></xf>'
            // 6: integer/qty cell
            . '<xf numFmtId="166" fontId="0" fillId="0" borderId="1" xfId="0" applyNumberFormat="1" applyBorder="1" applyAlignment="1"><alignment horizontal="center" vertical="center"/></xf>'
            // 7: currency cell
            . '<xf numFmtId="164" fontId="0" fillId="0" borderId="1" xfId="0" applyNumberFormat="1" applyBorder="1" applyAlignment="1"><alignment horizontal="right" vertical="center"/></xf>'
            // 8: decimal cell (e.g., percentage or fractional qty)
            . '<xf numFmtId="165" fontId="0" fillId="0" borderId="1" xfId="0" applyNumberFormat="1" applyBorder="1" applyAlignment="1"><alignment horizontal="right" vertical="center"/></xf>'
            // 9: total label cell
            . '<xf numFmtId="0" fontId="3" fillId="3" borderId="1" xfId="0" applyFont="1" applyFill="1" applyBorder="1" applyAlignment="1"><alignment horizontal="right" vertical="center"/></xf>'
            // 10: total currency cell
            . '<xf numFmtId="164" fontId="3" fillId="3" borderId="1" xfId="0" applyNumberFormat="1" applyFont="1" applyFill="1" applyBorder="1" applyAlignment="1"><alignment horizontal="right" vertical="center"/></xf>'
            // 11: total integer cell
            . '<xf numFmtId="166" fontId="3" fillId="3" borderId="1" xfId="0" applyNumberFormat="1" applyFont="1" applyFill="1" applyBorder="1" applyAlignment="1"><alignment horizontal="center" vertical="center"/></xf>'
            . '</cellXfs>'
            . '</styleSheet>';
    }

    private function buildWorksheetXml(array $sheet): string
    {
        $title = $sheet['title'] ?? null;
        $subtitle = $sheet['subtitle'] ?? null;
        $headers = $sheet['headers'] ?? [];
        $rows = $sheet['rows'] ?? [];
        $totals = $sheet['totals'] ?? [];
        $columnTypes = $sheet['column_types'] ?? [];

        $colWidths = [];
        $trackWidth = function (int $colIdx, string $text, int $extra = 3) use (&$colWidths) {
            $len = mb_strlen($text) + $extra;
            if (!isset($colWidths[$colIdx]) || $len > $colWidths[$colIdx]) {
                $colWidths[$colIdx] = min(55, max(8, $len));
            }
        };

        $rowNum = 1;
        $sheetData = '';

        if ($title) {
            $sheetData .= '<row r="' . $rowNum . '" ht="22" customHeight="1">'
                . $this->buildStringCell($this->colLetter(0) . $rowNum, (string) $title, self::STYLE_TITLE)
                . '</row>';
            $rowNum++;
        }

        if ($subtitle) {
            $sheetData .= '<row r="' . $rowNum . '" ht="16" customHeight="1">'
                . $this->buildStringCell($this->colLetter(0) . $rowNum, (string) $subtitle, self::STYLE_SUBTITLE)
                . '</row>';
            $rowNum++;
        }

        if ($title || $subtitle) {
            // Blank spacer row
            $rowNum++;
        }

        // Header Row
        if (!empty($headers)) {
            $cellsXml = '';
            foreach (array_values($headers) as $cIdx => $hText) {
                $strVal = (string) $hText;
                $trackWidth($cIdx, $strVal, 5);
                $cellsXml .= $this->buildStringCell($this->colLetter($cIdx) . $rowNum, $strVal, self::STYLE_HEADER);
            }
            $sheetData .= '<row r="' . $rowNum . '" ht="24" customHeight="1">' . $cellsXml . '</row>';
            $rowNum++;
        }

        // Data Rows
        foreach ($rows as $row) {
            $cellsXml = '';
            foreach (array_values($row) as $cIdx => $val) {
                $colType = $columnTypes[$cIdx] ?? null;
                $ref = $this->colLetter($cIdx) . $rowNum;

                if ($val === null || $val === '') {
                    $cellsXml .= $this->buildStringCell($ref, '', self::STYLE_TEXT);
                    continue;
                }

                if ($colType === 'currency' || ($colType === null && is_float($val))) {
                    $num = (float) $val;
                    $trackWidth($cIdx, number_format($num, 0, ',', '.'), 4);
                    $cellsXml .= $this->buildNumericCell($ref, $num, self::STYLE_CURRENCY);
                } elseif ($colType === 'decimal') {
                    $num = (float) $val;
                    $trackWidth($cIdx, number_format($num, 2, ',', '.'), 4);
                    $cellsXml .= $this->buildNumericCell($ref, $num, self::STYLE_DECIMAL);
                } elseif ($colType === 'int' || ($colType === null && is_int($val))) {
                    $num = (float) $val;
                    $trackWidth($cIdx, number_format($num, 0, ',', '.'), 4);
                    $cellsXml .= $this->buildNumericCell($ref, $num, self::STYLE_INT);
                } elseif ($colType === 'center') {
                    $strVal = (string) $val;
                    $trackWidth($cIdx, $strVal, 3);
                    $cellsXml .= $this->buildStringCell($ref, $strVal, self::STYLE_CENTER);
                } else {
                    $strVal = (string) $val;
                    $trackWidth($cIdx, $strVal, 3);
                    $cellsXml .= $this->buildStringCell($ref, $strVal, self::STYLE_TEXT);
                }
            }
            $sheetData .= '<row r="' . $rowNum . '">' . $cellsXml . '</row>';
            $rowNum++;
        }

        // Optional Total Footer Row
        if (!empty($totals)) {
            $cellsXml = '';
            foreach (array_values($totals) as $cIdx => $val) {
                $colType = $columnTypes[$cIdx] ?? null;
                $ref = $this->colLetter($cIdx) . $rowNum;

                if ($val === null || $val === '') {
                    $cellsXml .= $this->buildStringCell($ref, '', self::STYLE_TOTAL_TEXT);
                } elseif (is_int($val) || is_float($val)) {
                    $num = (float) $val;
                    $style = $colType === 'int' ? self::STYLE_TOTAL_INT : self::STYLE_TOTAL_CURRENCY;
                    $trackWidth($cIdx, number_format($num, 0, ',', '.'), 5);
                    $cellsXml .= $this->buildNumericCell($ref, $num, $style);
                } else {
                    $strVal = (string) $val;
                    $trackWidth($cIdx, $strVal, 4);
                    $cellsXml .= $this->buildStringCell($ref, $strVal, self::STYLE_TOTAL_TEXT);
                }
            }
            $sheetData .= '<row r="' . $rowNum . '" ht="21" customHeight="1">' . $cellsXml . '</row>';
        }

        $colsXml = '';
        if (!empty($colWidths)) {
            ksort($colWidths);
            $colsXml = '<cols>';
            foreach ($colWidths as $cIdx => $width) {
                $colNum = $cIdx + 1;
                $colsXml .= '<col min="' . $colNum . '" max="' . $colNum . '" width="' . $width . '" customWidth="1"/>';
            }
            $colsXml .= '</cols>';
        }

        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
            . $colsXml
            . '<sheetData>' . $sheetData . '</sheetData>'
            . '</worksheet>';
    }

    private function buildStringCell(string $ref, string $value, int $styleIndex): string
    {
        return '<c r="' . $ref . '" s="' . $styleIndex . '" t="inlineStr"><is><t xml:space="preserve">'
            . $this->escapeXml($value)
            . '</t></is></c>';
    }

    private function buildNumericCell(string $ref, float $value, int $styleIndex): string
    {
        $formatted = is_nan($value) || is_infinite($value) ? '0' : (string) $value;
        return '<c r="' . $ref . '" s="' . $styleIndex . '"><v>' . $formatted . '</v></c>';
    }

    private function colLetter(int $index): string
    {
        $letter = '';
        $n = $index + 1;
        while ($n > 0) {
            $rem = ($n - 1) % 26;
            $letter = chr(65 + $rem) . $letter;
            $n = intdiv($n - 1, 26);
        }

        return $letter;
    }

    private function escapeXml(string $value): string
    {
        // Strip control characters disallowed in XML 1.0
        $clean = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F]/', '', $value) ?? '';
        return htmlspecialchars($clean, ENT_XML1 | ENT_QUOTES, 'UTF-8');
    }
}

