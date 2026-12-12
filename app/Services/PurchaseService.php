<?php

namespace App\Services;

use App\Models\CashShift;
use App\Models\PayablePayment;
use App\Models\PayablePaymentAllocation;
use App\Models\Product;
use App\Models\Purchase;
use App\Models\PurchaseDetail;
use App\Models\PurchaseReceipt;
use App\Models\PurchaseReceiptDetail;
use App\Models\Setting;
use App\Models\User;
use App\Support\ActivityLogger;
use App\Support\BranchContext;
use Carbon\Carbon;
use Exception;
use Illuminate\Support\Facades\DB;

class PurchaseService
{
    public function __construct(
        protected StockService $stockService,
        protected CashService $cashService
    ) {}

    public function generatePurchaseNumber(): string
    {
        $prefix = Setting::get('purchase_prefix', 'PO');
        $date = Carbon::now()->format('Ymd');
        $count = Purchase::whereDate('created_at', Carbon::today())->count() + 1;
        $formattedCount = str_pad((string) $count, 4, '0', STR_PAD_LEFT);

        $number = "{$prefix}-{$date}-{$formattedCount}";

        while (Purchase::where('purchase_number', $number)->exists()) {
            $count++;
            $formattedCount = str_pad((string) $count, 4, '0', STR_PAD_LEFT);
            $number = "{$prefix}-{$date}-{$formattedCount}";
        }

        return $number;
    }

    public function generateReceiptNumber(): string
    {
        $date = Carbon::now()->format('Ymd');
        $count = PurchaseReceipt::whereDate('created_at', Carbon::today())->count() + 1;
        $formattedCount = str_pad((string) $count, 4, '0', STR_PAD_LEFT);

        $number = "AMB-{$date}-{$formattedCount}";

        while (PurchaseReceipt::where('receipt_number', $number)->exists()) {
            $count++;
            $formattedCount = str_pad((string) $count, 4, '0', STR_PAD_LEFT);
            $number = "AMB-{$date}-{$formattedCount}";
        }

        return $number;
    }

    /**
     * Create purchase transaction atomically.
     * Barang hasil pembelian disimpan di Owner terlebih dahulu (receive_status = pending),
     * stok toko/POS baru bertambah saat Tim Gudang melakukan pengambilan melalui receivePurchaseItems().
     *
     * @throws Exception
     */
    public function createPurchase(array $data, int $userId): Purchase
    {
        return DB::transaction(function () use ($data, $userId) {
            $items = $data['items'] ?? [];
            if (empty($items)) {
                throw new Exception('Daftar barang pembelian tidak boleh kosong.');
            }

            $purchaseNumber = $this->generatePurchaseNumber();
            $purchaseDate = !empty($data['purchase_date']) ? Carbon::parse($data['purchase_date']) : Carbon::now();

            $subtotal = 0;
            $itemsToProcess = [];

            foreach ($items as $item) {
                $productId = $item['product_id'];
                $qty = (int) ($item['qty'] ?? 1);
                $costPrice = (float) ($item['cost_price'] ?? 0);
                $discount = (float) ($item['discount'] ?? 0);

                if ($qty <= 0) {
                    throw new Exception('Jumlah kuantitas pembelian harus lebih besar dari 0.');
                }

                $product = Product::where('id', $productId)->lockForUpdate()->firstOrFail();
                $lineSubtotal = ($costPrice * $qty) - $discount;
                if ($lineSubtotal < 0) {
                    $lineSubtotal = 0;
                }

                $subtotal += $lineSubtotal;

                $itemsToProcess[] = [
                    'product' => $product,
                    'cost_price' => $costPrice,
                    'qty' => $qty,
                    'discount_amount' => $discount,
                    'subtotal' => $lineSubtotal,
                ];
            }

            $overallDiscount = (float) ($data['discount_amount'] ?? 0);
            $grandTotal = max(0, $subtotal - $overallDiscount);
            $paidAmount = (float) ($data['paid_amount'] ?? $grandTotal);
            $paymentMethod = $data['payment_method'] ?? 'cash';
            $dpPaymentMethod = ($paymentMethod === 'credit' && $paidAmount > 0) ? ($data['dp_payment_method'] ?? 'cash') : null;

            $paymentStatus = 'paid';
            if ($paidAmount <= 0) {
                $paymentStatus = 'unpaid';
            } elseif ($paidAmount < $grandTotal) {
                $paymentStatus = 'partial';
            }

            $purchase = Purchase::create([
                'purchase_number' => $purchaseNumber,
                'user_id' => $userId,
                'supplier_id' => $data['supplier_id'],
                'purchase_date' => $purchaseDate,
                'subtotal' => $subtotal,
                'discount_amount' => $overallDiscount,
                'grand_total' => $grandTotal,
                'paid_amount' => $paidAmount,
                'payment_method' => $paymentMethod,
                'dp_payment_method' => $dpPaymentMethod,
                'payment_status' => $paymentStatus,
                'receive_status' => 'pending',
                'due_date' => !empty($data['due_date']) ? Carbon::parse($data['due_date']) : null,
                'notes' => $data['notes'] ?? null,
            ]);

            foreach ($itemsToProcess as $pItem) {
                PurchaseDetail::create([
                    'purchase_id' => $purchase->id,
                    'product_id' => $pItem['product']->id,
                    'cost_price' => $pItem['cost_price'],
                    'qty' => $pItem['qty'],
                    'received_qty' => 0,
                    'discount_amount' => $pItem['discount_amount'],
                    'subtotal' => $pItem['subtotal'],
                ]);
            }

            // If cash was paid and there is an active shift or user cashflow
            $currentShift = CashShift::where('user_id', $userId)->where('status', 'open')->first();
            if ($paidAmount > 0 && $paymentMethod === 'cash') {
                $this->cashService->recordTransaction(
                    cashShiftId: $currentShift?->id,
                    userId: $userId,
                    type: 'out',
                    category: 'purchase',
                    amount: $paidAmount,
                    refType: Purchase::class,
                    refId: $purchase->id,
                    description: "Pembelian Barang ke Supplier Tunai #{$purchaseNumber}"
                );
            } elseif ($paidAmount > 0 && $paymentMethod === 'credit') {
                $dpAmount = min($paidAmount, $grandTotal);
                $effectiveDpMethod = $dpPaymentMethod ?? 'cash';

                $dateStr = Carbon::now()->format('Ymd');
                $pmtCount = PayablePayment::whereDate('created_at', Carbon::today())->count() + 1;
                $pmtNumber = 'PAY-' . $dateStr . '-' . str_pad((string) $pmtCount, 4, '0', STR_PAD_LEFT);
                while (PayablePayment::where('payment_number', $pmtNumber)->exists()) {
                    $pmtCount++;
                    $pmtNumber = 'PAY-' . $dateStr . '-' . str_pad((string) $pmtCount, 4, '0', STR_PAD_LEFT);
                }

                $dpPayment = PayablePayment::create([
                    'payment_number' => $pmtNumber,
                    'supplier_id' => $purchase->supplier_id,
                    'user_id' => $userId,
                    'cash_shift_id' => $currentShift?->id,
                    'payment_date' => $purchaseDate,
                    'total_paid' => $dpAmount,
                    'payment_method' => $effectiveDpMethod,
                    'notes' => "Uang Muka (DP) saat pembelian PO #{$purchaseNumber}",
                ]);

                PayablePaymentAllocation::create([
                    'payable_payment_id' => $dpPayment->id,
                    'purchase_id' => $purchase->id,
                    'amount' => $dpAmount,
                ]);

                if ($effectiveDpMethod === 'cash') {
                    $this->cashService->recordTransaction(
                        cashShiftId: $currentShift?->id,
                        userId: $userId,
                        type: 'out',
                        category: 'purchase_dp',
                        amount: $dpAmount,
                        refType: Purchase::class,
                        refId: $purchase->id,
                        description: "DP Tunai Pembelian PO #{$purchaseNumber}"
                    );
                }
            }

            ActivityLogger::log(
                module: 'purchase',
                action: 'created',
                description: "Mencatat Pembelian PO #{$purchaseNumber} total Rp " . number_format((float) $grandTotal, 0, ',', '.') . ' (' . strtoupper($paymentMethod) . ')',
                subject: $purchase,
                newValues: [
                    'purchase_number' => $purchaseNumber,
                    'grand_total' => (float) $grandTotal,
                    'paid_amount' => (float) $paidAmount,
                    'payment_method' => $paymentMethod,
                ]
            );

            return $purchase->load(['details.product', 'supplier', 'user']);
        });
    }

    /**
     * Proses pengambilan barang oleh Tim Gudang dari Owner (mendukung bertahap / parsial).
     * Menambahkan stok ke produk toko/POS, memperbarui HPP produk, dan mencatat histori pengambilan.
     *
     * @throws Exception
     */
    public function receivePurchaseItems(Purchase $purchase, array $data, int $userId): PurchaseReceipt
    {
        return DB::transaction(function () use ($purchase, $data, $userId) {
            $lockedPurchase = Purchase::with('details.product')->where('id', $purchase->id)->lockForUpdate()->firstOrFail();

            $itemsInput = $data['items'] ?? [];
            $validItems = [];

            foreach ($itemsInput as $item) {
                $qtyReceived = (int) ($item['qty_received'] ?? 0);
                if ($qtyReceived <= 0) {
                    continue;
                }

                $detail = null;
                if (!empty($item['purchase_detail_id'])) {
                    $detail = $lockedPurchase->details->firstWhere('id', (int) $item['purchase_detail_id']);
                } elseif (!empty($item['product_id'])) {
                    $detail = $lockedPurchase->details->firstWhere('product_id', (int) $item['product_id']);
                }

                if (!$detail) {
                    throw new Exception('Item produk tidak ditemukan pada dokumen PO ini.');
                }

                $remaining = max(0, (int) $detail->qty - (int) $detail->received_qty);
                if ($qtyReceived > $remaining) {
                    $prodName = $detail->product?->name ?? 'Produk';
                    throw new Exception("Jumlah pengambilan untuk '{$prodName}' ({$qtyReceived}) melebihi sisa barang di Owner (maksimal: {$remaining}).");
                }

                $validItems[] = [
                    'detail' => $detail,
                    'qty_received' => $qtyReceived,
                    'notes' => $item['notes'] ?? null,
                ];
            }

            if (empty($validItems)) {
                throw new Exception('Masukkan jumlah pengambilan minimal 1 barang (lebih besar dari 0).');
            }

            $receiptNumber = $this->generateReceiptNumber();
            $receiptDate = !empty($data['receipt_date']) ? Carbon::parse($data['receipt_date']) : Carbon::now();
            $targetBranchId = !empty($data['branch_id'])
                ? (int) $data['branch_id']
                : BranchContext::operationalBranchId(User::find($userId));

            $receipt = PurchaseReceipt::create([
                'branch_id' => $targetBranchId,
                'receipt_number' => $receiptNumber,
                'purchase_id' => $lockedPurchase->id,
                'user_id' => $userId,
                'receipt_date' => $receiptDate,
                'notes' => $data['notes'] ?? null,
            ]);

            $branchLabel = $receipt->branch?->name ? " [{$receipt->branch->name}]" : '';

            foreach ($validItems as $vItem) {
                /** @var PurchaseDetail $detail */
                $detail = $vItem['detail'];
                $qtyReceived = $vItem['qty_received'];

                // Selesaikan atau kloning otomatis produk ke cabang tujuan pengambilan (Opsi 2: produk per cabang)
                $sourceProduct = Product::where('id', $detail->product_id)->lockForUpdate()->firstOrFail();
                $targetProduct = $targetBranchId
                    ? BranchProductResolver::findOrCloneForBranch($sourceProduct, $targetBranchId, (float) $detail->cost_price)
                    : $sourceProduct;

                $lockedTargetProduct = Product::where('id', $targetProduct->id)->lockForUpdate()->firstOrFail();

                PurchaseReceiptDetail::create([
                    'purchase_receipt_id' => $receipt->id,
                    'purchase_detail_id' => $detail->id,
                    'product_id' => $lockedTargetProduct->id,
                    'qty_received' => $qtyReceived,
                    'cost_price' => $detail->cost_price,
                    'notes' => $vItem['notes'],
                ]);

                // Update received_qty pada purchase_details
                $detail->received_qty = (int) $detail->received_qty + $qtyReceived;
                $detail->save();

                // Update HPP produk cabang tujuan sesuai harga beli pada PO
                if ((float) $detail->cost_price > 0) {
                    $lockedTargetProduct->cost_price = $detail->cost_price;
                    $lockedTargetProduct->save();
                }

                // Tambahkan stok masuk ke inventori cabang pengambil
                $this->stockService->recordMovement(
                    product: $lockedTargetProduct,
                    type: 'purchase',
                    qtyIn: $qtyReceived,
                    qtyOut: 0,
                    userId: $userId,
                    refType: PurchaseReceipt::class,
                    refId: $receipt->id,
                    notes: "Pengambilan Gudang{$branchLabel} #{$receiptNumber} (PO #{$lockedPurchase->purchase_number})"
                );
            }

            // Perbarui status pengambilan pada header PO
            $lockedPurchase->load('details');
            $totalOrdered = (int) $lockedPurchase->details->sum('qty');
            $totalReceived = (int) $lockedPurchase->details->sum('received_qty');

            if ($totalReceived >= $totalOrdered && $totalOrdered > 0) {
                $lockedPurchase->receive_status = 'received';
            } elseif ($totalReceived > 0) {
                $lockedPurchase->receive_status = 'partial';
            } else {
                $lockedPurchase->receive_status = 'pending';
            }
            $lockedPurchase->save();

            ActivityLogger::log(
                module: 'purchase',
                action: 'received',
                description: "Pengambilan gudang #{$receiptNumber} dari PO #{$lockedPurchase->purchase_number} (" . count($validItems) . ' item)',
                subject: $receipt,
                newValues: [
                    'receipt_number' => $receiptNumber,
                    'purchase_number' => $lockedPurchase->purchase_number,
                    'items_count' => count($validItems),
                ],
                branchId: $receipt->branch_id
            );

            return $receipt->load(['details.product.unit', 'purchase.supplier', 'user']);
        });
    }
}
