<?php

namespace App\Services;

use App\Models\Customer;
use App\Models\CustomerPointHistory;
use App\Models\MemberLevel;
use App\Support\ActivityLogger;
use App\Support\BranchContext;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Throwable;

class CustomerImportService
{
    public function __construct(
        protected ExcelImportService $excelImportService,
    ) {}

    /**
     * Build template workbook sheets for ExcelExportService.
     *
     * @return array<int, array<string, mixed>>
     */
    public function buildTemplateSheets(): array
    {
        MemberLevel::ensureDefaultsSeeded();
        $levels = MemberLevel::allOrdered();
        $defaultLevelName = $levels->firstWhere('is_default', true)?->name
            ?? ($levels->first()?->name ?? 'Regular');
        $secondLevelName = $levels->skip(1)->first()?->name ?? $defaultLevelName;

        $headers = [
            'Kode Pelanggan',
            'Nama Pelanggan',
            'No. WhatsApp / HP',
            'Email',
            'Alamat',
            'Level Member',
            'Poin Loyalitas',
            'Status',
        ];

        $columnTypes = [
            'text',
            'text',
            'text',
            'text',
            'text',
            'center',
            'int',
            'center',
        ];

        $rows = [
            [
                '',
                'Contoh Pelanggan A',
                '081234567890',
                'pelanggan.a@example.com',
                'Jl. Merdeka No. 10',
                $defaultLevelName,
                0,
                'Aktif',
            ],
            [
                '',
                'Contoh Mitra B',
                '081298765432',
                'mitra.b@example.com',
                'Jl. Sudirman No. 25',
                $secondLevelName,
                50,
                'Aktif',
            ],
        ];

        $guideRows = [
            ['Kode Pelanggan', 'Opsional', 'Kosongkan agar kode dibuat otomatis sesuai prefix Level Member (misal REG-001, RSL-001). Digunakan sebagai kunci pencocokan saat mode Perbarui.'],
            ['Nama Pelanggan', 'WAJIB', 'Nama lengkap pelanggan atau nama usaha/dapur.'],
            ['No. WhatsApp / HP', 'Opsional', 'Format teks agar angka 0 di depan tidak hilang (contoh: 081234567890). Jika Kode kosong, nomor HP ikut dipakai untuk cek duplikat.'],
            ['Email', 'Opsional', 'Alamat email pelanggan (opsional).'],
            ['Alamat', 'Opsional', 'Alamat lengkap pelanggan.'],
            ['Level Member', 'Opsional', 'Isi nama, slug, atau prefix kode level (lihat daftar di bawah). Jika kosong otomatis menggunakan level default.'],
            ['Poin Loyalitas', 'Opsional', 'Saldo poin awal untuk pelanggan baru (default 0). Untuk pelanggan lama hanya berubah bila opsi perbarui poin dicentang.'],
            ['Status', 'Opsional', 'Isi "Aktif" / "1" atau "Nonaktif" / "0". Default: Aktif.'],
            ['', '', ''],
            ['Daftar Level Member Saat Ini', 'Referensi', 'Prefix Kode'],
        ];

        foreach ($levels as $lvl) {
            $guideRows[] = [
                $lvl->name,
                $lvl->slug,
                $lvl->code_prefix,
            ];
        }

        return [
            [
                'name' => 'Template Pelanggan',
                'title' => 'TEMPLATE IMPORT DATA PELANGGAN & MEMBER',
                'subtitle' => 'Hapus atau ubah 2 baris contoh di bawah sebelum mengunggah file ini',
                'headers' => $headers,
                'column_types' => $columnTypes,
                'rows' => $rows,
            ],
            [
                'name' => 'Petunjuk & Referensi',
                'title' => 'PETUNJUK PENGISIAN TEMPLATE IMPORT PELANGGAN',
                'subtitle' => 'Pastikan kolom wajib terisi agar proses import berjalan lancar',
                'headers' => ['Kolom / Level', 'Sifat / Slug', 'Keterangan / Prefix'],
                'column_types' => ['text', 'center', 'text'],
                'rows' => $guideRows,
            ],
        ];
    }

    /**
     * Import customers from an uploaded .xlsx or .csv file.
     *
     * @param  array{
     *     duplicate_mode?: string,
     *     update_points_on_existing?: bool,
     * }  $options
     * @return array<string, mixed>
     */
    public function import(string $filePath, ?string $extension, array $options = [], ?int $userId = null): array
    {
        MemberLevel::ensureDefaultsSeeded();

        $duplicateMode = ($options['duplicate_mode'] ?? 'skip') === 'update' ? 'update' : 'skip';
        $updatePointsOnExisting = $duplicateMode === 'update' && (bool) ($options['update_points_on_existing'] ?? false);

        $sheets = $this->excelImportService->readAllSheets($filePath, $extension);
        $hasAnyRows = false;
        foreach ($sheets as $sheet) {
            if (!empty($sheet['rows'])) {
                $hasAnyRows = true;
                break;
            }
        }
        if (!$hasAnyRows) {
            throw new RuntimeException('File kosong atau tidak berisi baris data.');
        }

        $preferredMatches = [];
        $otherMatches = [];
        foreach ($sheets as $sheet) {
            $sheetRows = $sheet['rows'] ?? [];
            if (empty($sheetRows)) {
                continue;
            }
            $sheetNameNorm = mb_strtolower(trim((string) ($sheet['name'] ?? '')));
            if (in_array($sheetNameNorm, ['export summary', 'petunjuk & referensi', 'petunjuk', 'referensi', 'guide'], true)) {
                continue;
            }

            $detected = $this->detectHeaderRow($sheetRows);
            if ($detected !== null) {
                $candidate = ['rows' => $sheetRows, 'header' => $detected];
                if (str_contains($sheetNameNorm, 'pelanggan') || str_contains($sheetNameNorm, 'customer') || str_contains($sheetNameNorm, 'member')) {
                    $preferredMatches[] = $candidate;
                } else {
                    $otherMatches[] = $candidate;
                }
            }
        }

        $picked = $preferredMatches[0] ?? ($otherMatches[0] ?? null);
        if ($picked === null) {
            throw new RuntimeException('Header kolom tidak dikenali. Pastikan terdapat minimal kolom "Nama Pelanggan" (unduh template agar format sesuai).');
        }

        $rows = $picked['rows'];
        $headerRowIndex = $picked['header']['row_index'];
        $columnMap = $picked['header']['column_map'];

        $dataRows = array_slice($rows, $headerRowIndex + 1);
        if (empty($dataRows)) {
            throw new RuntimeException('File tidak memiliki baris data pelanggan di bawah header.');
        }

        $levels = MemberLevel::allOrdered();
        $defaultLevelSlug = $levels->firstWhere('is_default', true)?->slug
            ?? ($levels->first()?->slug ?? 'regular');

        $levelLookup = [];
        foreach ($levels as $lvl) {
            $slug = strtolower(trim((string) $lvl->slug));
            $levelLookup[$slug] = $slug;
            $levelLookup[mb_strtolower(trim((string) $lvl->name))] = $slug;
            if (!empty($lvl->code_prefix)) {
                $levelLookup[mb_strtolower(trim((string) $lvl->code_prefix))] = $slug;
            }
        }

        $summary = [
            'total_rows' => count($dataRows),
            'created' => 0,
            'updated' => 0,
            'skipped' => 0,
            'failed' => 0,
            'errors' => [],
        ];

        $addError = function (int $excelRowNum, string $message) use (&$summary): void {
            if (count($summary['errors']) < 50) {
                $summary['errors'][] = "Baris {$excelRowNum}: {$message}";
            }
        };

        $getVal = function (array $row, ?int $idx): string {
            if ($idx === null || !array_key_exists($idx, $row)) {
                return '';
            }
            return trim((string) $row[$idx]);
        };

        $branchId = BranchContext::operationalBranchId();

        ActivityLogger::withoutLogging(function () use (
            $dataRows,
            $headerRowIndex,
            $columnMap,
            $getVal,
            $levelLookup,
            $defaultLevelSlug,
            $duplicateMode,
            $updatePointsOnExisting,
            $userId,
            $branchId,
            &$summary,
            $addError
        ) {
            foreach ($dataRows as $offset => $row) {
                $excelRowNum = $headerRowIndex + 2 + $offset;

                $name = $getVal($row, $columnMap['name'] ?? null);
                $code = $getVal($row, $columnMap['code'] ?? null);
                if ($code === '-') {
                    $code = '';
                }
                $rawPhone = $getVal($row, $columnMap['phone'] ?? null);
                $phone = $this->normalizePhone($rawPhone);

                // Skip completely empty rows
                if ($name === '' && $code === '' && $phone === null) {
                    continue;
                }

                if ($name === '') {
                    $summary['failed']++;
                    $addError($excelRowNum, 'Nama Pelanggan wajib diisi.');
                    continue;
                }

                $rawEmail = $getVal($row, $columnMap['email'] ?? null);
                $email = ($rawEmail !== '' && $rawEmail !== '-') ? $rawEmail : null;
                if ($email !== null && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
                    $summary['failed']++;
                    $addError($excelRowNum, "Format email '{$email}' untuk '{$name}' tidak valid.");
                    continue;
                }

                $rawAddress = $getVal($row, $columnMap['address'] ?? null);
                $address = ($rawAddress !== '' && $rawAddress !== '-') ? $rawAddress : null;

                $rawLevel = $getVal($row, $columnMap['member_level'] ?? null);
                $memberLevel = $this->resolveMemberLevel($rawLevel, $levelLookup, $defaultLevelSlug);

                $rawPoints = $getVal($row, $columnMap['points'] ?? null);
                $points = 0;
                if ($rawPoints !== '' && $rawPoints !== '-') {
                    $cleanPts = preg_replace('/[^\d\-]/', '', $rawPoints);
                    if ($cleanPts === null || $cleanPts === '' || !is_numeric($cleanPts)) {
                        $summary['failed']++;
                        $addError($excelRowNum, "Nilai poin '{$rawPoints}' untuk '{$name}' tidak valid.");
                        continue;
                    }
                    $points = max(0, (int) $cleanPts);
                }

                $rawStatus = $getVal($row, $columnMap['status'] ?? null);
                $status = $rawStatus !== '' ? $this->parseStatus($rawStatus) : true;

                // Duplicate matching: by code first, then by phone
                $existing = null;
                if ($code !== '') {
                    $existing = Customer::whereRaw('LOWER(code) = ?', [mb_strtolower($code)])->first();
                }
                if (!$existing && $phone !== null) {
                    $existing = Customer::where('phone', $phone)->first();
                }

                try {
                    if ($existing) {
                        if ($duplicateMode === 'skip') {
                            $summary['skipped']++;
                            $matchBy = ($code !== '' && strcasecmp((string) $existing->code, $code) === 0)
                                ? "Kode '{$existing->code}'"
                                : "No. HP '{$existing->phone}'";
                            $addError($excelRowNum, "{$matchBy} sudah terdaftar atas nama '{$existing->name}' (dilewati).");
                            continue;
                        }

                        DB::transaction(function () use (
                            $existing,
                            $name,
                            $phone,
                            $email,
                            $address,
                            $memberLevel,
                            $status,
                            $updatePointsOnExisting,
                            $rawPoints,
                            $points,
                            $userId,
                            $branchId
                        ) {
                            $updatePayload = [
                                'name' => $name,
                                'member_level' => $memberLevel,
                                'status' => $status,
                            ];
                            if ($phone !== null) {
                                $updatePayload['phone'] = $phone;
                            }
                            if ($email !== null) {
                                $updatePayload['email'] = $email;
                            }
                            if ($address !== null) {
                                $updatePayload['address'] = $address;
                            }

                            $oldPoints = (int) $existing->points;
                            if ($updatePointsOnExisting && $rawPoints !== '' && $rawPoints !== '-' && $oldPoints !== $points) {
                                $updatePayload['points'] = $points;
                            }

                            $existing->update($updatePayload);

                            if (array_key_exists('points', $updatePayload)) {
                                CustomerPointHistory::create([
                                    'branch_id' => $branchId,
                                    'customer_id' => $existing->id,
                                    'user_id' => $userId,
                                    'type' => 'adjustment',
                                    'points' => $points - $oldPoints,
                                    'balance_before' => $oldPoints,
                                    'balance_after' => $points,
                                    'description' => 'Penyesuaian saldo poin dari import Excel pelanggan',
                                ]);
                            }
                        });

                        $summary['updated']++;
                    } else {
                        DB::transaction(function () use (
                            $code,
                            $name,
                            $phone,
                            $email,
                            $address,
                            $memberLevel,
                            $points,
                            $status,
                            $userId,
                            $branchId
                        ) {
                            $finalCode = $code !== '' ? $code : MemberLevel::generateNextCustomerCode($memberLevel);

                            $customer = Customer::create([
                                'code' => $finalCode,
                                'name' => $name,
                                'phone' => $phone,
                                'email' => $email,
                                'address' => $address,
                                'member_level' => $memberLevel,
                                'points' => $points,
                                'status' => $status,
                            ]);

                            if ($points > 0) {
                                CustomerPointHistory::create([
                                    'branch_id' => $branchId,
                                    'customer_id' => $customer->id,
                                    'user_id' => $userId,
                                    'type' => 'adjustment',
                                    'points' => $points,
                                    'balance_before' => 0,
                                    'balance_after' => $points,
                                    'description' => 'Saldo poin awal dari import Excel pelanggan',
                                ]);
                            }
                        });

                        $summary['created']++;
                    }
                } catch (Throwable $e) {
                    $summary['failed']++;
                    $addError($excelRowNum, "Gagal menyimpan '{$name}': " . $e->getMessage());
                }
            }
        });

        ActivityLogger::log(
            module: 'customer',
            action: 'created',
            description: "Import Excel pelanggan selesai: {$summary['created']} baru, {$summary['updated']} diperbarui, {$summary['skipped']} dilewati, {$summary['failed']} gagal",
            newValues: [
                'created' => $summary['created'],
                'updated' => $summary['updated'],
                'skipped' => $summary['skipped'],
                'failed' => $summary['failed'],
                'duplicate_mode' => $duplicateMode,
            ]
        );

        return $summary;
    }

    /**
     * @param  array<int, array<int, string>>  $rows
     * @return array{row_index: int, column_map: array<string, int>}|null
     */
    private function detectHeaderRow(array $rows): ?array
    {
        $aliases = [
            'code' => ['kode pelanggan', 'kode member', 'kode', 'code', 'id pelanggan', 'customer code'],
            'name' => ['nama pelanggan', 'nama lengkap', 'nama member', 'nama', 'customer name', 'name'],
            'phone' => ['no whatsapp hp', 'no whatsapp', 'whatsapp', 'no hp', 'hp', 'telepon', 'no telepon', 'telp', 'phone', 'kontak'],
            'email' => ['email', 'alamat email', 'e mail'],
            'address' => ['alamat', 'alamat lengkap', 'alamat tempat tinggal', 'address'],
            'member_level' => ['level member', 'member level', 'level', 'tier', 'tipe member', 'keanggotaan'],
            'points' => ['poin loyalitas', 'poin', 'points', 'saldo poin', 'loyalty points'],
            'status' => ['status', 'aktif', 'state'],
        ];

        $maxScan = min(10, count($rows));
        for ($rIdx = 0; $rIdx < $maxScan; $rIdx++) {
            $columnMap = [];
            foreach ($rows[$rIdx] as $cIdx => $cell) {
                $norm = $this->normalizeHeader($cell);
                if ($norm === '') {
                    continue;
                }
                foreach ($aliases as $field => $fieldAliases) {
                    if (isset($columnMap[$field])) {
                        continue;
                    }
                    if (in_array($norm, $fieldAliases, true)) {
                        $columnMap[$field] = $cIdx;
                        break;
                    }
                }
            }

            if (isset($columnMap['name'])) {
                return [
                    'row_index' => $rIdx,
                    'column_map' => $columnMap,
                ];
            }
        }

        return null;
    }

    private function normalizeHeader(string $header): string
    {
        $clean = mb_strtolower(trim($header));
        $clean = str_replace(['*', '_', '-', '(', ')', '/', ':', '.'], ' ', $clean);
        $clean = preg_replace('/\b(wajib|opsional|optional|required)\b/u', ' ', $clean) ?? $clean;
        $clean = preg_replace('/\s+/', ' ', $clean) ?? $clean;

        return trim($clean);
    }

    private function normalizePhone(string $raw): ?string
    {
        $clean = trim($raw);
        if ($clean === '' || $clean === '-') {
            return null;
        }
        // Strip trailing ".0" when Excel stores phone numbers as floats
        if (preg_match('/^\d+\.0+$/', $clean)) {
            $clean = preg_replace('/\.0+$/', '', $clean) ?? $clean;
        }
        // Restore leading 0 when Excel stripped it from Indonesian numbers (e.g. 81234567890 -> 081234567890)
        if (preg_match('/^8\d{7,13}$/', $clean)) {
            $clean = '0' . $clean;
        }

        return $clean;
    }

    private function resolveMemberLevel(string $raw, array $levelLookup, string $defaultSlug): string
    {
        $norm = mb_strtolower(trim($raw));
        if ($norm === '' || $norm === '-') {
            return $defaultSlug;
        }

        if ($norm === 'silver') {
            return $levelLookup['reseller'] ?? $defaultSlug;
        }
        if (in_array($norm, ['gold', 'platinum'], true)) {
            return $levelLookup['dapur'] ?? $defaultSlug;
        }

        return $levelLookup[$norm] ?? $defaultSlug;
    }

    private function parseStatus(string $raw): bool
    {
        $norm = mb_strtolower(trim($raw));
        if (in_array($norm, ['nonaktif', 'non-aktif', 'tidak aktif', 'inactive', '0', 'false', 'tidak', 'no'], true)) {
            return false;
        }

        return true;
    }
}
