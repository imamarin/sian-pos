<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreProductRequest;
use App\Http\Requests\UpdateProductRequest;
use App\Models\Category;
use App\Models\Product;
use App\Models\Setting;
use App\Models\Unit;
use App\Services\BarcodeService;
use App\Services\ExcelExportService;
use App\Services\ProductImportService;
use App\Services\StockService;
use App\Support\ActivityLogger;
use App\Support\BranchContext;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

class ProductController extends Controller
{
    public function __construct(
        protected StockService $stockService
    ) {}

    public function index(Request $request)
    {
        $query = Product::with(['category', 'unit', 'branch'])->latest();
        BranchContext::applyScope($query);

        // Search by name, SKU, or barcode
        if ($search = $request->input('search')) {
            $query->where(function ($q) use ($search) {
                $q->where('name', 'like', "%{$search}%")
                  ->orWhere('sku', 'like', "%{$search}%")
                  ->orWhere('barcode', 'like', "%{$search}%");
            });
        }

        // Filter by category
        if ($categoryId = $request->input('category_id')) {
            $query->where('category_id', $categoryId);
        }

        // Filter by unit
        if ($unitId = $request->input('unit_id')) {
            $query->where('unit_id', $unitId);
        }

        // Filter by status
        if ($request->has('status') && $request->input('status') !== '') {
            $query->where('status', (bool) $request->input('status'));
        }

        // Filter by stock level
        if ($request->input('stock_status') === 'low') {
            $query->lowStock();
        } elseif ($request->input('stock_status') === 'empty') {
            $query->where('stock', '<=', 0);
        }

        $products = $query->paginate(15)->withQueryString();
        $categories = Category::where('status', true)->orderBy('name')->get();
        $units = Unit::orderBy('name')->get();

        return view('products.index', compact('products', 'categories', 'units'));
    }

    public function create()
    {
        $categories = Category::where('status', true)->orderBy('name')->get();
        $units = Unit::orderBy('name')->get();

        // Auto generate SKU recommendation
        $nextId = (Product::max('id') ?? 0) + 1;
        $suggestedSku = 'PRD-' . str_pad((string) $nextId, 4, '0', STR_PAD_LEFT);

        return view('products.create', compact('categories', 'units', 'suggestedSku'));
    }

    public function store(StoreProductRequest $request)
    {
        $data = $request->validated();

        if ($request->hasFile('image')) {
            $data['image'] = $request->file('image')->store('products', 'public');
        }

        $data['branch_id'] = BranchContext::operationalBranchId();
        $data['status'] = $request->boolean('status', true);
        $data['discount_type'] = $data['discount_type'] ?? 'fixed';
        $data['discount_value'] = (float) ($data['discount_value'] ?? 0);
        $initialStock = (int) ($data['stock'] ?? 0);
        $data['stock'] = 0; // We set to 0 and record via StockService for proper audit trail

        $product = Product::create($data);

        // Record initial stock movement
        if ($initialStock > 0) {
            $this->stockService->recordMovement(
                product: $product,
                type: 'initial',
                qtyIn: $initialStock,
                qtyOut: 0,
                userId: Auth::id(),
                notes: 'Saldo stok awal pembuatan produk'
            );
        }

        return redirect()->route('products.index')->with('success', "Produk '{$product->name}' berhasil ditambahkan.");
    }

    public function show(Product $product)
    {
        $product->load(['category', 'unit']);
        $movements = $product->stockMovements()->with('user')->latest()->paginate(15);

        return view('products.show', compact('product', 'movements'));
    }

    public function edit(Product $product)
    {
        $categories = Category::where('status', true)->orderBy('name')->get();
        $units = Unit::orderBy('name')->get();

        return view('products.edit', compact('product', 'categories', 'units'));
    }

    public function update(UpdateProductRequest $request, Product $product)
    {
        $data = $request->validated();

        if ($request->hasFile('image')) {
            if ($product->image && Storage::disk('public')->exists($product->image)) {
                Storage::disk('public')->delete($product->image);
            }
            $data['image'] = $request->file('image')->store('products', 'public');
        }

        $data['status'] = $request->boolean('status', true);
        $data['discount_type'] = $data['discount_type'] ?? 'fixed';
        $data['discount_value'] = (float) ($data['discount_value'] ?? 0);

        $hasStockInput = array_key_exists('stock', $data) && $data['stock'] !== null && $data['stock'] !== '';
        $newStock = $hasStockInput ? round((float) $data['stock'], 3) : null;
        unset($data['stock']);

        DB::transaction(function () use ($product, $data, $newStock) {
            $product->update($data);

            // Jika stok diubah lewat Edit Data Produk, catat via StockService agar histori keluar-masuk tetap akurat
            if ($newStock !== null && round((float) $product->stock, 3) !== $newStock) {
                $this->stockService->adjustStock(
                    product: $product,
                    physicalStock: $newStock,
                    userId: Auth::id(),
                    type: 'adjustment',
                    notes: 'Penyesuaian stok dari Edit Data Produk'
                );
            }
        });

        return redirect()->route('products.index')->with('success', "Data produk '{$product->name}' berhasil diperbarui.");
    }

    public function destroy(Product $product)
    {
        $product->delete();
        return redirect()->route('products.index')->with('success', 'Produk berhasil dinonaktifkan/dihapus.');
    }

    public function bulkDestroy(Request $request)
    {
        $selectAllMatching = $request->boolean('select_all_matching');

        if ($selectAllMatching) {
            $query = Product::query();
            BranchContext::applyScope($query);

            if ($search = $request->input('search')) {
                $query->where(function ($q) use ($search) {
                    $q->where('name', 'like', "%{$search}%")
                      ->orWhere('sku', 'like', "%{$search}%")
                      ->orWhere('barcode', 'like', "%{$search}%");
                });
            }
            if ($categoryId = $request->input('category_id')) {
                $query->where('category_id', $categoryId);
            }
            if ($unitId = $request->input('unit_id')) {
                $query->where('unit_id', $unitId);
            }
            if ($request->has('status') && $request->input('status') !== '') {
                $query->where('status', (bool) $request->input('status'));
            }
            if ($request->input('stock_status') === 'low') {
                $query->lowStock();
            } elseif ($request->input('stock_status') === 'empty') {
                $query->where('stock', '<=', 0);
            }

            $targets = $query->get();
        } else {
            $validated = $request->validate([
                'product_ids' => ['required', 'array', 'min:1'],
                'product_ids.*' => ['integer', 'exists:products,id'],
            ], [
                'product_ids.required' => 'Pilih minimal satu produk yang akan dihapus.',
            ]);

            $query = Product::whereIn('id', $validated['product_ids']);
            BranchContext::applyScope($query);
            $targets = $query->get();
        }

        if ($targets->isEmpty()) {
            return redirect()->route('products.index')->with('error', 'Tidak ada produk valid yang dipilih untuk dihapus.');
        }

        $deletedCount = $targets->count();
        $deletedSummary = $targets->take(10)->map(fn (Product $p) => "{$p->name} ({$p->sku})")->values()->all();

        ActivityLogger::withoutLogging(function () use ($targets) {
            foreach ($targets as $product) {
                $product->delete();
            }
        });

        ActivityLogger::log(
            module: 'product',
            action: 'deleted',
            description: "Menghapus {$deletedCount} produk secara massal",
            oldValues: [
                'deleted_count' => $deletedCount,
                'products' => $deletedSummary,
                'select_all_matching' => $selectAllMatching,
            ]
        );

        return redirect()->route('products.index')
            ->with('success', "{$deletedCount} produk terpilih berhasil dinonaktifkan/dihapus.");
    }

    public function exportExcel()
    {
        $query = Product::with(['category', 'unit', 'branch'])->orderBy('name');
        BranchContext::applyScope($query);
        $products = $query->get();

        $filename = "daftar-produk-" . date('Ymd-His') . ".csv";
        $headers = [
            "Content-type"        => "text/csv; charset=UTF-8",
            "Content-Disposition" => "attachment; filename={$filename}",
            "Pragma"              => "no-cache",
            "Cache-Control"       => "must-revalidate, post-check=0, pre-check=0",
            "Expires"             => "0"
        ];

        $columns = ['ID', 'SKU', 'Barcode', 'Nama Produk', 'Kategori', 'Satuan', 'Harga Beli (HPP)', 'Harga Jual', 'Stok', 'Stok Minimal', 'Status', 'Cabang'];

        $callback = function () use ($products, $columns) {
            $file = fopen('php://output', 'w');
            // Add UTF-8 BOM
            fprintf($file, chr(0xEF).chr(0xBB).chr(0xBF));
            fputcsv($file, $columns);

            foreach ($products as $p) {
                fputcsv($file, [
                    $p->id,
                    $p->sku,
                    $p->barcode ?? '-',
                    $p->name,
                    $p->category?->name ?? '-',
                    $p->unit?->name ?? '-',
                    $p->cost_price,
                    $p->selling_price,
                    $p->stock,
                    $p->min_stock,
                    $p->status ? 'Aktif' : 'Nonaktif',
                    $p->branch?->name ?? '-',
                ]);
            }

            fclose($file);
        };

        return response()->stream($callback, 200, $headers);
    }

    /**
     * Download template Excel (.xlsx) untuk import data produk.
     */
    public function downloadImportTemplate(
        ProductImportService $productImportService,
        ExcelExportService $excelExportService
    ) {
        $filename = 'template-import-produk.xlsx';
        $sheets = $productImportService->buildTemplateSheets();

        return $excelExportService->download($filename, $sheets);
    }

    /**
     * Proses import data produk dari file Excel (.xlsx) atau CSV (.csv).
     */
    public function importExcel(Request $request, ProductImportService $productImportService)
    {
        $request->validate([
            'file' => ['required', 'file', 'max:5120', 'extensions:xlsx,csv,txt'],
            'duplicate_mode' => ['nullable', 'in:skip,update'],
            'auto_create_master' => ['nullable', 'boolean'],
            'update_stock_on_existing' => ['nullable', 'boolean'],
        ], [
            'file.required' => 'Pilih file Excel (.xlsx) atau CSV (.csv) yang akan diimpor.',
            'file.file' => 'Unggahan harus berupa file yang valid.',
            'file.max' => 'Ukuran file maksimal 5 MB.',
            'file.extensions' => 'Format file harus .xlsx atau .csv.',
        ]);

        $uploadedFile = $request->file('file');
        $extension = strtolower($uploadedFile->getClientOriginalExtension());

        try {
            $result = $productImportService->import(
                filePath: $uploadedFile->getRealPath(),
                extension: $extension,
                options: [
                    'duplicate_mode' => $request->input('duplicate_mode', 'skip'),
                    'auto_create_master' => $request->boolean('auto_create_master', true),
                    'update_stock_on_existing' => $request->boolean('update_stock_on_existing', false),
                ],
                userId: Auth::id()
            );
        } catch (\Throwable $e) {
            return redirect()->route('products.index')
                ->with('error', 'Import gagal: ' . $e->getMessage());
        }

        $parts = [];
        if ($result['created'] > 0) {
            $parts[] = "{$result['created']} produk baru ditambahkan";
        }
        if ($result['updated'] > 0) {
            $parts[] = "{$result['updated']} produk diperbarui";
        }
        if ($result['skipped'] > 0) {
            $parts[] = "{$result['skipped']} dilewati";
        }
        if ($result['failed'] > 0) {
            $parts[] = "{$result['failed']} gagal";
        }

        $message = 'Import selesai: ' . (!empty($parts) ? implode(', ', $parts) : 'tidak ada data diproses') . '.';
        if ($result['created_categories'] > 0 || $result['created_units'] > 0) {
            $message .= " Master baru dibuat otomatis: {$result['created_categories']} kategori, {$result['created_units']} satuan.";
        }

        $flashKey = ($result['created'] > 0 || $result['updated'] > 0) ? 'success' : 'error';

        return redirect()->route('products.index')
            ->with($flashKey, $message)
            ->with('import_result', $result);
    }

    /**
     * Halaman konfigurasi & cetak label barcode produk (satuan maupun massal)
     */
    public function printBarcode(Request $request)
    {
        $allProductsQuery = Product::where('status', true)->orderBy('name');
        BranchContext::applyScope($allProductsQuery);
        $allProducts = $allProductsQuery->get();

        $quantities = $request->input('quantities', []);
        $productIds = $request->input('product_ids', []);

        if ($request->filled('product_id')) {
            $singleId = (int) $request->input('product_id');
            if (! in_array($singleId, $productIds)) {
                $productIds[] = $singleId;
            }
        }

        if (empty($productIds) && ! empty($quantities)) {
            $productIds = array_keys(array_filter($quantities, fn ($qty) => (int) $qty > 0));
        }

        $defaultQty = max(1, (int) $request->input('default_qty', 4));
        $paperSize = $request->input('paper_size', 'grid_4');
        $showStoreName = $request->has('configured') ? $request->boolean('show_store_name') : true;
        $showProductName = $request->has('configured') ? $request->boolean('show_product_name') : true;
        $showPrice = $request->has('configured') ? $request->boolean('show_price') : true;
        $showCode = $request->has('configured') ? $request->boolean('show_code') : true;

        $selectedProducts = collect();
        if (! empty($productIds)) {
            $selectedQuery = Product::whereIn('id', $productIds)->orderBy('name');
            BranchContext::applyScope($selectedQuery);
            $selectedProducts = $selectedQuery->get();
        }

        $printItems = $selectedProducts->map(function (Product $product) use ($quantities, $defaultQty) {
            $qty = isset($quantities[$product->id]) ? max(0, (int) $quantities[$product->id]) : $defaultQty;
            $code = $product->barcode ?: $product->sku;

            return [
                'product' => $product,
                'qty' => $qty,
                'code' => $code,
                'svg' => BarcodeService::generateSvg($code, 40, 1.35),
            ];
        })->filter(fn ($item) => $item['qty'] > 0)->values();

        $storeName = BranchContext::storeProfile()['store_name'];

        return view('products.barcode', compact(
            'allProducts',
            'printItems',
            'paperSize',
            'showStoreName',
            'showProductName',
            'showPrice',
            'showCode',
            'defaultQty',
            'storeName'
        ));
    }
}
