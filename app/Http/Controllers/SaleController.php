<?php

namespace App\Http\Controllers;

use App\Models\Sale;
use App\Models\Setting;
use App\Support\BranchContext;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\URL;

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

    /**
     * Endpoint publik bertanda tangan (signed URL) agar pelanggan bisa langsung membuka/unduh
     * file Invoice PDF dari tautan WhatsApp (wa.me) tanpa harus login.
     */
    public function publicInvoicePdf(Request $request, Sale $sale)
    {
        $sale->load(['user', 'customer', 'details.product.unit', 'returns.details', 'payments', 'branch']);

        $settings = BranchContext::storeProfile($sale->branch_id);

        $pdf = Pdf::loadView('sales.invoice_pdf', compact('sale', 'settings'))
            ->setPaper('a4', 'portrait');

        $filename = "Invoice-{$sale->invoice_number}.pdf";

        return $request->boolean('download') ? $pdf->download($filename) : $pdf->stream($filename);
    }

    /**
     * Susun nomor WA terformat (62...), URL Invoice PDF bertanda tangan, dan pesan wa.me untuk 1 transaksi.
     */
    public static function buildWhatsappInvoicePayload(Sale $sale): array
    {
        $storeProfile = BranchContext::storeProfile($sale->branch_id);
        $storeName = $storeProfile['store_name'] ?? 'Kasir POS';

        $rawPhone = (string) ($sale->customer?->phone ?? '');
        $digits = preg_replace('/[^0-9]/', '', $rawPhone);
        if (str_starts_with($digits, '0')) {
            $digits = '62' . substr($digits, 1);
        } elseif ($digits !== '' && !str_starts_with($digits, '62')) {
            $digits = '62' . $digits;
        }

        $publicPdfUrl = URL::signedRoute('sales.public-invoice-pdf', ['sale' => $sale->id]);

        $effectiveTotal = $sale->total_returned > 0
            ? (float) $sale->net_grand_total
            : (float) $sale->grand_total;

        $statusLabel = match ($sale->payment_status) {
            'unpaid' => 'Belum Bayar (Hutang)',
            'partial' => 'Cicilan (Sisa Rp ' . number_format((float) $sale->remaining_debt, 0, ',', '.') . ')',
            default => 'Lunas',
        };

        $customerName = $sale->customer?->name ?: 'Pelanggan';
        $messageLines = [
            "Halo *{$customerName}*,",
            "Berikut Invoice PDF transaksi Anda di *{$storeName}*:",
            '',
            "No. Invoice: *{$sale->invoice_number}*",
            'Tanggal: ' . $sale->transaction_date->format('d/m/Y H:i'),
            'Total: *Rp ' . number_format($effectiveTotal, 0, ',', '.') . '*',
            "Status: {$statusLabel}",
            '',
            'Download Invoice PDF:',
            $publicPdfUrl,
            '',
            'Terima kasih telah berbelanja!',
        ];

        $message = implode("\n", $messageLines);
        $waUrl = $digits !== ''
            ? 'https://wa.me/' . $digits . '?text=' . rawurlencode($message)
            : 'https://wa.me/?text=' . rawurlencode($message);

        return [
            'invoice_number' => $sale->invoice_number,
            'customer_name' => $customerName,
            'phone' => $digits,
            'raw_phone' => $rawPhone,
            'pdf_url' => $publicPdfUrl,
            'download_url' => route('sales.pdf', ['sale' => $sale->id], false),
            'message' => $message,
            'wa_url' => $waUrl,
        ];
    }

    /**
     * Susun teks struk kasir lengkap + link Invoice PDF bertanda tangan untuk dikirim lewat wa.me dari POS.
     */
    public static function buildWhatsappReceiptPayload(Sale $sale): array
    {
        $sale->loadMissing(['customer', 'branch', 'details.product.unit', 'returns']);

        $storeProfile = BranchContext::storeProfile($sale->branch_id);
        $storeName = $storeProfile['store_name'] ?? 'Kasir POS';

        $rawPhone = (string) ($sale->customer?->phone ?? '');
        $digits = preg_replace('/[^0-9]/', '', $rawPhone);
        if (str_starts_with($digits, '0')) {
            $digits = '62' . substr($digits, 1);
        } elseif ($digits !== '' && !str_starts_with($digits, '62')) {
            $digits = '62' . $digits;
        }

        $publicPdfUrl = URL::signedRoute('sales.public-invoice-pdf', ['sale' => $sale->id]);
        $customerName = $sale->customer?->name ?: 'Pelanggan Umum';

        $methodLabel = match ($sale->payment_method) {
            'cash' => 'Tunai',
            'qris' => 'QRIS',
            'transfer' => 'Transfer',
            'debit' => 'Debit',
            'credit' => 'Kredit',
            'debt' => 'Tempo/Hutang',
            'split' => 'Split Payment',
            default => strtoupper((string) $sale->payment_method),
        };

        $lines = [
            "*STRUK PEMBELIAN - {$storeName}*",
            "No. Nota: *{$sale->invoice_number}*",
            'Tanggal: ' . $sale->transaction_date->format('d/m/Y H:i'),
            "Pelanggan: {$customerName}",
            '',
            'Rincian Belanja:',
        ];

        foreach ($sale->details as $item) {
            $qtyText = rtrim(rtrim(number_format((float) $item->qty, 3, ',', '.'), '0'), ',');
            $unitText = $item->product?->unit?->short_name ?? '';
            $unitSuffix = $unitText !== '' ? " {$unitText}" : '';
            $lines[] = "- {$item->product_name} ({$qtyText}{$unitSuffix} x Rp " . number_format((float) $item->selling_price, 0, ',', '.') . ') = Rp ' . number_format((float) $item->subtotal, 0, ',', '.');
        }

        $lines[] = '';
        if ((float) $sale->discount_amount > 0) {
            $lines[] = 'Diskon: -Rp ' . number_format((float) $sale->discount_amount, 0, ',', '.');
        }
        if ((float) $sale->voucher_discount > 0) {
            $lines[] = "Voucher ({$sale->voucher_code}): -Rp " . number_format((float) $sale->voucher_discount, 0, ',', '.');
        }
        if ((float) $sale->tax_amount > 0) {
            $lines[] = 'PPN: Rp ' . number_format((float) $sale->tax_amount, 0, ',', '.');
        }
        if ((float) $sale->shipping_cost > 0) {
            $lines[] = 'Ongkir: Rp ' . number_format((float) $sale->shipping_cost, 0, ',', '.');
        }

        $lines[] = '*Total: Rp ' . number_format((float) $sale->grand_total, 0, ',', '.') . '*';
        $lines[] = "Bayar ({$methodLabel}): Rp " . number_format((float) $sale->paid_amount, 0, ',', '.');

        if ((float) $sale->remaining_debt > 0) {
            $lines[] = 'Sisa Hutang: *Rp ' . number_format((float) $sale->remaining_debt, 0, ',', '.') . '*';
        } else {
            $lines[] = 'Kembalian: Rp ' . number_format((float) $sale->change_amount, 0, ',', '.');
        }

        $lines[] = '';
        $lines[] = 'Invoice PDF:';
        $lines[] = $publicPdfUrl;
        $lines[] = '';
        $lines[] = $storeProfile['receipt_footer'] ?? 'Terima kasih telah berbelanja!';

        $message = implode("\n", $lines);
        $waUrl = $digits !== ''
            ? 'https://wa.me/' . $digits . '?text=' . rawurlencode($message)
            : 'https://wa.me/?text=' . rawurlencode($message);

        return [
            'phone' => $digits,
            'message' => $message,
            'pdf_url' => $publicPdfUrl,
            'wa_url' => $waUrl,
        ];
    }
}
