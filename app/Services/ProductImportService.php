<?php

namespace App\Services;

use App\Models\Category;
use App\Models\MemberLevel;
use App\Models\Product;
use App\Models\Unit;
use App\Support\ActivityLogger;
use App\Support\BranchContext;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

class ProductImportService
{
    public function __construct(
        protected ExcelImportService $excelImportService,
        protected StockService $stockService,
    ) {}

    /**
     * Build template workbook sheets for ExcelExportService.
     *
     * @return array<int, array<string, mixed>>
     */
    public function buildTemplateSheets(): array
    {
        $tierLevels = MemberLevel::tierPriceLevels();
        $firstCategory = Category::where('status', true)->orderBy('name')->value('name') ?? 'Umum';
        $firstUnit = Unit::orderBy('name')->value('short_name') ?? (Unit::orderBy('name')->value('name') ?? 'Pcs');

        $headers = [
            'SKU',
            'Barcode',
            'Nama Produk',
            'Kategori',
            'Satuan',
            'Harga Beli (HPP)',
            'Harga Jual',
            'Stok',
            'Stok Minimal',
            'Tipe Diskon',
            'Nilai Diskon',
            'Status',
        ];

        $columnTypes = [
            'text',
            'text',
            'text',
            'text',
            'text',
            'currency',
            'currency',
            'decimal',
            'decimal',
            'center',
            'currency',
            'center',
        ];

        foreach ($tierLevels as $lvl) {
            $headers[] = 'Harga ' . $lvl->name;
            $columnTypes[] = 'currency';
        }

        $row1 = [
            'PRD-IMP-001',
            '8991234567890',
            'Contoh Produk A',
            $firstCategory,
            $firstUnit,
            10000,
            15000,
            25,
            5,
            'nominal',
            0,
            'Aktif',
        ];
        $row2 = [
            '',
            '',
            'Contoh Produk B (SKU Otomatis)',
            $firstCategory,
            $firstUnit,
            20000,
            28000,
            10,
            3,
            'persen',
            5,
            'Aktif',
        ];

        foreach ($tierLevels as $idx => $lvl) {
            $row1[] = $idx === 0 ? 14000 : 13500;
            $row2[] = '';
        }

        // Sheet 2: Petunjuk & Referensi Data Master
        $guideRows = [
            ['SKU', 'Opsional', 'Kosongkan untuk generate otomatis (PRD-XXXX). Digunakan sebagai kunci pencocokan saat mode Perbarui.'],
            ['Barcode', 'Opsional', 'Kode barcode unik per cabang. Jika duplikat akan mengikuti opsi penanganan duplikat.'],
            ['Nama Produk', 'WAJIB', 'Nama produk yang akan tampil di kasir dan katalog.'],
            ['Kategori', 'WAJIB', 'Nama kategori. Jika belum ada, otomatis dibuat bila opsi "Otomatis buat Kategori/Satuan" dicentang.'],
            ['Satuan', 'WAJIB', 'Nama atau singkatan satuan (misal: Pcs, Kg, Box). Otomatis dibuat bila belum ada (sesuai opsi).'],
            ['Harga Beli (HPP)', 'Opsional', 'Angka modal per satuan. Kosongkan akan dianggap 0.'],
            ['Harga Jual', 'WAJIB', 'Angka harga jual normal per satuan.'],
            ['Stok', 'Opsional', 'Stok awal untuk produk baru (dicatat di histori stok masuk awal). Untuk produk lama hanya berubah bila opsi penyesuaian stok dicentang.'],
            ['Stok Minimal', 'Opsional', 'Batas peringatan stok menipis. Kosongkan dianggap 0.'],
            ['Tipe Diskon', 'Opsional', 'Isi "nominal" (Rp) atau "persen" (%). Default: nominal.'],
            ['Nilai Diskon', 'Opsional', 'Nilai potongan harga produk. Default: 0.'],
            ['Status', 'Opsional', 'Isi "Aktif" / "1" atau "Nonaktif" / "0". Default: Aktif.'],
        ];

        foreach ($tierLevels as $lvl) {
            $guideRows[] = ['Harga ' . $lvl->name, 'Opsional', 'Harga khusus level member "' . $lvl->name . '" (slug: ' . $lvl->slug . '). Kosongkan jika mengikuti harga jual normal.'];
        }

        $categories = Category::orderBy('name')->pluck('name')->all();
        if (!empty($categories)) {
            $guideRows[] = ['', '', ''];
            $guideRows[] = ['Daftar Kategori Saat Ini', 'Referensi', implode(', ', $categories)];
        }

        $units = Unit::orderBy('name')->get()->map(fn (Unit $u) => $u->short_name ? "{$u->name} ({$u->short_name})" : $u->name)->all();
        if (!empty($units)) {
            $guideRows[] = ['Daftar Satuan Saat Ini', 'Referensi', implode(', ', $units)];
        }

        $branch = BranchContext::operationalBranch();
        $branchLabel = $branch ? " | Cabang Aktif: {$branch->name}" : '';

        return [
            [
                'name' => 'Template Produk',
                'title' => 'TEMPLATE IMPORT DATA PRODUK',
                'subtitle' => 'Hapus atau ubah 2 baris contoh di bawah sebelum mengunggah file ini' . $branchLabel,
                'headers' => $headers,
                'column_types' => $columnTypes,
                'rows' => [$row1, $row2],
            ],
            [
                'name' => 'Petunjuk & Referensi',
                'title' => 'PETUNJUK PENGISIAN TEMPLATE IMPORT PRODUK',
                'subtitle' => 'Pastikan kolom wajib terisi agar proses import berjalan lancar',
                'headers' => ['Kolom', 'Sifat', 'Keterangan'],
                'column_types' => ['text', 'center', 'text'],
                'rows' => $guideRows,
            ],
        ];
    }

    /**
     * Import products from an uploaded .xlsx or .csv file into the operational branch.
     *
     * @param  array{
     *     duplicate_mode?: string,
     *     auto_create_master?: bool,
     *     update_stock_on_existing?: bool,
     * }  $options
     * @return array<string, mixed>
     */
    public function import(string $filePath, ?string $extension, array $options = [], ?int $userId = null): array
    {
        $duplicateMode = ($options['duplicate_mode'] ?? 'skip') === 'update' ? 'update' : 'skip';
        $autoCreateMaster = (bool) ($options['auto_create_master'] ?? true);
        $updateStockOnExisting = $duplicateMode === 'update' && (bool) ($options['update_stock_on_existing'] ?? false);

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

        $tierLevels = MemberLevel::tierPriceLevels();
        $selectedSheet = null;
        $headerInfo = null;

        // Scan every sheet (so files exported from Apple Numbers with an "Export Summary" first sheet work seamlessly).
        // Prefer a sheet whose name indicates product data if multiple sheets match.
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

            $detected = $this->detectHeaderRow($sheetRows, $tierLevels);
            if ($detected !== null) {
                $candidate = ['rows' => $sheetRows, 'header' => $detected, 'name' => $sheet['name'] ?? ''];
                if (str_contains($sheetNameNorm, 'produk') || str_contains($sheetNameNorm, 'product')) {
                    $preferredMatches[] = $candidate;
                } else {
                    $otherMatches[] = $candidate;
                }
            }
        }

        $picked = $preferredMatches[0] ?? ($otherMatches[0] ?? null);
        if ($picked !== null) {
            $rows = $picked['rows'];
            $headerInfo = $picked['header'];
        } else {
            throw new RuntimeException('Header kolom tidak dikenali. Pastikan terdapat minimal kolom "Nama Produk" dan "Harga Jual" (unduh template agar format sesuai).');
        }

        $headerRowIndex = $headerInfo['row_index'];
        $columnMap = $headerInfo['column_map'];
        $tierColumnMap = $headerInfo['tier_column_map'];

        if (!isset($columnMap['name'])) {
            throw new RuntimeException('Kolom wajib "Nama Produk" tidak ditemukan pada file Excel.');
        }
        if (!isset($columnMap['selling_price'])) {
            throw new RuntimeException('Kolom wajib "Harga Jual" tidak ditemukan pada file Excel.');
        }

        $dataRows = array_slice($rows, $headerRowIndex + 1);
        if (empty($dataRows)) {
            throw new RuntimeException('File tidak memiliki baris data produk di bawah header.');
        }

        $branchId = BranchContext::operationalBranchId();

        // Preload category & unit caches (case-insensitive)
        $categoriesByKey = [];
        foreach (Category::all() as $cat) {
            $categoriesByKey[mb_strtolower(trim($cat->name))] = $cat;
            if (!empty($cat->slug)) {
                $categoriesByKey[mb_strtolower(trim($cat->slug))] = $cat;
            }
        }

        $unitsByKey = [];
        foreach (Unit::all() as $unit) {
            $unitsByKey[mb_strtolower(trim($unit->name))] = $unit;
            if (!empty($unit->short_name)) {
                $unitsByKey[mb_strtolower(trim($unit->short_name))] = $unit;
            }
        }

        $nextSkuSeq = (int) (Product::withTrashed()->max('id') ?? 0) + 1;

        $summary = [
            'total_rows' => count($dataRows),
            'created' => 0,
            'updated' => 0,
            'skipped' => 0,
            'failed' => 0,
            'created_categories' => 0,
            'created_units' => 0,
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

        ActivityLogger::withoutLogging(function () use (
            $dataRows,
            $headerRowIndex,
            $columnMap,
            $tierColumnMap,
            $getVal,
            $branchId,
            $duplicateMode,
            $autoCreateMaster,
            $updateStockOnExisting,
            $userId,
            &$categoriesByKey,
            &$unitsByKey,
            &$nextSkuSeq,
            &$summary,
            $addError
        ) {
            foreach ($dataRows as $offset => $row) {
                $excelRowNum = $headerRowIndex + 2 + $offset;

                $name = $getVal($row, $columnMap['name'] ?? null);
                $sku = $getVal($row, $columnMap['sku'] ?? null);
                $barcode = $getVal($row, $columnMap['barcode'] ?? null);
                if ($barcode === '-' || $barcode === '') {
                    $barcode = null;
                }

                // Skip completely empty rows
                if ($name === '' && $sku === '' && $barcode === null) {
                    continue;
                }

                if ($name === '') {
                    $summary['failed']++;
                    $addError($excelRowNum, 'Nama Produk wajib diisi.');
                    continue;
                }

                $rawSellingPrice = $getVal($row, $columnMap['selling_price'] ?? null);
                $sellingPrice = $this->parseNumber($rawSellingPrice);
                if ($rawSellingPrice === '' || $sellingPrice === null || $sellingPrice < 0) {
                    $summary['failed']++;
                    $addError($excelRowNum, "Harga Jual untuk '{$name}' tidak valid ({$rawSellingPrice}).");
                    continue;
                }

                $rawCostPrice = $getVal($row, $columnMap['cost_price'] ?? null);
                $costPrice = $rawCostPrice !== '' ? $this->parseNumber($rawCostPrice) : 0.0;
                if ($costPrice === null || $costPrice < 0) {
                    $summary['failed']++;
                    $addError($excelRowNum, "Harga Beli (HPP) untuk '{$name}' tidak valid ({$rawCostPrice}).");
                    continue;
                }

                $rawStock = $getVal($row, $columnMap['stock'] ?? null);
                $stock = $rawStock !== '' ? $this->parseNumber($rawStock) : 0.0;
                if ($stock === null || $stock < 0) {
                    $summary['failed']++;
                    $addError($excelRowNum, "Stok untuk '{$name}' tidak valid ({$rawStock}).");
                    continue;
                }

                $rawMinStock = $getVal($row, $columnMap['min_stock'] ?? null);
                $minStock = $rawMinStock !== '' ? $this->parseNumber($rawMinStock) : 0.0;
                if ($minStock === null || $minStock < 0) {
                    $minStock = 0.0;
                }

                $discountType = $this->parseDiscountType($getVal($row, $columnMap['discount_type'] ?? null));
                $rawDiscountValue = $getVal($row, $columnMap['discount_value'] ?? null);
                $discountValue = $rawDiscountValue !== '' ? max(0.0, (float) ($this->parseNumber($rawDiscountValue) ?? 0)) : 0.0;
                if ($discountType === 'percentage' && $discountValue > 100) {
                    $discountValue = 100.0;
                }

                $rawStatus = $getVal($row, $columnMap['status'] ?? null);
                $status = $rawStatus !== '' ? $this->parseStatus($rawStatus) : true;

                // Resolve Category
                $categoryName = $getVal($row, $columnMap['category'] ?? null);
                $category = null;
                if ($categoryName !== '' && $categoryName !== '-') {
                    $catKey = mb_strtolower($categoryName);
                    $category = $categoriesByKey[$catKey] ?? null;

                    if (!$category) {
                        if ($autoCreateMaster) {
                            $baseSlug = Str::slug($categoryName) ?: 'kategori';
                            $slug = $baseSlug;
                            $suffix = 2;
                            while (Category::where('slug', $slug)->exists()) {
                                $slug = "{$baseSlug}-{$suffix}";
                                $suffix++;
                            }
                            $category = Category::create([
                                'name' => $categoryName,
                                'slug' => $slug,
                                'description' => 'Dibuat otomatis dari import Excel produk',
                                'status' => true,
                            ]);
                            $categoriesByKey[$catKey] = $category;
                            $categoriesByKey[mb_strtolower($slug)] = $category;
                            $summary['created_categories']++;
                        } else {
                            $summary['failed']++;
                            $addError($excelRowNum, "Kategori '{$categoryName}' tidak ditemukan.");
                            continue;
                        }
                    }
                } else {
                    // Fallback to existing "Umum" or first active category when omitted
                    $category = $categoriesByKey['umum'] ?? (reset($categoriesByKey) ?: null);
                    if (!$category) {
                        if ($autoCreateMaster) {
                            $category = Category::firstOrCreate(
                                ['slug' => 'umum'],
                                ['name' => 'Umum', 'description' => 'Kategori default', 'status' => true]
                            );
                            $categoriesByKey['umum'] = $category;
                            $summary['created_categories']++;
                        } else {
                            $summary['failed']++;
                            $addError($excelRowNum, "Kategori untuk '{$name}' wajib diisi.");
                            continue;
                        }
                    }
                }

                // Resolve Unit
                $unitName = $getVal($row, $columnMap['unit'] ?? null);
                $unit = null;
                if ($unitName !== '' && $unitName !== '-') {
                    $unitKey = mb_strtolower($unitName);
                    $unit = $unitsByKey[$unitKey] ?? null;

                    if (!$unit) {
                        if ($autoCreateMaster) {
                            $shortName = mb_substr($unitName, 0, 10);
                            $unit = Unit::create([
                                'name' => $unitName,
                                'short_name' => $shortName,
                            ]);
                            $unitsByKey[$unitKey] = $unit;
                            $unitsByKey[mb_strtolower($shortName)] = $unit;
                            $summary['created_units']++;
                        } else {
                            $summary['failed']++;
                            $addError($excelRowNum, "Satuan '{$unitName}' tidak ditemukan.");
                            continue;
                        }
                    }
                } else {
                    $unit = $unitsByKey['pcs'] ?? (reset($unitsByKey) ?: null);
                    if (!$unit) {
                        if ($autoCreateMaster) {
                            $unit = Unit::firstOrCreate(['name' => 'Pcs'], ['short_name' => 'pcs']);
                            $unitsByKey['pcs'] = $unit;
                            $summary['created_units']++;
                        } else {
                            $summary['failed']++;
                            $addError($excelRowNum, "Satuan untuk '{$name}' wajib diisi.");
                            continue;
                        }
                    }
                }

                // Parse member tier prices
                $memberPrices = [];
                foreach ($tierColumnMap as $slug => $colIdx) {
                    $rawTier = $getVal($row, $colIdx);
                    if ($rawTier !== '') {
                        $tierVal = $this->parseNumber($rawTier);
                        if ($tierVal !== null && $tierVal > 0) {
                            $memberPrices[$slug] = $tierVal;
                        }
                    }
                }

                // Find existing product (including soft-deleted so unique constraints never crash)
                $existing = null;
                if ($sku !== '') {
                    $existing = Product::withTrashed()
                        ->where('branch_id', $branchId)
                        ->where('sku', $sku)
                        ->first();
                }
                if (!$existing && $barcode !== null) {
                    $existing = Product::withTrashed()
                        ->where('branch_id', $branchId)
                        ->where('barcode', $barcode)
                        ->first();
                }

                // Ensure barcode doesn't collide with a different product in this branch
                if ($barcode !== null) {
                    $barcodeOwner = Product::withTrashed()
                        ->where('branch_id', $branchId)
                        ->where('barcode', $barcode)
                        ->when($existing, fn ($q) => $q->where('id', '!=', $existing->id))
                        ->first();
                    if ($barcodeOwner) {
                        if ($duplicateMode === 'skip') {
                            $summary['skipped']++;
                            $addError($excelRowNum, "Barcode '{$barcode}' sudah digunakan oleh produk '{$barcodeOwner->name}' (dilewati).");
                            continue;
                        }
                        $summary['failed']++;
                        $addError($excelRowNum, "Barcode '{$barcode}' bentrok dengan produk lain '{$barcodeOwner->name}' (SKU: {$barcodeOwner->sku}).");
                        continue;
                    }
                }

                try {
                    if ($existing) {
                        if ($duplicateMode === 'skip') {
                            $summary['skipped']++;
                            $extra = $existing->trashed() ? ' [produk terhapus/nonaktif]' : '';
                            $addError($excelRowNum, "SKU/Barcode '{$existing->sku}' sudah ada{$extra} (dilewati).");
                            continue;
                        }

                        DB::transaction(function () use (
                            $existing,
                            $category,
                            $unit,
                            $sku,
                            $barcode,
                            $name,
                            $costPrice,
                            $sellingPrice,
                            $minStock,
                            $discountType,
                            $discountValue,
                            $status,
                            $memberPrices,
                            $tierColumnMap,
                            $updateStockOnExisting,
                            $rawStock,
                            $stock,
                            $userId
                        ) {
                            if ($existing->trashed()) {
                                $existing->restore();
                            }

                            $mergedMemberPrices = is_array($existing->member_prices) ? $existing->member_prices : [];
                            if (!empty($tierColumnMap)) {
                                foreach ($memberPrices as $slug => $price) {
                                    $mergedMemberPrices[$slug] = $price;
                                }
                            }

                            $updatePayload = [
                                'category_id' => $category->id,
                                'unit_id' => $unit->id,
                                'name' => $name,
                                'cost_price' => $costPrice,
                                'selling_price' => $sellingPrice,
                                'min_stock' => $minStock,
                                'discount_type' => $discountType,
                                'discount_value' => $discountValue,
                                'status' => $status,
                                'member_prices' => $mergedMemberPrices,
                            ];

                            if ($sku !== '') {
                                $updatePayload['sku'] = $sku;
                            }
                            if ($barcode !== null) {
                                $updatePayload['barcode'] = $barcode;
                            }
                            if (isset($mergedMemberPrices['reseller'])) {
                                $updatePayload['price_silver'] = $mergedMemberPrices['reseller'];
                            }
                            if (isset($mergedMemberPrices['dapur'])) {
                                $updatePayload['price_gold'] = $mergedMemberPrices['dapur'];
                            }

                            $existing->update($updatePayload);

                            if ($updateStockOnExisting && $rawStock !== '' && round((float) $existing->stock, 3) !== round($stock, 3)) {
                                $this->stockService->adjustStock(
                                    product: $existing,
                                    physicalStock: $stock,
                                    userId: $userId,
                                    type: 'adjustment',
                                    notes: 'Penyesuaian stok dari import Excel produk'
                                );
                            }
                        });

                        $summary['updated']++;
                    } else {
                        // Auto-generate SKU when omitted
                        if ($sku === '') {
                            do {
                                $candidate = 'PRD-' . str_pad((string) $nextSkuSeq++, 4, '0', STR_PAD_LEFT);
                            } while (Product::withTrashed()->where('branch_id', $branchId)->where('sku', $candidate)->exists());
                            $sku = $candidate;
                        }

                        DB::transaction(function () use (
                            $branchId,
                            $category,
                            $unit,
                            $sku,
                            $barcode,
                            $name,
                            $costPrice,
                            $sellingPrice,
                            $stock,
                            $minStock,
                            $discountType,
                            $discountValue,
                            $status,
                            $memberPrices,
                            $userId
                        ) {
                            $product = Product::create([
                                'branch_id' => $branchId,
                                'category_id' => $category->id,
                                'unit_id' => $unit->id,
                                'sku' => $sku,
                                'barcode' => $barcode,
                                'name' => $name,
                                'cost_price' => $costPrice,
                                'selling_price' => $sellingPrice,
                                'price_silver' => $memberPrices['reseller'] ?? null,
                                'price_gold' => $memberPrices['dapur'] ?? null,
                                'member_prices' => $memberPrices,
                                'stock' => 0,
                                'min_stock' => $minStock,
                                'discount_type' => $discountType,
                                'discount_value' => $discountValue,
                                'status' => $status,
                            ]);

                            if ($stock > 0) {
                                $this->stockService->recordMovement(
                                    product: $product,
                                    type: 'initial',
                                    qtyIn: $stock,
                                    qtyOut: 0,
                                    userId: $userId,
                                    notes: 'Saldo stok awal dari import Excel produk'
                                );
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
            module: 'product',
            action: 'created',
            description: "Import Excel produk selesai: {$summary['created']} baru, {$summary['updated']} diperbarui, {$summary['skipped']} dilewati, {$summary['failed']} gagal",
            newValues: [
                'created' => $summary['created'],
                'updated' => $summary['updated'],
                'skipped' => $summary['skipped'],
                'failed' => $summary['failed'],
                'created_categories' => $summary['created_categories'],
                'created_units' => $summary['created_units'],
                'duplicate_mode' => $duplicateMode,
            ]
        );

        return $summary;
    }

    /**
     * Find the header row (scanning the first 10 rows so styled title/subtitle rows are skipped safely).
     *
     * @param  array<int, array<int, string>>  $rows
     * @return array{row_index: int, column_map: array<string, int>, tier_column_map: array<string, int>}|null
     */
    private function detectHeaderRow(array $rows, $tierLevels): ?array
    {
        $aliases = [
            'sku' => ['sku', 'kode sku', 'kode produk', 'product code', 'kode barang'],
            'barcode' => ['barcode', 'kode barcode', 'ean', 'upc'],
            'name' => ['nama produk', 'nama barang', 'nama', 'product name', 'produk'],
            'category' => ['kategori', 'category', 'nama kategori', 'kategori produk'],
            'unit' => ['satuan', 'unit', 'nama satuan', 'satuan produk'],
            'cost_price' => ['harga beli hpp', 'harga beli', 'hpp', 'harga modal', 'modal', 'cost price', 'cost_price', 'harga pokok'],
            'selling_price' => ['harga jual', 'selling price', 'selling_price', 'harga', 'price'],
            'stock' => ['stok', 'stock', 'qty', 'jumlah stok', 'stok awal'],
            'min_stock' => ['stok minimal', 'min stok', 'stok min', 'min stock', 'min_stock', 'batas minimum'],
            'discount_type' => ['tipe diskon', 'jenis diskon', 'discount type', 'discount_type'],
            'discount_value' => ['nilai diskon', 'diskon', 'discount value', 'discount_value', 'discount'],
            'status' => ['status', 'aktif', 'state'],
        ];

        $maxScan = min(10, count($rows));
        for ($rIdx = 0; $rIdx < $maxScan; $rIdx++) {
            $columnMap = [];
            $tierColumnMap = [];

            foreach ($rows[$rIdx] as $cIdx => $cell) {
                $norm = $this->normalizeHeader($cell);
                if ($norm === '') {
                    continue;
                }

                $matched = false;
                foreach ($aliases as $field => $fieldAliases) {
                    if (isset($columnMap[$field])) {
                        continue;
                    }
                    if (in_array($norm, $fieldAliases, true)) {
                        $columnMap[$field] = $cIdx;
                        $matched = true;
                        break;
                    }
                }

                if (!$matched) {
                    foreach ($tierLevels as $lvl) {
                        $lvlNameNorm = $this->normalizeHeader($lvl->name);
                        $lvlSlugNorm = $this->normalizeHeader($lvl->slug);
                        $candidates = [
                            'harga ' . $lvlNameNorm,
                            'harga ' . $lvlSlugNorm,
                            'harga khusus ' . $lvlNameNorm,
                            $lvlNameNorm,
                            $lvlSlugNorm,
                        ];
                        if (in_array($norm, $candidates, true) && !isset($tierColumnMap[$lvl->slug])) {
                            $tierColumnMap[$lvl->slug] = $cIdx;
                            break;
                        }
                    }
                }
            }

            if (isset($columnMap['name']) && (isset($columnMap['selling_price']) || isset($columnMap['cost_price']) || isset($columnMap['sku']))) {
                return [
                    'row_index' => $rIdx,
                    'column_map' => $columnMap,
                    'tier_column_map' => $tierColumnMap,
                ];
            }
        }

        return null;
    }

    private function normalizeHeader(string $header): string
    {
        $clean = mb_strtolower(trim($header));
        $clean = str_replace(['*', '_', '-', '(', ')', '/', ':'], ' ', $clean);
        $clean = preg_replace('/\b(wajib|opsional|optional|required)\b/u', ' ', $clean) ?? $clean;
        $clean = preg_replace('/\s+/', ' ', $clean) ?? $clean;

        return trim($clean);
    }

    private function parseNumber(string $raw): ?float
    {
        $clean = trim($raw);
        if ($clean === '' || $clean === '-') {
            return null;
        }

        // Remove currency symbols and spaces
        $clean = preg_replace('/[^\d.,\-]/', '', $clean) ?? '';
        if ($clean === '' || $clean === '-') {
            return null;
        }

        $hasComma = str_contains($clean, ',');
        $hasDot = str_contains($clean, '.');

        if ($hasComma && $hasDot) {
            // Determine decimal separator by whichever appears last
            if (strrpos($clean, ',') > strrpos($clean, '.')) {
                // Indonesian format: 1.250.000,50
                $clean = str_replace('.', '', $clean);
                $clean = str_replace(',', '.', $clean);
            } else {
                // US/Excel format: 1,250,000.50
                $clean = str_replace(',', '', $clean);
            }
        } elseif ($hasComma) {
            // e.g. 15,50 or 15,000
            if (preg_match('/,\d{3}$/', $clean) && substr_count($clean, ',') >= 1 && !preg_match('/^0,/', $clean)) {
                $clean = str_replace(',', '', $clean);
            } else {
                $clean = str_replace(',', '.', $clean);
            }
        } elseif ($hasDot) {
            // e.g. 15.000 (thousand separator) vs 15.5 (decimal)
            if (substr_count($clean, '.') > 1 || preg_match('/^\d{1,3}\.\d{3}$/', $clean)) {
                $clean = str_replace('.', '', $clean);
            }
        }

        return is_numeric($clean) ? (float) $clean : null;
    }

    private function parseDiscountType(string $raw): string
    {
        $norm = mb_strtolower(trim($raw));
        if (in_array($norm, ['persen', 'percentage', 'percent', '%'], true)) {
            return 'percentage';
        }

        return 'fixed';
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
