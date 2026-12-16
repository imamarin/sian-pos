<?php

namespace App\Services;

use App\Models\CashShift;
use App\Models\Customer;
use App\Models\Product;
use App\Models\ReceivablePayment;
use App\Models\ReceivablePaymentAllocation;
use App\Models\Sale;
use App\Models\SaleDetail;
use App\Models\SalePayment;
use App\Models\Setting;
use App\Models\User;
use App\Support\ActivityLogger;
use App\Support\BranchContext;
use Carbon\Carbon;
use Exception;
use Illuminate\Support\Facades\DB;

class SaleService
{
    public function __construct(
        protected StockService $stockService,
        protected CashService $cashService,
        protected VoucherService $voucherService
    ) {}

    /**
     * Generate sequential invoice number like INV-20261013-0001.
     */
    public function generateInvoiceNumber(): string
    {
        $prefix = Setting::get('invoice_prefix', 'INV');
        $date = Carbon::now()->format('Ymd');
        $count = Sale::whereDate('created_at', Carbon::today())->count() + 1;
        $formattedCount = str_pad((string) $count, 4, '0', STR_PAD_LEFT);

        $number = "{$prefix}-{$date}-{$formattedCount}";

        // Ensure unique
        while (Sale::where('invoice_number', $number)->exists()) {
            $count++;
            $formattedCount = str_pad((string) $count, 4, '0', STR_PAD_LEFT);
            $number = "{$prefix}-{$date}-{$formattedCount}";
        }

        return $number;
    }

    /**
     * Process POS sale checkout atomically inside DB transaction.
     *
     * @throws Exception
     */
    public function processCheckout(array $data, int $userId): Sale
    {
        return DB::transaction(function () use ($data, $userId) {
            $items = $data['items'] ?? [];
            if (empty($items)) {
                throw new Exception('Keranjang belanja kosong. Silakan pilih minimal 1 produk.');
            }

            // Find open shift if any
            $currentShift = CashShift::where('user_id', $userId)->where('status', 'open')->first();

            $invoiceNumber = $this->generateInvoiceNumber();
            $transactionDate = Carbon::now();

            $subtotal = 0;
            $itemsToProcess = [];

            $customerId = !empty($data['customer_id']) ? (int) $data['customer_id'] : null;
            $customer = $customerId ? Customer::find($customerId) : null;
            $customerLevel = $customer?->member_level;

            // Calculate and validate stock first
            foreach ($items as $item) {
                $productId = $item['product_id'];
                $qty = (float) ($item['qty'] ?? 1);
                $itemDiscount = (float) ($item['discount'] ?? 0);

                if ($qty <= 0) {
                    throw new Exception("Jumlah kuantitas untuk produk tidak valid.");
                }

                $product = Product::where('id', $productId)->lockForUpdate()->firstOrFail();

                if ((float) $product->stock < $qty) {
                    $stockFormatted = rtrim(rtrim(number_format((float) $product->stock, 3, ',', '.'), '0'), ',');
                    $qtyFormatted = rtrim(rtrim(number_format($qty, 3, ',', '.'), '0'), ',');
                    throw new Exception("Stok untuk '{$product->name}' tidak mencukupi (sisa: {$stockFormatted}, diminta: {$qtyFormatted}).");
                }

                // Support custom selling price or fallback to member tier price / default product price
                $defaultPrice = $product->getPriceForLevel($customerLevel);
                $sellingPrice = isset($item['selling_price']) && is_numeric($item['selling_price']) && (float) $item['selling_price'] >= 0
                    ? (float) $item['selling_price']
                    : $defaultPrice;

                // Support custom line subtotal if provided (e.g., buying by nominal Rupiah)
                if (isset($item['subtotal']) && is_numeric($item['subtotal']) && (float) $item['subtotal'] >= 0) {
                    $lineSubtotal = (float) $item['subtotal'];
                } else {
                    $lineSubtotal = round(($sellingPrice * $qty) - $itemDiscount, 2);
                }

                if ($lineSubtotal < 0) {
                    $lineSubtotal = 0;
                }

                $subtotal += $lineSubtotal;

                $itemsToProcess[] = [
                    'product' => $product,
                    'qty' => $qty,
                    'selling_price' => $sellingPrice,
                    'cost_price' => (float) $product->cost_price,
                    'discount_amount' => $itemDiscount,
                    'subtotal' => $lineSubtotal,
                ];
            }

            // Overall discounts
            $discountType = $data['discount_type'] ?? 'fixed';
            $discountValue = (float) ($data['discount_value'] ?? 0);
            $discountAmount = 0;

            if ($discountType === 'percentage') {
                $discountAmount = ($subtotal * $discountValue) / 100;
            } else {
                $discountAmount = $discountValue;
            }

            if ($discountAmount > $subtotal) {
                $discountAmount = $subtotal;
            }

            // Tentukan cabang transaksi (dari produk pertama / shift aktif / cabang operasional user)
            $saleBranchId = $data['branch_id']
                ?? $itemsToProcess[0]['product']->branch_id
                ?? $currentShift?->branch_id
                ?? BranchContext::operationalBranchId(User::find($userId));

            // Validasi & hitung potongan Voucher (boleh digabung dengan diskon produk & diskon manual nota)
            $appliedVoucher = null;
            $voucherId = null;
            $voucherCode = null;
            $voucherDiscount = 0.0;

            if (!empty($data['voucher_code'])) {
                $voucherResult = $this->voucherService->validateAndCalculate(
                    code: (string) $data['voucher_code'],
                    cartItems: $itemsToProcess,
                    customer: $customer,
                    branchId: $saleBranchId,
                    manualDiscount: (float) $discountAmount,
                    allowFreeItemSuggestion: false
                );
                $appliedVoucher = $voucherResult['voucher'];
                $voucherId = $appliedVoucher->id;
                $voucherCode = $appliedVoucher->code;
                $voucherDiscount = (float) $voucherResult['discount_amount'];
            }

            $afterDiscount = max(0.0, $subtotal - $discountAmount - $voucherDiscount);

            // Taxes
            $taxPercentage = (float) ($data['tax_percentage'] ?? Setting::get('tax_percentage', 0));
            $taxAmount = ($afterDiscount * $taxPercentage) / 100;

            // Shipping Cost (Ongkos Kirim) - recorded separately from product sales
            $rawShipping = $data['shipping_cost'] ?? 0;
            $shippingCost = (float) str_replace(['Rp', 'rp', ' ', '.'], '', (string) $rawShipping);
            if ($shippingCost < 0) {
                $shippingCost = 0.0;
            }

            $grandTotal = round($afterDiscount + $taxAmount + $shippingCost);
            $paymentMethod = $data['payment_method'] ?? 'cash';
            $paidAmount = isset($data['paid_amount']) ? (float) $data['paid_amount'] : $grandTotal;
            $customerId = !empty($data['customer_id']) ? (int) $data['customer_id'] : null;
            $dpPaymentMethod = null;
            $normalizedSplits = [];
            $nonCashChangeFromSplit = 0.0;

            if ($paymentMethod === 'split') {
                $rawSplits = $data['split_payments'] ?? [];
                foreach ($rawSplits as $spRow) {
                    $spAmount = (float) ($spRow['amount'] ?? 0);
                    $spMethod = strtolower((string) ($spRow['method'] ?? 'cash'));
                    if ($spAmount > 0 && in_array($spMethod, ['cash', 'transfer', 'qris', 'debit', 'credit'], true)) {
                        $normalizedSplits[] = [
                            'method' => $spMethod,
                            'tendered_amount' => $spAmount,
                            'amount' => $spAmount,
                            'note' => $spRow['note'] ?? null,
                        ];
                    }
                }

                if (empty($normalizedSplits)) {
                    throw new Exception('Rincian pembayaran campuran (Split Payment) wajib diisi minimal 1 metode dengan nominal > 0.');
                }

                $totalSplitPaid = (float) collect($normalizedSplits)->sum('tendered_amount');
                if ($totalSplitPaid < $grandTotal) {
                    throw new Exception('Total pembayaran campuran (Rp ' . number_format($totalSplitPaid, 0, ',', '.') . ') kurang dari grand total (Rp ' . number_format($grandTotal, 0, ',', '.') . ').');
                }

                $paidAmount = $totalSplitPaid;
                $changeAmount = max(0.0, $totalSplitPaid - $grandTotal);
                $paymentStatus = 'paid';

                // Kurangi kembalian dari porsi tunai terlebih dahulu agar jumlah bersih = grand_total
                $remainingChange = $changeAmount;
                foreach ($normalizedSplits as &$sp) {
                    if ($sp['method'] === 'cash' && $remainingChange > 0) {
                        $deduct = min($sp['amount'], $remainingChange);
                        $sp['amount'] -= $deduct;
                        $remainingChange -= $deduct;
                    }
                }
                unset($sp);

                $nonCashChangeFromSplit = $remainingChange;

                if ($remainingChange > 0) {
                    foreach ($normalizedSplits as &$sp) {
                        if ($remainingChange > 0 && $sp['amount'] > 0) {
                            $deduct = min($sp['amount'], $remainingChange);
                            $sp['amount'] -= $deduct;
                            $remainingChange -= $deduct;
                        }
                    }
                    unset($sp);
                }
            } elseif ($paymentMethod === 'debt') {
                if (!$customerId) {
                    throw new Exception('Transaksi hutang/tempo wajib memilih pelanggan terdaftar (tidak boleh Pelanggan Umum).');
                }
                if ($paidAmount < 0) {
                    $paidAmount = 0;
                }
                if ($paidAmount <= 0) {
                    $paymentStatus = 'unpaid';
                    $changeAmount = 0;
                } elseif ($paidAmount < $grandTotal) {
                    $paymentStatus = 'partial';
                    $changeAmount = 0;
                    $dpPaymentMethod = $data['dp_payment_method'] ?? 'cash';
                } else {
                    $paymentStatus = 'paid';
                    $changeAmount = $paidAmount - $grandTotal;
                    $paidAmount = $grandTotal;
                    $dpPaymentMethod = $data['dp_payment_method'] ?? 'cash';
                }
            } else {
                if ($paymentMethod === 'cash' && $paidAmount < $grandTotal) {
                    throw new Exception("Jumlah pembayaran tunai (Rp " . number_format($paidAmount, 0, ',', '.') . ") kurang dari grand total (Rp " . number_format($grandTotal, 0, ',', '.') . ").");
                }
                $paymentStatus = 'paid';
                $changeAmount = max(0, $paidAmount - $grandTotal);
            }

            // Create Sale Header
            $sale = Sale::create([
                'branch_id' => $saleBranchId,
                'invoice_number' => $invoiceNumber,
                'user_id' => $userId,
                'customer_id' => $customerId,
                'cash_shift_id' => $currentShift?->id,
                'transaction_date' => $transactionDate,
                'subtotal' => $subtotal,
                'discount_type' => $discountType,
                'discount_value' => $discountValue,
                'discount_amount' => $discountAmount,
                'voucher_id' => $voucherId,
                'voucher_code' => $voucherCode,
                'voucher_discount' => $voucherDiscount,
                'tax_percentage' => $taxPercentage,
                'tax_amount' => $taxAmount,
                'shipping_cost' => $shippingCost,
                'grand_total' => $grandTotal,
                'paid_amount' => $paidAmount,
                'change_amount' => $changeAmount,
                'payment_method' => $paymentMethod,
                'dp_payment_method' => $dpPaymentMethod,
                'payment_status' => $paymentStatus,
                'due_date' => !empty($data['due_date']) ? Carbon::parse($data['due_date']) : null,
                'status' => 'completed',
                'notes' => $data['notes'] ?? null,
            ]);

            if ($appliedVoucher) {
                $this->voucherService->recordUsage($appliedVoucher, $sale, $voucherDiscount, $userId);
            }

            // Save details & deduct stock
            foreach ($itemsToProcess as $pItem) {
                SaleDetail::create([
                    'sale_id' => $sale->id,
                    'product_id' => $pItem['product']->id,
                    'product_name' => $pItem['product']->name,
                    'cost_price' => $pItem['cost_price'],
                    'selling_price' => $pItem['selling_price'],
                    'qty' => $pItem['qty'],
                    'discount_amount' => $pItem['discount_amount'],
                    'subtotal' => $pItem['subtotal'],
                ]);

                // Record stock movement (out)
                $this->stockService->recordMovement(
                    product: $pItem['product'],
                    type: 'sale',
                    qtyIn: 0,
                    qtyOut: $pItem['qty'],
                    userId: $userId,
                    refType: Sale::class,
                    refId: $sale->id,
                    notes: "Penjualan Nota #{$invoiceNumber}"
                );
            }

            // Record cash in if cash payment, split payment, or DP on debt
            if ($paymentMethod === 'split') {
                foreach ($normalizedSplits as $sp) {
                    if ($sp['amount'] > 0 || $sp['tendered_amount'] > 0) {
                        SalePayment::create([
                            'sale_id' => $sale->id,
                            'payment_method' => $sp['method'],
                            'amount' => $sp['amount'],
                            'tendered_amount' => $sp['tendered_amount'],
                            'reference_note' => $sp['note'],
                        ]);
                    }
                }

                $netCashFromSplit = (float) collect($normalizedSplits)->where('method', 'cash')->sum('amount');
                if ($netCashFromSplit > 0) {
                    $this->cashService->recordTransaction(
                        cashShiftId: $currentShift?->id,
                        userId: $userId,
                        type: 'in',
                        category: 'sale',
                        amount: $netCashFromSplit,
                        refType: Sale::class,
                        refId: $sale->id,
                        description: "Penjualan POS Split (Porsi Tunai) #{$invoiceNumber}",
                        branchId: $saleBranchId
                    );
                }

                // Jika kembalian melebihi porsi tunai (berasal dari kelebihan bayar non-tunai/QRIS), catat pengeluaran kas laci
                if ($nonCashChangeFromSplit > 0) {
                    $this->cashService->recordTransaction(
                        cashShiftId: $currentShift?->id,
                        userId: $userId,
                        type: 'out',
                        category: 'change',
                        amount: $nonCashChangeFromSplit,
                        refType: Sale::class,
                        refId: $sale->id,
                        description: "Kembalian Tunai dari Pembayaran Split Non-Tunai #{$invoiceNumber}",
                        branchId: $saleBranchId
                    );
                }
            } elseif ($paymentMethod === 'cash') {
                $netCashReceived = $grandTotal; // Cash effectively retained
                $this->cashService->recordTransaction(
                    cashShiftId: $currentShift?->id,
                    userId: $userId,
                    type: 'in',
                    category: 'sale',
                    amount: $netCashReceived,
                    refType: Sale::class,
                    refId: $sale->id,
                    description: "Penjualan POS Tunai #{$invoiceNumber}",
                    branchId: $saleBranchId
                );
            } elseif ($paymentMethod === 'debt' && $paidAmount > 0) {
                $dpAmount = min($paidAmount, $grandTotal);
                $effectiveDpMethod = $dpPaymentMethod ?? 'cash';

                // Record DP as initial ReceivablePayment & Allocation so payment history is complete
                $dateStr = Carbon::now()->format('Ymd');
                $pmtCount = ReceivablePayment::whereDate('created_at', Carbon::today())->count() + 1;
                $pmtNumber = 'RCV-' . $dateStr . '-' . str_pad((string) $pmtCount, 4, '0', STR_PAD_LEFT);
                while (ReceivablePayment::where('payment_number', $pmtNumber)->exists()) {
                    $pmtCount++;
                    $pmtNumber = 'RCV-' . $dateStr . '-' . str_pad((string) $pmtCount, 4, '0', STR_PAD_LEFT);
                }

                $dpPayment = ReceivablePayment::create([
                    'branch_id' => $saleBranchId,
                    'payment_number' => $pmtNumber,
                    'customer_id' => $customerId,
                    'user_id' => $userId,
                    'cash_shift_id' => $currentShift?->id,
                    'payment_date' => $transactionDate,
                    'total_paid' => $dpAmount,
                    'payment_method' => $effectiveDpMethod,
                    'notes' => "Uang Muka (DP) saat transaksi Nota #{$invoiceNumber}",
                ]);

                ReceivablePaymentAllocation::create([
                    'receivable_payment_id' => $dpPayment->id,
                    'sale_id' => $sale->id,
                    'amount' => $dpAmount,
                ]);

                // Only record physical cash drawer transaction if DP was paid in cash
                if ($effectiveDpMethod === 'cash') {
                    $this->cashService->recordTransaction(
                        cashShiftId: $currentShift?->id,
                        userId: $userId,
                        type: 'in',
                        category: 'receivable_dp',
                        amount: $dpAmount,
                        refType: Sale::class,
                        refId: $sale->id,
                        description: "DP Tunai Penjualan Tempo #{$invoiceNumber}",
                        branchId: $saleBranchId
                    );
                } elseif ($changeAmount > 0) {
                    $this->cashService->recordTransaction(
                        cashShiftId: $currentShift?->id,
                        userId: $userId,
                        type: 'out',
                        category: 'change',
                        amount: $changeAmount,
                        refType: Sale::class,
                        refId: $sale->id,
                        description: 'Kembalian Tunai dari DP ' . strtoupper($effectiveDpMethod) . " #{$invoiceNumber}",
                        branchId: $saleBranchId
                    );
                }
            } elseif (!in_array($paymentMethod, ['cash', 'debt', 'split']) && $changeAmount > 0) {
                // Pembayaran non-tunai (QRIS/Transfer/Debit/Kredit) dengan uang dibayar lebih besar dari tagihan:
                // Kembalian diambil dari laci kas tunai, sehingga otomatis mengurangi kas laci.
                $this->cashService->recordTransaction(
                    cashShiftId: $currentShift?->id,
                    userId: $userId,
                    type: 'out',
                    category: 'change',
                    amount: $changeAmount,
                    refType: Sale::class,
                    refId: $sale->id,
                    description: 'Kembalian Tunai dari Pembayaran ' . strtoupper($paymentMethod) . " #{$invoiceNumber}",
                    branchId: $saleBranchId
                );
            }

            // Jika ada Ongkos Kirim (shipping_cost > 0) dan dibayar tunai dari laci kasir ke kurir
            $shippingPaidFromDrawer = array_key_exists('shipping_paid_from_drawer', $data)
                ? (bool) $data['shipping_paid_from_drawer']
                : true;

            if ($shippingCost > 0 && $shippingPaidFromDrawer) {
                $this->cashService->recordTransaction(
                    cashShiftId: $currentShift?->id,
                    userId: $userId,
                    type: 'out',
                    category: 'shipping',
                    amount: $shippingCost,
                    refType: Sale::class,
                    refId: $sale->id,
                    description: "Bayar Ongkir/Kurir dari Laci Kasir (Nota #{$invoiceNumber})",
                    branchId: $saleBranchId
                );
            }

            // Reward Customer Points (e.g. 1 point for every 10.000 spent)
            if ($customerId) {
                $customer = Customer::find($customerId);
                if ($customer) {
                    $earnedPoints = (int) floor($grandTotal / 10000);
                    if ($earnedPoints > 0) {
                        $customer->increment('points', $earnedPoints);
                    }
                }
            }

            $extraParts = [];
            if ($discountAmount > 0) {
                $extraParts[] = 'Diskon Rp ' . number_format((float) $discountAmount, 0, ',', '.');
            }
            if ($voucherDiscount > 0) {
                $extraParts[] = "Voucher {$voucherCode} -Rp " . number_format((float) $voucherDiscount, 0, ',', '.');
            }
            $extraStr = !empty($extraParts) ? ' [' . implode(', ', $extraParts) . ']' : '';

            ActivityLogger::log(
                module: 'sale',
                action: 'checkout',
                description: "Transaksi POS #{$invoiceNumber} sebesar Rp " . number_format((float) $grandTotal, 0, ',', '.') . ' (' . strtoupper($paymentMethod) . "){$extraStr}",
                subject: $sale,
                newValues: [
                    'invoice_number' => $invoiceNumber,
                    'grand_total' => (float) $grandTotal,
                    'payment_method' => $paymentMethod,
                    'discount_amount' => (float) $discountAmount,
                    'voucher_code' => $voucherCode,
                    'voucher_discount' => (float) $voucherDiscount,
                ],
                branchId: $saleBranchId
            );

            return $sale->load(['details.product', 'customer', 'user', 'payments']);
        });
    }
}
