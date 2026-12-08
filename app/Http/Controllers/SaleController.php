<?php

namespace App\Http\Controllers;

use App\Models\Sale;
use App\Models\Setting;
use App\Support\BranchContext;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;

class SaleController extends Controller
{
    public function index(Request $request)
    {
        $query = Sale::with(['user', 'customer', 'returns', 'payments', 'branch'])->latest('transaction_date');
        BranchContext::applyScope($query);

        if ($search = $request->input('search')) {
            $query->where(function ($q) use ($search) {
                $q->where('invoice_number', 'like', "%{$search}%")
                  ->orWhereHas('customer', function ($cq) use ($search) {
                      $cq->where('name', 'like', "%{$search}%");
                  });
            });
        }

        if ($request->input('start_date') && $request->input('end_date')) {
            $query->whereBetween('transaction_date', [
                $request->input('start_date') . ' 00:00:00',
                $request->input('end_date') . ' 23:59:59'
            ]);
        }

        if ($method = $request->input('payment_method')) {
            if ($method === 'split') {
                $query->where('payment_method', 'split');
            } else {
                $query->where(function ($q) use ($method) {
                    $q->where('payment_method', $method)
                      ->orWhereHas('payments', fn ($pq) => $pq->where('payment_method', $method));
                });
            }
        }

        $sales = $query->paginate(15)->withQueryString();

        return view('sales.index', compact('sales'));
    }

    public function show(Sale $sale)
    {
        $sale->load(['user', 'customer', 'details.product.unit', 'returns.details.product', 'paymentAllocations.receivablePayment.user', 'payments']);
        return view('sales.show', compact('sale'));
    }

    public function printReceipt(Sale $sale)
    {
        $sale->load(['user', 'customer', 'details', 'returns.details', 'payments', 'branch']);

        $settings = BranchContext::storeProfile($sale->branch_id);

        return view('sales.receipt', compact('sale', 'settings'));
    }

    public function downloadPdf(Sale $sale)
    {
        $sale->load(['user', 'customer', 'details.product.unit', 'returns.details', 'payments', 'branch']);

        $settings = BranchContext::storeProfile($sale->branch_id);

        $pdf = Pdf::loadView('sales.invoice_pdf', compact('sale', 'settings'))
            ->setPaper('a4', 'portrait');

        return $pdf->download("Invoice-{$sale->invoice_number}.pdf");
    }
}
