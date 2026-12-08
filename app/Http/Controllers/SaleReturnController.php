<?php

namespace App\Http\Controllers;

use App\Models\Product;
use App\Models\Sale;
use App\Models\SaleReturn;
use App\Services\ReturnService;
use App\Support\BranchContext;
use Exception;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class SaleReturnController extends Controller
{
    public function __construct(
        protected ReturnService $returnService
    ) {}

    public function index()
    {
        $query = SaleReturn::with(['sale.customer', 'user', 'details.product', 'exchanges.product', 'branch'])->latest('return_date');
        BranchContext::applyScope($query);
        $returns = $query->paginate(15);
        return view('returns.sales.index', compact('returns'));
    }

    public function create(Request $request)
    {
        $saleId = $request->input('sale_id');
        $sale = null;

        if ($saleId) {
            $sale = Sale::with(['details.product', 'customer'])->findOrFail($saleId);
        }

        $completedSalesQuery = Sale::where('status', 'completed')->latest('transaction_date')->limit(30);
        BranchContext::applyScope($completedSalesQuery);
        $completedSales = $completedSalesQuery->get();

        $branchId = $sale?->branch_id ?? BranchContext::operationalBranchId();
        $productsQuery = Product::with('unit')->where('status', true)->orderBy('name');
        if ($branchId !== null) {
            $productsQuery->where('branch_id', $branchId);
        }
        $products = $productsQuery->get();

        return view('returns.sales.create', compact('sale', 'completedSales', 'products'));
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'sale_id' => ['required', 'exists:sales,id'],
            'refund_method' => ['required', 'string', 'in:cash,credit,exchange,none'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.product_id' => ['required', 'exists:products,id'],
            'items.*.qty' => ['nullable', 'numeric', 'min:0'],
            'items.*.item_condition' => ['nullable', 'string', 'in:good,damaged'],
            'items.*.reason' => ['nullable', 'string'],
            'exchange_items' => ['nullable', 'array'],
            'exchange_items.*.product_id' => ['nullable', 'exists:products,id'],
            'exchange_items.*.qty' => ['nullable', 'numeric', 'min:0'],
            'exchange_items.*.unit_price' => ['nullable', 'numeric', 'min:0'],
            'notes' => ['nullable', 'string'],
        ], [
            'items.required' => 'Pilih minimal satu barang yang diretur.',
            'items.*.qty.min' => 'Jumlah retur tidak boleh bernilai negatif.',
        ]);

        // Ambil hanya item yang memiliki Qty Retur > 0
        $validated['items'] = collect($validated['items'])
            ->filter(fn ($item) => (float) ($item['qty'] ?? 0) > 0)
            ->values()
            ->all();

        if (empty($validated['items'])) {
            return back()
                ->withInput()
                ->with('error', 'Pilih minimal satu barang dengan jumlah (Qty Retur) lebih dari 0.');
        }

        try {
            $saleReturn = $this->returnService->processSaleReturn($validated, Auth::id());

            return redirect()->route('returns.sales.show', $saleReturn->id)
                ->with('success', "Retur penjualan #{$saleReturn->return_number} berhasil diproses.");
        } catch (Exception $e) {
            return back()->withInput()->with('error', 'Gagal memproses retur: ' . $e->getMessage());
        }
    }

    public function show(SaleReturn $saleReturn)
    {
        $saleReturn->load(['sale.customer', 'user', 'details.product.unit', 'exchanges.product.unit']);
        return view('returns.sales.show', compact('saleReturn'));
    }
}
