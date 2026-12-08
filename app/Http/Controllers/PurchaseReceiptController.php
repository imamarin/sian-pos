<?php

namespace App\Http\Controllers;

use App\Models\Branch;
use App\Models\Purchase;
use App\Models\PurchaseDetail;
use App\Models\PurchaseReceipt;
use App\Models\Supplier;
use App\Services\PurchaseService;
use App\Support\BranchContext;
use Exception;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class PurchaseReceiptController extends Controller
{
    public function __construct(
        protected PurchaseService $purchaseService
    ) {}

    public function index(Request $request)
    {
        $tab = $request->input('tab', 'queue');
        $search = $request->input('search');
        $supplierId = $request->input('supplier_id');

        // 1. Antrean PO yang masih memiliki sisa barang di Owner (pending / partial)
        $queueQuery = Purchase::with(['supplier', 'user', 'details.product.unit'])
            ->whereIn('receive_status', ['pending', 'partial'])
            ->latest('purchase_date');

        if ($search) {
            $queueQuery->where(function ($q) use ($search) {
                $q->where('purchase_number', 'like', "%{$search}%")
                  ->orWhereHas('supplier', fn ($sq) => $sq->where('name', 'like', "%{$search}%"))
                  ->orWhereHas('details.product', fn ($pq) => $pq->where('name', 'like', "%{$search}%")->orWhere('sku', 'like', "%{$search}%"));
            });
        }

        if ($supplierId) {
            $queueQuery->where('supplier_id', $supplierId);
        }

        $pendingPurchases = $queueQuery->paginate(15, ['*'], 'queue_page')->withQueryString();

        // 2. Rekap Sisa Barang di Owner per Produk
        $unreceivedDetails = PurchaseDetail::with(['product.unit', 'product.category', 'purchase.supplier'])
            ->whereColumn('received_qty', '<', 'qty')
            ->whereHas('purchase', fn ($q) => $q->whereIn('receive_status', ['pending', 'partial']))
            ->get();

        $ownerStockByProduct = $unreceivedDetails
            ->groupBy('product_id')
            ->map(function ($group) {
                $first = $group->first();
                $totalOrdered = (int) $group->sum('qty');
                $totalReceived = (int) $group->sum('received_qty');
                $totalRemaining = max(0, $totalOrdered - $totalReceived);
                $estimatedValue = (float) $group->sum(fn ($d) => max(0, $d->qty - $d->received_qty) * (float) $d->cost_price);

                return (object) [
                    'product' => $first->product,
                    'po_count' => $group->pluck('purchase_id')->unique()->count(),
                    'total_ordered' => $totalOrdered,
                    'total_received' => $totalReceived,
                    'total_remaining' => $totalRemaining,
                    'estimated_value' => $estimatedValue,
                    'purchases' => $group->map(fn ($d) => (object) [
                        'purchase_id' => $d->purchase_id,
                        'purchase_number' => $d->purchase?->purchase_number,
                        'supplier_name' => $d->purchase?->supplier?->name,
                        'remaining' => max(0, (int) $d->qty - (int) $d->received_qty),
                    ]),
                ];
            })
            ->sortByDesc('total_remaining')
            ->values();

        // 3. Riwayat Pengambilan Barang oleh Tim Gudang (scoped per cabang aktif atau semua cabang)
        $receiptsQuery = PurchaseReceipt::with(['purchase.supplier', 'user', 'branch', 'details.product.unit'])
            ->latest('receipt_date')
            ->latest('id');
        BranchContext::applyScope($receiptsQuery);
        $receipts = $receiptsQuery->paginate(15, ['*'], 'history_page')
            ->withQueryString();

        $summary = [
            'pending_po_count' => Purchase::whereIn('receive_status', ['pending', 'partial'])->count(),
            'total_owner_units' => (int) $unreceivedDetails->sum(fn ($d) => max(0, (int) $d->qty - (int) $d->received_qty)),
            'total_owner_products' => $ownerStockByProduct->count(),
            'total_receipts_count' => BranchContext::applyScope(PurchaseReceipt::query())->count(),
        ];

        $suppliers = Supplier::where('status', true)->orderBy('name')->get();

        return view('purchase-receipts.index', compact(
            'tab',
            'pendingPurchases',
            'ownerStockByProduct',
            'receipts',
            'summary',
            'suppliers'
        ));
    }

    public function create(Purchase $purchase)
    {
        $purchase->load(['supplier', 'user', 'details.product.unit', 'receipts.user', 'receipts.branch', 'receipts.details.product.unit']);

        if ($purchase->receive_status === 'received' || $purchase->total_remaining_qty <= 0) {
            return redirect()->route('purchases.show', $purchase->id)
                ->with('info', "Seluruh barang pada PO #{$purchase->purchase_number} sudah diambil ke stok gudang.");
        }

        $branches = Branch::where('status', true)->orderByDesc('is_headquarters')->orderBy('id')->get();
        $canSelectBranch = BranchContext::canSwitchBranch();
        $defaultBranchId = BranchContext::operationalBranchId();

        return view('purchase-receipts.create', compact('purchase', 'branches', 'canSelectBranch', 'defaultBranchId'));
    }

    public function store(Request $request, Purchase $purchase)
    {
        $validated = $request->validate([
            'branch_id' => ['nullable', 'exists:branches,id'],
            'receipt_date' => ['required', 'date'],
            'notes' => ['nullable', 'string', 'max:500'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.purchase_detail_id' => ['required', 'exists:purchase_details,id'],
            'items.*.qty_received' => ['nullable', 'integer', 'min:0'],
            'items.*.notes' => ['nullable', 'string', 'max:255'],
        ], [
            'receipt_date.required' => 'Tanggal pengambilan barang wajib diisi.',
            'items.required' => 'Daftar barang pengambilan tidak valid.',
        ]);

        // Staf cabang terkunci ke cabangnya sendiri; Super Admin/Owner boleh memilih cabang tujuan
        if (!BranchContext::canSwitchBranch() || empty($validated['branch_id'])) {
            $validated['branch_id'] = BranchContext::operationalBranchId();
        }

        try {
            $receipt = $this->purchaseService->receivePurchaseItems($purchase, $validated, Auth::id());

            return redirect()->route('purchase-receipts.show', $receipt->id)
                ->with('success', "Pengambilan barang #{$receipt->receipt_number} berhasil dicatat dan stok cabang telah bertambah!");
        } catch (Exception $e) {
            return back()->withInput()->with('error', 'Gagal memproses pengambilan gudang: ' . $e->getMessage());
        }
    }

    public function show(PurchaseReceipt $purchaseReceipt)
    {
        $purchaseReceipt->load([
            'branch',
            'purchase.supplier',
            'purchase.user',
            'user',
            'details.product.unit',
            'details.purchaseDetail',
        ]);

        return view('purchase-receipts.show', compact('purchaseReceipt'));
    }
}

