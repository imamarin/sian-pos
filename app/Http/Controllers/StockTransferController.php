<?php

namespace App\Http\Controllers;

use App\Models\Branch;
use App\Models\Product;
use App\Models\StockTransfer;
use App\Services\StockTransferService;
use App\Support\BranchContext;
use Exception;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class StockTransferController extends Controller
{
    public function __construct(
        protected StockTransferService $transferService
    ) {}

    public function index()
    {
        $branchId = BranchContext::currentBranchId();

        $query = StockTransfer::with(['fromBranch', 'toBranch', 'user', 'details.sourceProduct.unit'])
            ->latest('transfer_date')
            ->latest('id');

        if ($branchId !== null) {
            $query->where(function ($q) use ($branchId) {
                $q->where('from_branch_id', $branchId)
                  ->orWhere('to_branch_id', $branchId);
            });
        }

        $transfers = $query->paginate(15);

        return view('stock-transfers.index', compact('transfers'));
    }

    public function create()
    {
        $branches = Branch::where('status', true)->orderByDesc('is_headquarters')->orderBy('id')->get();
        $canSelectFromBranch = BranchContext::canSwitchBranch();
        $defaultFromBranchId = BranchContext::operationalBranchId();

        $sourceProducts = Product::with('unit')
            ->where('branch_id', $defaultFromBranchId)
            ->where('stock', '>', 0)
            ->orderBy('name')
            ->get();

        $sourceProductsData = $sourceProducts->map(fn (Product $p) => [
            'id' => $p->id,
            'sku' => $p->sku,
            'name' => $p->name,
            'stock' => (float) $p->stock,
            'unit' => $p->unit?->short_name ?? 'pcs',
        ])->values();

        return view('stock-transfers.create', compact(
            'branches',
            'canSelectFromBranch',
            'defaultFromBranchId',
            'sourceProducts',
            'sourceProductsData'
        ));
    }

    public function branchProducts(Branch $branch)
    {
        $products = Product::with('unit')
            ->where('branch_id', $branch->id)
            ->where('stock', '>', 0)
            ->orderBy('name')
            ->get()
            ->map(fn (Product $p) => [
                'id' => $p->id,
                'sku' => $p->sku,
                'name' => $p->name,
                'stock' => (float) $p->stock,
                'unit' => $p->unit?->short_name ?? 'pcs',
            ]);

        return response()->json(['success' => true, 'data' => $products]);
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'from_branch_id' => ['required', 'exists:branches,id'],
            'to_branch_id' => ['required', 'exists:branches,id', 'different:from_branch_id'],
            'transfer_date' => ['required', 'date'],
            'notes' => ['nullable', 'string', 'max:500'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.product_id' => ['required', 'exists:products,id'],
            'items.*.qty' => ['required', 'numeric', 'gt:0'],
            'items.*.notes' => ['nullable', 'string', 'max:255'],
        ], [
            'to_branch_id.different' => 'Cabang tujuan harus berbeda dari cabang asal.',
            'items.required' => 'Pilih minimal 1 produk untuk ditransfer.',
        ]);

        // Staf cabang hanya boleh mentransfer keluar dari cabangnya sendiri
        if (!BranchContext::canSwitchBranch()) {
            $validated['from_branch_id'] = BranchContext::operationalBranchId();
        }

        try {
            $transfer = $this->transferService->createTransfer($validated, Auth::id());

            return redirect()->route('stock-transfers.show', $transfer->id)
                ->with('success', "Transfer stok #{$transfer->transfer_number} dari {$transfer->fromBranch->name} ke {$transfer->toBranch->name} berhasil diproses!");
        } catch (Exception $e) {
            return back()->withInput()->with('error', 'Gagal memproses transfer stok: ' . $e->getMessage());
        }
    }

    public function show(StockTransfer $stockTransfer)
    {
        $stockTransfer->load(['fromBranch', 'toBranch', 'user', 'details.sourceProduct.unit', 'details.targetProduct.unit']);

        return view('stock-transfers.show', compact('stockTransfer'));
    }
}

