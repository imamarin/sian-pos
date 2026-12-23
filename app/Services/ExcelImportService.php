<?php

namespace App\Services;

use RuntimeException;
use SimpleXMLElement;
use ZipArchive;

/**
 * Lightweight, zero-dependency native spreadsheet reader for .xlsx and .csv files.
 */
class ExcelImportService
{
    /**
     * Read all non-empty rows from the first sheet of an .xlsx or .csv file.
     *
     * @return array<int, array<int, string>>  0-indexed list of rows, each row is a 0-indexed list of string values.
     */
    public function readRows(string $filePath, ?string $extension = null): array
    {
        $sheets = $this->readAllSheets($filePath, $extension);

        return $sheets[0]['rows'] ?? [];
    }

    /**
     * Read all worksheets from an .xlsx archive (or a single sheet for .csv/.txt).
     * Useful when tools like Apple Numbers prepend an "Export Summary" sheet before the actual data sheet.
     *
     * @return array<int, array{name: string, rows: array<int, array<int, string>>}>
     */
    public function readAllSheets(string $filePath, ?string $extension = null): array
    {
        if (!is_file($filePath) || !is_readable($filePath)) {
            throw new RuntimeException('File yang diunggah tidak dapat dibaca.');
        }

        $ext = strtolower(trim((string) ($extension ?: pathinfo($filePath, PATHINFO_EXTENSION))));

        return match ($ext) {
            'xlsx' => $this->readXlsxSheets($filePath),
            'csv', 'txt' => [['name' => 'CSV', 'rows' => $this->readCsvRows($filePath)]],
            'xls' => throw new RuntimeException('Format .xls (Excel 97-2003) tidak didukung secara langsung. Silakan simpan ulang file sebagai .xlsx atau .csv lalu unggah kembali.'),
            default => throw new RuntimeException("Format file .{$ext} tidak didukung. Gunakan file .xlsx atau .csv."),
        };
    }

    /**
     * Parse all worksheets of an OpenXML .xlsx archive in workbook order.
     *
     * @return array<int, array{name: string, rows: array<int, array<int, string>>}>
     */
    private function readXlsxSheets(string $filePath): array
    {
        if (!class_exists(ZipArchive::class)) {
            throw new RuntimeException('Ekstensi PHP ZipArchive tidak aktif di server.');
        }

        $zip = new ZipArchive();
        if ($zip->open($filePath) !== true) {
            throw new RuntimeException('File Excel (.xlsx) rusak atau tidak valid.');
        }

        try {
            $sharedStrings = $this->parseSharedStrings($zip);
            $worksheetEntries = $this->resolveAllWorksheetPaths($zip);

            $sheets = [];
            foreach ($worksheetEntries as $entry) {
                $rows = $this->parseWorksheetRows($zip, $entry['path'], $sharedStrings);
                $sheets[] = [
                    'name' => $entry['name'],
                    'rows' => $rows,
                ];
            }

            return $sheets;
        } finally {
            $zip->close();
        }
    }

    /**
     * @param  array<int, string>  $sharedStrings
     * @return array<int, array<int, string>>
     */
    private function parseWorksheetRows(ZipArchive $zip, string $sheetPath, array $sharedStrings): array
    {
        $sheetXml = $zip->getFromName($sheetPath);
        if ($sheetXml === false) {
            return [];
        }

        $xml = $this->loadXml($sheetXml);
        if ($xml === null) {
            return [];
        }

        $rows = [];
        $sheetData = $xml->sheetData ?? null;
        if ($sheetData === null) {
            return [];
        }

        foreach ($sheetData->row as $rowNode) {
            $rowMap = [];
            $maxCol = -1;
            $fallbackCol = 0;

            foreach ($rowNode->c as $cell) {
                $attrs = $cell->attributes();
                $ref = isset($attrs['r']) ? (string) $attrs['r'] : '';
                $colIndex = $ref !== '' ? $this->columnIndexFromRef($ref) : $fallbackCol;
                $fallbackCol = $colIndex + 1;

                $value = $this->extractCellValue($cell, $sharedStrings);
                $rowMap[$colIndex] = trim($value);
                if ($colIndex > $maxCol) {
                    $maxCol = $colIndex;
                }
            }

            if ($maxCol < 0) {
                continue;
            }

            $normalizedRow = [];
            $hasAnyValue = false;
            for ($i = 0; $i <= $maxCol; $i++) {
                $val = $rowMap[$i] ?? '';
                if ($val !== '') {
                    $hasAnyValue = true;
                }
                $normalizedRow[$i] = $val;
            }

            if ($hasAnyValue) {
                $rows[] = $normalizedRow;
            }
        }

        return $rows;
    }

    /**
     * Parse a CSV file with UTF-8 BOM stripping and delimiter auto-detection.
     *
     * @return array<int, array<int, string>>
     */
    private function readCsvRows(string $filePath): array
    {
        $handle = fopen($filePath, 'rb');
        if ($handle === false) {
            throw new RuntimeException('File CSV tidak dapat dibuka.');
        }

        try {
            $firstLine = fgets($handle);
            if ($firstLine === false) {
                return [];
            }

            // Strip UTF-8 BOM
            $firstLine = preg_replace('/^\xEF\xBB\xBF/', '', $firstLine) ?? $firstLine;
            $delimiter = $this->detectCsvDelimiter($firstLine);

            rewind($handle);
            $rows = [];
            $isFirstRow = true;

            while (($data = fgetcsv($handle, 0, $delimiter, '"', '\\')) !== false) {
                if ($isFirstRow && isset($data[0])) {
                    $data[0] = preg_replace('/^\xEF\xBB\xBF/', '', (string) $data[0]) ?? (string) $data[0];
                }
                $isFirstRow = false;

                $cleaned = array_map(function ($val) {
                    $str = trim((string) ($val ?? ''));
                    // Handle potential Windows-1252 CSV files exported by Excel
                    if ($str !== '' && !mb_check_encoding($str, 'UTF-8')) {
                        $str = mb_convert_encoding($str, 'UTF-8', 'Windows-1252');
                    }
                    return $str;
                }, $data);

                $hasAnyValue = false;
                foreach ($cleaned as $cellVal) {
                    if ($cellVal !== '') {
                        $hasAnyValue = true;
                        break;
                    }
                }

                if ($hasAnyValue) {
                    $rows[] = array_values($cleaned);
                }
            }

            return $rows;
        } finally {
            fclose($handle);
        }
    }

    /**
     * @return array<int, string>
     */
    private function parseSharedStrings(ZipArchive $zip): array
    {
        $content = $zip->getFromName('xl/sharedStrings.xml');
        if ($content === false) {
            return [];
        }

        $xml = $this->loadXml($content);
        if ($xml === null) {
            return [];
        }

        $strings = [];
        foreach ($xml->si as $si) {
            if (isset($si->t)) {
                $strings[] = (string) $si->t;
            } elseif (isset($si->r)) {
                $combined = '';
                foreach ($si->r as $run) {
                    $combined .= (string) ($run->t ?? '');
                }
                $strings[] = $combined;
            } else {
                $strings[] = '';
            }
        }

        return $strings;
    }

    /**
     * Resolve all worksheets in workbook order with their sheet name and archive path.
     *
     * @return array<int, array{name: string, path: string}>
     */
    private function resolveAllWorksheetPaths(ZipArchive $zip): array
    {
        $entries = [];
        $workbookXml = $zip->getFromName('xl/workbook.xml');
        $relsXml = $zip->getFromName('xl/_rels/workbook.xml.rels');

        if ($workbookXml !== false && $relsXml !== false) {
            $wb = $this->loadXml($workbookXml);
            $rels = $this->loadXml($relsXml);

            if ($wb !== null && $rels !== null && isset($wb->sheets->sheet)) {
                $relTargets = [];
                foreach ($rels->Relationship as $rel) {
                    $relAttrs = $rel->attributes();
                    $id = (string) ($relAttrs['Id'] ?? '');
                    $rawTarget = (string) ($relAttrs['Target'] ?? '');
                    if ($id === '' || $rawTarget === '') {
                        continue;
                    }
                    $target = ltrim($rawTarget, '/');
                    if (str_starts_with($target, 'xl/')) {
                        $relTargets[$id] = $target;
                    } else {
                        $relTargets[$id] = 'xl/' . ltrim($target, './');
                    }
                }

                foreach ($wb->sheets->sheet as $sheetNode) {
                    $attrs = $sheetNode->attributes();
                    $sheetName = (string) ($attrs['name'] ?? '');

                    $rAttrs = $sheetNode->attributes('http://schemas.openxmlformats.org/officeDocument/2006/relationships');
                    $targetRid = isset($rAttrs['id']) ? (string) $rAttrs['id'] : '';
                    if ($targetRid === '') {
                        $strictAttrs = $sheetNode->attributes('http://purl.oclc.org/ooxml/officeDocument/relationships');
                        $targetRid = isset($strictAttrs['id']) ? (string) $strictAttrs['id'] : '';
                    }

                    if ($targetRid !== '' && isset($relTargets[$targetRid])) {
                        $path = $relTargets[$targetRid];
                        if ($zip->locateName($path) !== false) {
                            $entries[] = ['name' => $sheetName, 'path' => $path];
                        }
                    }
                }
            }
        }

        if (!empty($entries)) {
            return $entries;
        }

        // Fallback: scan xl/worksheets/sheet*.xml in sorted order
        $found = [];
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $name = $zip->getNameIndex($i);
            if ($name !== false && preg_match('#^xl/worksheets/sheet(\d*)\.xml$#i', $name)) {
                $found[] = $name;
            }
        }
        sort($found, SORT_NATURAL | SORT_FLAG_CASE);

        foreach ($found as $path) {
            $entries[] = ['name' => pathinfo($path, PATHINFO_FILENAME), 'path' => $path];
        }

        if (empty($entries)) {
            throw new RuntimeException('Tidak ada worksheet yang ditemukan di dalam file Excel (.xlsx).');
        }

        return $entries;
    }

    /**
     * @param  array<int, string>  $sharedStrings
     */
    private function extractCellValue(SimpleXMLElement $cell, array $sharedStrings): string
    {
        $attrs = $cell->attributes();
        $type = isset($attrs['t']) ? (string) $attrs['t'] : '';

        if ($type === 's') {
            $idx = (int) ((string) ($cell->v ?? -1));
            return $sharedStrings[$idx] ?? '';
        }

        if ($type === 'inlineStr') {
            if (isset($cell->is->t)) {
                return (string) $cell->is->t;
            }
            if (isset($cell->is->r)) {
                $combined = '';
                foreach ($cell->is->r as $run) {
                    $combined .= (string) ($run->t ?? '');
                }
                return $combined;
            }
            return '';
        }

        if ($type === 'b') {
            return ((string) ($cell->v ?? '0')) === '1' ? '1' : '0';
        }

        // Numeric, formula cached value (<v>), or string (<t="str">)
        return (string) ($cell->v ?? '');
    }

    private function columnIndexFromRef(string $ref): int
    {
        if (!preg_match('/^([A-Za-z]+)/', $ref, $matches)) {
            return 0;
        }

        $letters = strtoupper($matches[1]);
        $index = 0;
        $len = strlen($letters);
        for ($i = 0; $i < $len; $i++) {
            $index = $index * 26 + (ord($letters[$i]) - 64);
        }

        return max(0, $index - 1);
    }

    private function detectCsvDelimiter(string $headerLine): string
    {
        $delimiters = [',', ';', "\t"];
        $best = ',';
        $bestCount = -1;

        foreach ($delimiters as $delimiter) {
            $count = substr_count($headerLine, $delimiter);
            if ($count > $bestCount) {
                $bestCount = $count;
                $best = $delimiter;
            }
        }

        return $best;
    }

    private function loadXml(string $content): ?SimpleXMLElement
    {
        $previous = libxml_use_internal_errors(true);
        try {
            $xml = simplexml_load_string($content, SimpleXMLElement::class, LIBXML_NONET | LIBXML_NOCDATA);
            return $xml instanceof SimpleXMLElement ? $xml : null;
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($previous);
        }
    }
}
