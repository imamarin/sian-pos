<?php

namespace App\Http\Controllers;

use App\Models\Category;
use App\Models\Product;
use App\Models\Setting;
use App\Models\StockMovement;
use App\Models\User;
use App\Services\ReportService;
use App\Services\StockService;
use App\Support\ActivityLogger;
use App\Support\BranchContext;
use Barryvdh\DomPDF\Facade\Pdf;
use Exception;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

class StockController extends Controller
{
    public function __construct(
        protected StockService $stockService,
        protected ReportService $reportService
    ) {}

    public function index(Request $request)
    {
        $query = Product::with(['category', 'unit', 'branch'])->latest();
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

        $filter = $request->input('filter');
        if ($filter === 'low') {
            $query->lowStock();
        } elseif ($filter === 'empty') {
            $query->where('stock', '<=', 0);
        }

        $products = $query->paginate(15)->withQueryString();
        $categories = Category::where('status', true)->orderBy('name')->get();

        $totalStockUnits = (int) BranchContext::applyScope(Product::query())->sum('stock');
        $lowStockCount   = (int) BranchContext::applyScope(Product::lowStock())->count();
        $emptyStockCount = (int) BranchContext::applyScope(Product::where('stock', '<=', 0))->count();

        return view('stocks.index', compact('products', 'categories', 'totalStockUnits', 'lowStockCount', 'emptyStockCount'));
    }

    public function stockCard(Product $product)
    {
        $product->load(['category', 'unit']);
        $movements = $product->stockMovements()->with('user')->latest()->paginate(20);

        return view('stocks.card', compact('product', 'movements'));
    }

    public function lowStock()
    {
        return redirect()->route('stocks.index', ['filter' => 'low']);
    }

    /**
     * Build filtered StockMovement query for global In/Out history & PDF export.
     */
    private function buildHistoryQuery(Request $request): array
    {
        $period = $request->input('period', 'this_month');
        $start = null;
        $end = null;

        if ($period !== 'all') {
            [$start, $end] = $this->reportService->resolveDateRange(
                $period,
                $request->input('start_date'),
                $request->input('end_date')
            );
        }

        $query = StockMovement::with(['product.category', 'product.unit', 'user', 'branch']);
        BranchContext::applyScope($query);

        if ($start && $end) {
            $query->whereBetween('created_at', [$start, $end]);
        }

        if ($direction = $request->input('direction')) {
            if ($direction === 'in') {
                $query->where('qty_in', '>', 0);
            } elseif ($direction === 'out') {
                $query->where('qty_out', '>', 0);
            }
        }

        if ($type = $request->input('type')) {
            $query->where('type', $type);
        }

        if ($productId = $request->input('product_id')) {
            $query->where('product_id', (int) $productId);
        }

        if ($categoryId = $request->input('category_id')) {
            $query->whereHas('product', fn ($q) => $q->where('category_id', (int) $categoryId));
        }

        if ($userId = $request->input('user_id')) {
            $query->where('user_id', (int) $userId);
        }

        if ($search = $request->input('search')) {
            $query->where(function ($q) use ($search) {
                $q->where('notes', 'like', "%{$search}%")
                  ->orWhereHas('product', function ($pq) use ($search) {
                      $pq->where('name', 'like', "%{$search}%")
                         ->orWhere('sku', 'like', "%{$search}%")
                         ->orWhere('barcode', 'like', "%{$search}%");
                  });
            });
        }

        return [$query, $start, $end, $period];
    }

    /**
     * Halaman Histori Keluar Masuk Barang Global.
     */
    public function history(Request $request)
    {
        [$query, $start, $end, $period] = $this->buildHistoryQuery($request);

        $summaryQuery = clone $query;
        $totalEvents = (int) $summaryQuery->count();
        $totalIn = (float) (clone $query)->sum('qty_in');
        $totalOut = (float) (clone $query)->sum('qty_out');

        $summary = [
            'total_events' => $totalEvents,
            'total_in' => $totalIn,
            'total_out' => $totalOut,
            'net_movement' => round($totalIn - $totalOut, 3),
        ];

        $movements = $query->latest('created_at')->latest('id')->paginate(25)->withQueryString();

        $productsQuery = Product::with('unit')->orderBy('name');
        BranchContext::applyScope($productsQuery);
        $products = $productsQuery->get();
        $categories = Category::where('status', true)->orderBy('name')->get();
        $users = User::orderBy('name')->get();

        return view('stocks.history', compact(
            'movements',
            'summary',
            'period',
            'start',
            'end',
            'products',
            'categories',
            'users'
        ));
    }

    /**
     * Halaman Form Catat Barang Masuk / Keluar Manual (Multi-Baris seperti Stok Opname).
     */
    public function createManualMovement()
    {
        $branchId = BranchContext::operationalBranchId();
        $productsQuery = Product::with(['category', 'unit'])->orderBy('name');
        if ($branchId !== null) {
            $productsQuery->where('branch_id', $branchId);
        }
        $products = $productsQuery->get();

        return view('stocks.manual_create', compact('products'));
    }

    /**
     * Catat Barang Masuk / Keluar Manual (Adjustment).
     * Mendukung input multi-baris (items[]) dari halaman khusus maupun format tunggal lama.
     */
    public function storeManualMovement(Request $request)
    {
        if ($request->has('items') && is_array($request->input('items'))) {
            // Normalisasi koma desimal pada setiap baris qty
            $normalizedItems = [];
            foreach ($request->input('items') as $k => $item) {
                if (is_array($item) && isset($item['qty']) && is_string($item['qty'])) {
                    $item['qty'] = str_replace(',', '.', trim($item['qty']));
                }
                $normalizedItems[$k] = $item;
            }
            $request->merge(['items' => $normalizedItems]);

            $validated = $request->validate([
                'general_notes' => ['nullable', 'string', 'max:500'],
                'items' => ['required', 'array', 'min:1'],
                'items.*.product_id' => ['required', 'exists:products,id'],
                'items.*.direction' => ['required', 'in:in,out'],
                'items.*.qty' => ['required', 'numeric', 'gt:0'],
                'items.*.reason_category' => ['nullable', 'string', 'max:100'],
                'items.*.notes' => ['nullable', 'string', 'max:500'],
            ], [
                'items.required' => 'Pilih minimal satu produk untuk dicatat.',
                'items.*.product_id.required' => 'Produk pada setiap baris wajib dipilih.',
                'items.*.direction.required' => 'Jenis mutasi (Masuk/Keluar) wajib dipilih.',
                'items.*.qty.required' => 'Jumlah kuantitas wajib diisi.',
                'items.*.qty.numeric' => 'Jumlah kuantitas harus berupa angka yang valid.',
                'items.*.qty.gt' => 'Jumlah kuantitas harus lebih dari 0.',
            ]);

            $generalNotes = trim((string) ($validated['general_notes'] ?? ''));

            try {
                $recorded = DB::transaction(function () use ($validated, $generalNotes) {
                    $results = [];

                    foreach ($validated['items'] as $item) {
                        $direction = $item['direction'];
                        $qty = round((float) $item['qty'], 3);
                        $categoryLabel = trim((string) ($item['reason_category'] ?? ''));
                        $rowNote = trim((string) ($item['notes'] ?? ''));
                        $effectiveNote = $rowNote !== '' ? $rowNote : $generalNotes;

                        $prefix = $direction === 'in' ? 'Barang Masuk Manual' : 'Barang Keluar Manual';
                        $tag = $categoryLabel !== '' ? "[{$prefix} - {$categoryLabel}]" : "[{$prefix}]";
                        $fullNotes = $effectiveNote !== '' ? "{$tag} {$effectiveNote}" : $tag;

                        $movement = $this->stockService->recordMovement(
                            product: (int) $item['product_id'],
                            type: 'adjustment',
                            qtyIn: $direction === 'in' ? $qty : 0,
                            qtyOut: $direction === 'out' ? $qty : 0,
                            userId: Auth::id(),
                            notes: $fullNotes
                        );

                        $prodName = $movement->product?->name ?? 'Produk';
                        $actionWord = $direction === 'in' ? 'penambahan (+' . $qty . ')' : 'pengeluaran (-' . $qty . ')';

                        ActivityLogger::log(
                            module: 'stock',
                            action: 'adjusted',
                            description: "Mutasi stok manual {$actionWord} untuk '{$prodName}' (Saldo: {$movement->stock_before} → {$movement->stock_after})",
                            subject: $movement->product,
                            oldValues: ['stock' => (float) $movement->stock_before],
                            newValues: ['stock' => (float) $movement->stock_after, 'direction' => $direction, 'qty' => $qty, 'notes' => $fullNotes],
                            branchId: $movement->branch_id
                        );

                        $results[] = [
                            'direction' => $direction,
                            'qty' => $qty,
                            'movement' => $movement,
                        ];
                    }

                    return $results;
                });

                $count = count($recorded);
                if ($count === 1) {
                    $first = $recorded[0];
                    $m = $first['movement'];
                    $prodName = $m->product?->name ?? 'Produk';
                    $actionWord = $first['direction'] === 'in' ? 'penambahan (+' . $first['qty'] . ')' : 'pengeluaran (-' . $first['qty'] . ')';

                    return redirect()->route('stocks.history')
                        ->with('success', "Mutasi manual {$actionWord} untuk '{$prodName}' berhasil dicatat! Saldo stok kini: {$m->stock_after}.");
                }

                return redirect()->route('stocks.history')
                    ->with('success', "Berhasil mencatat {$count} baris mutasi stok manual (Masuk / Keluar) sekaligus!");
            } catch (Exception $e) {
                return back()->withInput()->with('error', 'Gagal mencatat mutasi manual: ' . $e->getMessage());
            }
        }

        // Format tunggal lama (backward compatible)
        if ($request->has('qty') && is_string($request->input('qty'))) {
            $request->merge(['qty' => str_replace(',', '.', trim($request->input('qty')))]);
        }

        $validated = $request->validate([
            'product_id' => ['required', 'exists:products,id'],
            'direction' => ['required', 'in:in,out'],
            'qty' => ['required', 'numeric', 'gt:0'],
            'reason_category' => ['nullable', 'string', 'max:100'],
            'notes' => ['required', 'string', 'max:500'],
        ], [
            'product_id.required' => 'Produk wajib dipilih.',
            'direction.required' => 'Pilih jenis mutasi (Barang Masuk atau Barang Keluar).',
            'qty.required' => 'Jumlah kuantitas wajib diisi.',
            'qty.gt' => 'Jumlah kuantitas harus lebih dari 0.',
            'notes.required' => 'Keterangan / alasan mutasi manual wajib diisi.',
        ]);

        $direction = $validated['direction'];
        $qty = round((float) $validated['qty'], 3);
        $categoryLabel = trim((string) ($validated['reason_category'] ?? ''));
        $prefix = $direction === 'in' ? 'Barang Masuk Manual' : 'Barang Keluar Manual';
        $fullNotes = $categoryLabel !== ''
            ? "[{$prefix} - {$categoryLabel}] {$validated['notes']}"
            : "[{$prefix}] {$validated['notes']}";

        try {
            $movement = $this->stockService->recordMovement(
                product: (int) $validated['product_id'],
                type: 'adjustment',
                qtyIn: $direction === 'in' ? $qty : 0,
                qtyOut: $direction === 'out' ? $qty : 0,
                userId: Auth::id(),
                notes: $fullNotes
            );

            $prodName = $movement->product?->name ?? 'Produk';
            $actionWord = $direction === 'in' ? 'penambahan (+' . $qty . ')' : 'pengeluaran (-' . $qty . ')';

            ActivityLogger::log(
                module: 'stock',
                action: 'adjusted',
                description: "Mutasi stok manual {$actionWord} untuk '{$prodName}' (Saldo: {$movement->stock_before} → {$movement->stock_after})",
                subject: $movement->product,
                oldValues: ['stock' => (float) $movement->stock_before],
                newValues: ['stock' => (float) $movement->stock_after, 'direction' => $direction, 'qty' => $qty, 'notes' => $fullNotes],
                branchId: $movement->branch_id
            );

            return redirect()->route('stocks.history')
                ->with('success', "Mutasi manual {$actionWord} untuk '{$prodName}' berhasil dicatat! Saldo stok kini: {$movement->stock_after}.");
        } catch (Exception $e) {
            return back()->withInput()->with('error', 'Gagal mencatat mutasi manual: ' . $e->getMessage());
        }
    }

    /**
     * Export PDF Histori Keluar Masuk Barang.
     */
    public function exportHistoryPdf(Request $request)
    {
        [$query, $start, $end, $period] = $this->buildHistoryQuery($request);

        $records = $query->latest('created_at')->latest('id')->get();
        $totalIn = (float) $records->sum('qty_in');
        $totalOut = (float) $records->sum('qty_out');

        $summary = [
            'total_events' => $records->count(),
            'total_in' => $totalIn,
            'total_out' => $totalOut,
            'net_movement' => round($totalIn - $totalOut, 3),
        ];

        $settings = BranchContext::storeProfile();

        $pdf = Pdf::loadView('stocks.history_pdf', [
            'records' => $records,
            'summary' => $summary,
            'startDate' => $start,
            'endDate' => $end,
            'period' => $period,
            'settings' => $settings,
        ])->setPaper('a4', 'landscape');

        $dateSuffix = ($start && $end)
            ? $start->format('Ymd') . '-' . $end->format('Ymd')
            : 'semua-periode';

        $filename = "Histori-Keluar-Masuk-Barang-{$dateSuffix}.pdf";

        if ($request->boolean('stream')) {
            return $pdf->stream($filename);
        }

        return $pdf->download($filename);
    }
}
