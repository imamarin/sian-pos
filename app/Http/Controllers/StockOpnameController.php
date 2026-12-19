<?php

namespace App\Http\Controllers;

use App\Models\Product;
use App\Models\StockMovement;
use App\Models\StockOpname;
use App\Models\StockOpnameDetail;
use App\Models\StockOpnameReason;
use App\Services\StockService;
use App\Support\ActivityLogger;
use App\Support\BranchContext;
use Carbon\Carbon;
use Exception;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

class StockOpnameController extends Controller
{
    public function __construct(
        protected StockService $stockService
    ) {}

    public function index(Request $request)
    {
        StockOpnameReason::ensureDefaultsSeeded();

        $selectedReason = $request->filled('reason') ? (string) $request->input('reason') : null;
        $selectedProductId = $request->filled('product_id') ? (int) $request->input('product_id') : null;
        $activeTab = $selectedReason !== null
            ? 'documents'
            : ($request->input('tab') === 'reasons' ? 'reasons' : 'documents');

        // 1. Rekap jumlah produk & dampak selisih per alasan opname (scoped sesuai cabang aktif)
        $statsRowsQuery = StockOpnameDetail::query()
            ->join('stock_opnames', 'stock_opnames.id', '=', 'stock_opname_details.stock_opname_id')
            ->select([
                'stock_opname_details.product_id',
                'stock_opname_details.notes',
                'stock_opname_details.difference',
                'stock_opname_details.cost_price',
            ]);
        BranchContext::applyScope($statsRowsQuery, 'stock_opnames.branch_id');

        $detailStats = $statsRowsQuery->get()
            ->groupBy(function ($row) {
                $clean = trim((string) ($row->notes ?? ''));
                return $clean !== '' ? $clean : '__empty__';
            })
            ->map(function ($group, $reasonKey) {
                return (object) [
                    'reason_key' => $reasonKey,
                    'products_count' => $group->pluck('product_id')->unique()->count(),
                    'records_count' => $group->count(),
                    'total_difference' => round((float) $group->sum('difference'), 3),
                    'total_diff_value' => (float) $group->sum(fn ($r) => (float) $r->difference * (float) $r->cost_price),
                ];
            });

        $masterReasonModels = StockOpnameReason::where('status', true)->orderBy('name')->get();
        $masterReasonNames = $masterReasonModels->pluck('name');
        $reasonSummary = collect();

        foreach ($masterReasonModels as $reasonModel) {
            $reasonName = $reasonModel->name;
            $stat = $detailStats->get($reasonName);
            $reasonSummary->push((object) [
                'id' => $reasonModel->id,
                'key' => $reasonName,
                'label' => $reasonName,
                'products_count' => (int) ($stat?->products_count ?? 0),
                'records_count' => (int) ($stat?->records_count ?? 0),
                'total_difference' => round((float) ($stat?->total_difference ?? 0), 3),
                'total_diff_value' => (float) ($stat?->total_diff_value ?? 0),
                'is_master' => true,
            ]);
        }

        // Sertakan juga alasan historis di luar master (jika ada data lama / alasan yang sudah dihapus)
        foreach ($detailStats as $key => $stat) {
            if ($key === '__empty__' || $masterReasonNames->contains($key)) {
                continue;
            }
            $reasonSummary->push((object) [
                'id' => null,
                'key' => $key,
                'label' => $key,
                'products_count' => (int) $stat->products_count,
                'records_count' => (int) $stat->records_count,
                'total_difference' => round((float) $stat->total_difference, 3),
                'total_diff_value' => (float) $stat->total_diff_value,
                'is_master' => false,
            ]);
        }

        if ($detailStats->has('__empty__')) {
            $emptyStat = $detailStats->get('__empty__');
            $reasonSummary->push((object) [
                'id' => null,
                'key' => '__empty__',
                'label' => 'Tanpa Keterangan / Alasan',
                'products_count' => (int) $emptyStat->products_count,
                'records_count' => (int) $emptyStat->records_count,
                'total_difference' => round((float) $emptyStat->total_difference, 3),
                'total_diff_value' => (float) $emptyStat->total_diff_value,
                'is_master' => false,
            ]);
        }

        // 2. Jika filter alasan dipilih, tampilkan riwayat stok opname per produk untuk alasan tersebut
        $filteredDetails = null;
        $selectedReasonLabel = null;
        if ($selectedReason !== null) {
            $selectedReasonLabel = $selectedReason === '__empty__' ? 'Tanpa Keterangan / Alasan' : $selectedReason;

            $filteredQuery = StockOpnameDetail::with(['stockOpname.user', 'stockOpname.branch', 'product.unit', 'product.category'])
                ->join('stock_opnames', 'stock_opnames.id', '=', 'stock_opname_details.stock_opname_id')
                ->select('stock_opname_details.*')
                ->orderByDesc('stock_opnames.opname_date')
                ->orderByDesc('stock_opname_details.id');
            BranchContext::applyScope($filteredQuery, 'stock_opnames.branch_id');

            if ($selectedReason === '__empty__') {
                $filteredQuery->where(function ($q) {
                    $q->whereNull('stock_opname_details.notes')
                      ->orWhereRaw("TRIM(stock_opname_details.notes) = ''");
                });
            } else {
                $filteredQuery->whereRaw('TRIM(stock_opname_details.notes) = ?', [trim($selectedReason)]);
            }

            if ($selectedProductId) {
                $filteredQuery->where('stock_opname_details.product_id', $selectedProductId);
            }

            $filteredDetails = $filteredQuery->paginate(15)->withQueryString();
        }

        // 3. Riwayat dokumen stok opname (ikut terfilter jika alasan aktif)
        $query = StockOpname::with(['user', 'details.product', 'branch'])->latest('opname_date')->latest('id');
        BranchContext::applyScope($query);
        if ($selectedReason !== null) {
            $query->whereHas('details', function ($q) use ($selectedReason, $selectedProductId) {
                if ($selectedReason === '__empty__') {
                    $q->where(function ($sq) {
                        $sq->whereNull('notes')->orWhereRaw("TRIM(notes) = ''");
                    });
                } else {
                    $q->whereRaw('TRIM(notes) = ?', [trim($selectedReason)]);
                }
                if ($selectedProductId) {
                    $q->where('product_id', $selectedProductId);
                }
            });
        }
        $opnames = $query->paginate(10, ['*'], 'doc_page')->withQueryString();

        return view('stock-opnames.index', compact(
            'opnames',
            'reasonSummary',
            'selectedReason',
            'selectedReasonLabel',
            'filteredDetails',
            'activeTab'
        ));
    }

    public function create()
    {
        StockOpnameReason::ensureDefaultsSeeded();

        $branchId = BranchContext::operationalBranchId();
        $productsQuery = Product::with(['category', 'unit'])->orderBy('name');
        if ($branchId !== null) {
            $productsQuery->where('branch_id', $branchId);
        }
        $products = $productsQuery->get();

        $reasons = StockOpnameReason::where('status', true)->orderBy('name')->get();

        $countsRowsQuery = StockOpnameDetail::query()
            ->join('stock_opnames', 'stock_opnames.id', '=', 'stock_opname_details.stock_opname_id')
            ->whereNotNull('stock_opname_details.notes')
            ->select(['stock_opname_details.product_id', 'stock_opname_details.notes']);
        BranchContext::applyScope($countsRowsQuery, 'stock_opnames.branch_id');

        $reasonCountsMap = $countsRowsQuery->get()
            ->filter(fn ($row) => trim((string) $row->notes) !== '')
            ->groupBy(fn ($row) => trim((string) $row->notes))
            ->map(fn ($group) => $group->pluck('product_id')->unique()->count());

        $reasonsData = $reasons->map(fn (StockOpnameReason $r) => [
            'id' => $r->id,
            'name' => $r->name,
            'products_count' => (int) ($reasonCountsMap[$r->name] ?? 0),
        ])->values();

        return view('stock-opnames.create', compact('products', 'reasons', 'reasonsData'));
    }

    public function store(Request $request)
    {
        // Normalisasi tanda koma desimal (mis. "2,5" -> "2.5") agar kompatibel di semua browser/locale
        if (is_array($request->input('items'))) {
            $normalizedItems = [];
            foreach ($request->input('items') as $k => $item) {
                if (is_array($item) && isset($item['physical_stock']) && is_string($item['physical_stock'])) {
                    $item['physical_stock'] = str_replace(',', '.', trim($item['physical_stock']));
                }
                $normalizedItems[$k] = $item;
            }
            $request->merge(['items' => $normalizedItems]);
        }

        $request->validate([
            'opname_date' => ['required', 'date'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.product_id' => ['required', 'exists:products,id'],
            'items.*.physical_stock' => ['required', 'numeric', 'min:0'],
            'items.*.notes' => ['nullable', 'string', 'max:255'],
        ], [
            'items.required' => 'Pilih minimal satu produk untuk diopname.',
            'items.*.physical_stock.numeric' => 'Stok fisik nyata harus berupa angka yang valid (mendukung desimal).',
        ]);

        try {
            DB::transaction(function () use ($request) {
                $date = Carbon::parse($request->opname_date);
                $count = StockOpname::whereDate('created_at', Carbon::today())->count() + 1;
                $opnameNumber = 'OPN-' . $date->format('Ymd') . '-' . str_pad((string) $count, 4, '0', STR_PAD_LEFT);

                $opname = StockOpname::create([
                    'branch_id' => BranchContext::operationalBranchId(),
                    'opname_number' => $opnameNumber,
                    'user_id' => Auth::id(),
                    'opname_date' => $date,
                    'status' => 'adjusted',
                    'notes' => $request->input('notes'),
                ]);

                foreach ($request->input('items') as $item) {
                    $product = Product::where('id', $item['product_id'])->lockForUpdate()->firstOrFail();
                    $systemStock = round((float) $product->stock, 3);
                    $physicalStock = round((float) $item['physical_stock'], 3);
                    $difference = round($physicalStock - $systemStock, 3);

                    $itemNote = trim((string) ($item['notes'] ?? ''));
                    if ($itemNote === '__add_new__') {
                        $itemNote = '';
                    }

                    StockOpnameDetail::create([
                        'stock_opname_id' => $opname->id,
                        'product_id' => $product->id,
                        'system_stock' => $systemStock,
                        'physical_stock' => $physicalStock,
                        'difference' => $difference,
                        'cost_price' => $product->cost_price,
                        'notes' => $itemNote !== '' ? $itemNote : null,
                    ]);

                    $movementNotes = "Penyesuaian Fisik Opname #{$opnameNumber}" . ($itemNote !== '' ? " - {$itemNote}" : '');

                    // Adjust actual stock via StockService
                    $this->stockService->adjustStock(
                        product: $product,
                        physicalStock: $physicalStock,
                        userId: Auth::id(),
                        type: 'opname',
                        refType: StockOpname::class,
                        refId: $opname->id,
                        notes: $movementNotes
                    );
                }

                $itemCount = count($request->input('items'));
                ActivityLogger::log(
                    module: 'stock',
                    action: 'adjusted',
                    description: "Memproses Stok Opname #{$opnameNumber} ({$itemCount} produk diperiksa)",
                    subject: $opname,
                    newValues: [
                        'opname_number' => $opnameNumber,
                        'items_count' => $itemCount,
                        'notes' => $opname->notes,
                    ],
                    branchId: $opname->branch_id
                );
            });

            return redirect()->route('stock-opnames.index')->with('success', 'Stok opname dan penyesuaian saldo berhasil diproses.');
        } catch (Exception $e) {
            return back()->withInput()->with('error', 'Gagal memproses stok opname: ' . $e->getMessage());
        }
    }

    public function show(StockOpname $stockOpname)
    {
        $stockOpname->load(['user', 'details.product.unit']);
        return view('stock-opnames.show', compact('stockOpname'));
    }

    public function storeReason(Request $request)
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:150'],
        ], [
            'name.required' => 'Nama pilihan alasan wajib diisi.',
            'name.max' => 'Nama pilihan alasan maksimal 150 karakter.',
        ]);

        $cleanName = trim((string) preg_replace('/\s+/', ' ', $validated['name']));
        if ($cleanName === '') {
            if ($request->expectsJson()) {
                return response()->json([
                    'success' => false,
                    'message' => 'Nama pilihan alasan wajib diisi.',
                ], 422);
            }
            return redirect()->route('stock-opnames.index', ['tab' => 'reasons'])
                ->with('error', 'Nama pilihan alasan wajib diisi.');
        }

        $existing = StockOpnameReason::whereRaw('LOWER(name) = ?', [mb_strtolower($cleanName)])->first();
        if ($existing) {
            if (!$existing->status) {
                $existing->update(['status' => true]);
            }

            if ($request->expectsJson()) {
                return response()->json([
                    'success' => true,
                    'created' => false,
                    'message' => 'Pilihan alasan sudah ada dan langsung dipilih.',
                    'data' => [
                        'id' => $existing->id,
                        'name' => $existing->name,
                    ],
                ]);
            }

            return redirect()->route('stock-opnames.index', ['tab' => 'reasons'])
                ->with('info', "Pilihan alasan '{$existing->name}' sudah terdaftar.");
        }

        $reason = StockOpnameReason::create([
            'name' => $cleanName,
            'status' => true,
        ]);

        if ($request->expectsJson()) {
            return response()->json([
                'success' => true,
                'created' => true,
                'message' => "Pilihan alasan '{$reason->name}' berhasil ditambahkan.",
                'data' => [
                    'id' => $reason->id,
                    'name' => $reason->name,
                ],
            ], 201);
        }

        return redirect()->route('stock-opnames.index', ['tab' => 'reasons'])
            ->with('success', "Pilihan alasan '{$reason->name}' berhasil ditambahkan.");
    }

    public function updateReason(Request $request, StockOpnameReason $stockOpnameReason)
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:150'],
        ], [
            'name.required' => 'Nama pilihan alasan wajib diisi.',
            'name.max' => 'Nama pilihan alasan maksimal 150 karakter.',
        ]);

        $cleanName = trim((string) preg_replace('/\s+/', ' ', $validated['name']));
        if ($cleanName === '') {
            if ($request->expectsJson()) {
                return response()->json([
                    'success' => false,
                    'message' => 'Nama pilihan alasan wajib diisi.',
                ], 422);
            }
            return redirect()->route('stock-opnames.index', ['tab' => 'reasons'])
                ->with('error', 'Nama pilihan alasan wajib diisi.');
        }

        $duplicate = StockOpnameReason::where('id', '!=', $stockOpnameReason->id)
            ->whereRaw('LOWER(name) = ?', [mb_strtolower($cleanName)])
            ->exists();

        if ($duplicate) {
            $msg = "Pilihan alasan '{$cleanName}' sudah digunakan.";
            if ($request->expectsJson()) {
                return response()->json([
                    'success' => false,
                    'message' => $msg,
                ], 422);
            }
            return redirect()->route('stock-opnames.index', ['tab' => 'reasons'])
                ->with('error', $msg);
        }

        $oldName = $stockOpnameReason->name;

        DB::transaction(function () use ($stockOpnameReason, $oldName, $cleanName) {
            $stockOpnameReason->update(['name' => $cleanName]);

            if ($oldName !== $cleanName) {
                // Sinkronkan riwayat detail stok opname yang memakai alasan lama agar rekap tetap utuh
                StockOpnameDetail::whereRaw('TRIM(notes) = ?', [trim($oldName)])
                    ->update(['notes' => $cleanName]);

                // Sinkronkan catatan mutasi stok opname terkait
                $oldSuffix = ' - ' . $oldName;
                $newSuffix = ' - ' . $cleanName;
                StockMovement::where('type', 'opname')
                    ->where('notes', 'like', '%' . $oldSuffix)
                    ->get()
                    ->each(function (StockMovement $movement) use ($oldSuffix, $newSuffix) {
                        if (str_ends_with((string) $movement->notes, $oldSuffix)) {
                            $updatedNotes = substr((string) $movement->notes, 0, -strlen($oldSuffix)) . $newSuffix;
                            $movement->update(['notes' => $updatedNotes]);
                        }
                    });
            }
        });

        if ($request->expectsJson()) {
            return response()->json([
                'success' => true,
                'message' => "Pilihan alasan berhasil diubah menjadi '{$cleanName}'.",
                'old_name' => $oldName,
                'data' => [
                    'id' => $stockOpnameReason->id,
                    'name' => $stockOpnameReason->name,
                ],
            ]);
        }

        return redirect()->route('stock-opnames.index', ['tab' => 'reasons'])
            ->with('success', "Pilihan alasan '{$oldName}' berhasil diubah menjadi '{$cleanName}'.");
    }

    public function destroyReason(Request $request, StockOpnameReason $stockOpnameReason)
    {
        $name = $stockOpnameReason->name;
        $stockOpnameReason->delete();

        if ($request->expectsJson()) {
            return response()->json([
                'success' => true,
                'message' => "Pilihan alasan '{$name}' berhasil dihapus.",
            ]);
        }

        return redirect()->route('stock-opnames.index', ['tab' => 'reasons'])
            ->with('success', "Pilihan alasan '{$name}' berhasil dihapus.");
    }
}
