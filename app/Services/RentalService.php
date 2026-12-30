<?php

namespace App\Services;

use App\Models\CashShift;
use App\Models\Customer;
use App\Models\Product;
use App\Models\Rental;
use App\Models\RentalEquipmentLine;
use App\Models\RentalItem;
use App\Models\RentalMaterialLine;
use App\Models\RentalPackage;
use App\Models\Sale;
use App\Models\SaleDetail;
use App\Support\ActivityLogger;
use App\Support\BranchContext;
use Carbon\Carbon;
use Exception;
use Illuminate\Support\Facades\DB;

class RentalService
{
    public function __construct(
        protected StockService $stockService,
        protected CashService $cashService,
        protected SaleService $saleService,
        protected LoyaltyPointService $loyaltyPointService
    ) {}

    public function generateRentalNumber(): string
    {
        $date = Carbon::now()->format('Ymd');
        $count = Rental::whereDate('created_at', Carbon::today())->count() + 1;
        $number = "SEWA-{$date}-" . str_pad((string) $count, 4, '0', STR_PAD_LEFT);

        while (Rental::where('rental_number', $number)->exists()) {
            $count++;
            $number = "SEWA-{$date}-" . str_pad((string) $count, 4, '0', STR_PAD_LEFT);
        }

        return $number;
    }

    /**
     * Buat transaksi penyewaan baru (sewa alat saja atau sistem paket terkunci).
     * Hanya komponen BAHAN yang membuat record Sale (omset/stok/HPP penjualan produk).
     * Sewa alat & jasa pelayanan tercatat terpisah di modul penyewaan.
     * Arus kas tunai tetap dicatat ke Shift Kasir.
     *
     * @throws Exception
     */
    public function createRental(array $data, int $userId): Rental
    {
        return DB::transaction(function () use ($data, $userId) {
            $branchId = BranchContext::operationalBranchId();
            $currentShift = CashShift::where('user_id', $userId)
                ->where('status', 'open')
                ->when($branchId, fn ($q) => $q->where('branch_id', $branchId))
                ->latest()
                ->first();

            $type = ($data['type'] ?? 'equipment_only') === 'package' ? 'package' : 'equipment_only';
            $rentalDate = !empty($data['rental_date']) ? Carbon::parse($data['rental_date']) : Carbon::now();
            $dueDate = !empty($data['due_date']) ? Carbon::parse($data['due_date']) : $rentalDate->copy()->addDay();
            if ($dueDate->lt($rentalDate)) {
                $dueDate = $rentalDate->copy()->addDay();
            }
            $durationDays = max(1, (int) ($data['duration_days'] ?? max(1, $rentalDate->copy()->startOfDay()->diffInDays($dueDate->copy()->startOfDay()))));

            $customerId = !empty($data['customer_id']) ? (int) $data['customer_id'] : null;
            $customer = $customerId ? Customer::find($customerId) : null;
            $customerName = trim((string) ($customer?->name ?: ($data['customer_name'] ?? 'Pelanggan Umum')));
            $customerPhone = trim((string) ($data['customer_phone'] ?? ($customer?->phone ?? ''))) ?: null;
            $paymentMethod = in_array($data['payment_method'] ?? 'cash', ['cash', 'transfer', 'qris'], true)
                ? (string) $data['payment_method']
                : 'cash';

            $materialTotal = 0.0;
            $rentalFeeTotal = 0.0;
            $serviceFeeTotal = 0.0;
            $packageId = null;
            $packageName = null;
            $equipmentPayloads = [];
            $materialPayloads = [];

            if ($type === 'package') {
                if (empty($data['rental_package_id'])) {
                    throw new Exception('Pilih paket sewa yang tersedia.');
                }

                // Dikunci persis sesuai master paket di database (tidak percaya input harga/qty dari client)
                $package = RentalPackage::with(['materials.product.unit', 'items.item'])
                    ->lockForUpdate()
                    ->findOrFail((int) $data['rental_package_id']);

                if (!$package->is_active) {
                    throw new Exception("Paket '{$package->name}' sedang nonaktif.");
                }

                $packageId = $package->id;
                $packageName = $package->name;
                $materialTotal = round((float) $package->material_total, 2);
                $rentalFeeTotal = round((float) $package->rental_fee, 2);
                $serviceFeeTotal = round((float) $package->service_fee, 2);

                // Validasi ketersediaan alat grill
                foreach ($package->items as $pkgItem) {
                    $item = RentalItem::where('id', $pkgItem->rental_item_id)->lockForUpdate()->first();
                    if (!$item || !$item->is_active) {
                        throw new Exception("Alat grill pada paket '{$package->name}' tidak tersedia/nonaktif.");
                    }
                    if ($item->available_qty < $pkgItem->qty) {
                        throw new Exception("Stok alat '{$item->name}' tidak mencukupi. Tersedia: {$item->available_qty}, dibutuhkan: {$pkgItem->qty}.");
                    }
                    $equipmentPayloads[] = [
                        'item' => $item,
                        'qty' => (int) $pkgItem->qty,
                        'unit_rate' => (float) $item->daily_rate,
                        'subtotal' => round((float) $item->daily_rate * (int) $pkgItem->qty, 2),
                    ];
                }

                // Validasi stok bahan dari produk penjualan
                foreach ($package->materials as $pkgMat) {
                    $product = Product::with('unit')->where('id', $pkgMat->product_id)->lockForUpdate()->first();
                    if (!$product) {
                        throw new Exception("Produk bahan pada paket '{$package->name}' tidak ditemukan.");
                    }
                    $reqQty = (float) $pkgMat->qty;
                    if ((float) $product->stock < $reqQty) {
                        throw new Exception("Stok bahan '{$product->name}' tidak mencukupi. Sisa stok: {$product->stock}, dibutuhkan: {$reqQty}.");
                    }
                    $materialPayloads[] = [
                        'product' => $product,
                        'qty' => $reqQty,
                        'unit_price' => (float) $pkgMat->unit_price,
                        'subtotal' => round((float) $pkgMat->subtotal, 2),
                    ];
                }
            } else {
                // Mode Sewa Alat Saja
                $rawItems = array_values(array_filter(
                    $data['equipment'] ?? [],
                    fn ($row) => !empty($row['rental_item_id']) && (int) ($row['qty'] ?? 0) > 0
                ));

                if (empty($rawItems)) {
                    throw new Exception('Pilih minimal satu alat grill yang akan disewa.');
                }

                foreach ($rawItems as $row) {
                    $item = RentalItem::where('id', (int) $row['rental_item_id'])->lockForUpdate()->firstOrFail();
                    if (!$item->is_active) {
                        throw new Exception("Alat '{$item->name}' sedang nonaktif.");
                    }
                    $qty = max(1, (int) $row['qty']);
                    if ($item->available_qty < $qty) {
                        throw new Exception("Stok alat '{$item->name}' tidak mencukupi. Tersedia: {$item->available_qty}, dibutuhkan: {$qty}.");
                    }
                    $lineSubtotal = round((float) $item->daily_rate * $qty * $durationDays, 2);
                    $rentalFeeTotal += $lineSubtotal;
                    $equipmentPayloads[] = [
                        'item' => $item,
                        'qty' => $qty,
                        'unit_rate' => (float) $item->daily_rate,
                        'subtotal' => $lineSubtotal,
                    ];
                }
            }

            $subtotal = round($materialTotal + $rentalFeeTotal + $serviceFeeTotal, 2);
            $grandTotal = $subtotal;
            $depositAmount = max(0.0, round((float) ($data['deposit_amount'] ?? 0), 2));
            $paidInput = array_key_exists('paid_amount', $data) && $data['paid_amount'] !== null && $data['paid_amount'] !== ''
                ? (float) $data['paid_amount']
                : $grandTotal;
            $paidAmount = min($grandTotal, max(0.0, round($paidInput, 2)));
            $paymentStatus = $paidAmount >= $grandTotal ? 'paid' : ($paidAmount > 0 ? 'partial' : 'unpaid');

            $rentalNumber = $this->generateRentalNumber();

            // Buat record Sale TERPISAH khusus komponen BAHAN (alat & jasa TIDAK masuk ke penjualan!)
            $sale = null;
            if (!empty($materialPayloads) && $materialTotal > 0) {
                $invoiceNumber = $this->saleService->generateInvoiceNumber();
                $salePaid = min($materialTotal, $paidAmount);
                $salePaymentStatus = $salePaid >= $materialTotal ? 'paid' : ($salePaid > 0 ? 'partial' : 'unpaid');

                $sale = Sale::create([
                    'branch_id' => $branchId,
                    'invoice_number' => $invoiceNumber,
                    'user_id' => $userId,
                    'customer_id' => $customer?->id,
                    'cash_shift_id' => $currentShift?->id,
                    'transaction_date' => $rentalDate,
                    'subtotal' => $materialTotal,
                    'discount_type' => 'fixed',
                    'discount_value' => 0,
                    'discount_amount' => 0,
                    'voucher_discount' => 0,
                    'tax_percentage' => 0,
                    'tax_amount' => 0,
                    'shipping_cost' => 0,
                    'grand_total' => $materialTotal,
                    'paid_amount' => $salePaid,
                    'change_amount' => 0,
                    'payment_method' => $paymentMethod,
                    'payment_status' => $salePaymentStatus,
                    'status' => 'completed',
                    'notes' => "Bahan dari Paket Sewa Grill #{$rentalNumber} ({$packageName})",
                ]);

                foreach ($materialPayloads as $mp) {
                    /** @var Product $product */
                    $product = $mp['product'];
                    SaleDetail::create([
                        'sale_id' => $sale->id,
                        'product_id' => $product->id,
                        'product_name' => $product->name,
                        'cost_price' => (float) $product->cost_price,
                        'selling_price' => $mp['unit_price'],
                        'qty' => $mp['qty'],
                        'discount_amount' => 0,
                        'subtotal' => $mp['subtotal'],
                    ]);

                    $this->stockService->recordMovement(
                        product: $product,
                        type: 'sale',
                        qtyIn: 0,
                        qtyOut: $mp['qty'],
                        userId: $userId,
                        refType: Sale::class,
                        refId: $sale->id,
                        notes: "Bahan Paket Sewa Grill #{$rentalNumber} (Nota #{$invoiceNumber})"
                    );
                }

                // Berikan poin loyalitas hanya atas nominal/qty bahan (sebagai Sale)
                if ($customer) {
                    $this->loyaltyPointService->awardForSale($sale, $userId);
                }
            }

            $rental = Rental::create([
                'branch_id' => $branchId,
                'rental_number' => $rentalNumber,
                'type' => $type,
                'rental_package_id' => $packageId,
                'package_name' => $packageName,
                'customer_id' => $customer?->id,
                'customer_name' => $customerName,
                'customer_phone' => $customerPhone,
                'event_address' => !empty($data['event_address']) ? trim((string) $data['event_address']) : null,
                'sale_id' => $sale?->id,
                'cash_shift_id' => $currentShift?->id,
                'user_id' => $userId,
                'rental_date' => $rentalDate,
                'due_date' => $dueDate,
                'duration_days' => $durationDays,
                'material_total' => $materialTotal,
                'rental_fee_total' => $rentalFeeTotal,
                'service_fee_total' => $serviceFeeTotal,
                'subtotal' => $subtotal,
                'deposit_amount' => $depositAmount,
                'deposit_status' => $depositAmount > 0 ? 'held' : 'none',
                'late_fee' => 0,
                'damage_fee' => 0,
                'grand_total' => $grandTotal,
                'paid_amount' => $paidAmount,
                'payment_method' => $paymentMethod,
                'payment_status' => $paymentStatus,
                'status' => 'active',
                'notes' => !empty($data['notes']) ? trim((string) $data['notes']) : null,
            ]);

            // Simpan snapshot alat grill & pindahkan stok: available_qty -> rented_qty
            foreach ($equipmentPayloads as $ep) {
                /** @var RentalItem $item */
                $item = $ep['item'];
                RentalEquipmentLine::create([
                    'rental_id' => $rental->id,
                    'rental_item_id' => $item->id,
                    'item_name' => $item->name,
                    'qty' => $ep['qty'],
                    'unit_rate' => $ep['unit_rate'],
                    'subtotal' => $ep['subtotal'],
                ]);

                $item->available_qty = max(0, $item->available_qty - $ep['qty']);
                $item->rented_qty = $item->rented_qty + $ep['qty'];
                $item->save();
            }

            // Simpan snapshot bahan
            foreach ($materialPayloads as $mp) {
                /** @var Product $product */
                $product = $mp['product'];
                RentalMaterialLine::create([
                    'rental_id' => $rental->id,
                    'product_id' => $product->id,
                    'product_name' => $product->name,
                    'unit_name' => $product->unit?->short_name ?? $product->unit?->name ?? 'pcs',
                    'qty' => $mp['qty'],
                    'unit_price' => $mp['unit_price'],
                    'subtotal' => $mp['subtotal'],
                ]);
            }

            // Catat ke Arus Kas Shift Kasir jika dibayar tunai (tidak double counting dengan Sale!)
            if ($paymentMethod === 'cash') {
                if ($paidAmount > 0) {
                    $this->cashService->recordTransaction(
                        cashShiftId: $currentShift?->id,
                        userId: $userId,
                        type: 'in',
                        category: 'rental',
                        amount: $paidAmount,
                        refType: Rental::class,
                        refId: $rental->id,
                        description: "Pembayaran Sewa Grill #{$rentalNumber} ({$customerName})",
                        branchId: $branchId
                    );
                }

                if ($depositAmount > 0) {
                    $this->cashService->recordTransaction(
                        cashShiftId: $currentShift?->id,
                        userId: $userId,
                        type: 'in',
                        category: 'rental_deposit',
                        amount: $depositAmount,
                        refType: Rental::class,
                        refId: $rental->id,
                        description: "Deposit Jaminan Sewa Grill #{$rentalNumber} ({$customerName})",
                        branchId: $branchId
                    );
                }
            }

            ActivityLogger::log(
                module: 'sale',
                action: 'created',
                description: "Transaksi Sewa Grill #{$rentalNumber} ({$customerName}) total Rp " . number_format($grandTotal, 0, ',', '.') . " [Bahan: Rp " . number_format($materialTotal, 0, ',', '.') . ", Sewa: Rp " . number_format($rentalFeeTotal, 0, ',', '.') . ", Jasa: Rp " . number_format($serviceFeeTotal, 0, ',', '.') . "]",
                subject: $rental,
                branchId: $branchId
            );

            return $rental->load(['equipmentLines', 'materialLines', 'sale', 'customer', 'user']);
        });
    }

    /**
     * Proses pengembalian alat grill beserta pengecekan kondisi, denda, pelunasan sisa, dan pengembalian deposit.
     *
     * @throws Exception
     */
    public function processReturn(Rental $rental, array $data, int $userId): Rental
    {
        return DB::transaction(function () use ($rental, $data, $userId) {
            $lockedRental = Rental::with('equipmentLines')->where('id', $rental->id)->lockForUpdate()->firstOrFail();

            if ($lockedRental->status !== 'active') {
                throw new Exception("Transaksi sewa #{$lockedRental->rental_number} sudah tidak aktif ({$lockedRental->status}).");
            }

            $branchId = $lockedRental->branch_id ?? BranchContext::operationalBranchId();
            $currentShift = CashShift::where('user_id', $userId)
                ->where('status', 'open')
                ->when($branchId, fn ($q) => $q->where('branch_id', $branchId))
                ->latest()
                ->first();

            $lineInputs = $data['lines'] ?? [];
            foreach ($lockedRental->equipmentLines as $line) {
                $input = $lineInputs[$line->id] ?? [];
                $goodQty = max(0, (int) ($input['good_qty'] ?? $line->qty));
                $damagedQty = max(0, (int) ($input['damaged_qty'] ?? 0));
                $lostQty = max(0, (int) ($input['lost_qty'] ?? 0));

                if (($goodQty + $damagedQty + $lostQty) !== (int) $line->qty) {
                    throw new Exception("Jumlah kembali alat '{$line->item_name}' harus tepat {$line->qty} (Baik + Rusak + Hilang = {$line->qty}).");
                }

                $line->update([
                    'returned_good_qty' => $goodQty,
                    'returned_damaged_qty' => $damagedQty,
                    'returned_lost_qty' => $lostQty,
                    'condition_notes' => !empty($input['condition_notes']) ? trim((string) $input['condition_notes']) : null,
                ]);

                if ($line->rental_item_id) {
                    $item = RentalItem::where('id', $line->rental_item_id)->lockForUpdate()->first();
                    if ($item) {
                        $item->rented_qty = max(0, $item->rented_qty - $line->qty);
                        $item->available_qty += $goodQty;
                        $item->damaged_qty += $damagedQty;
                        $item->total_qty = max(0, $item->total_qty - $lostQty);
                        $item->save();
                    }
                }
            }

            $lateFee = max(0.0, round((float) ($data['late_fee'] ?? 0), 2));
            $damageFee = max(0.0, round((float) ($data['damage_fee'] ?? 0), 2));
            $newGrandTotal = round((float) $lockedRental->subtotal + $lateFee + $damageFee, 2);

            $returnPaymentMethod = in_array($data['payment_method'] ?? 'cash', ['cash', 'transfer', 'qris'], true)
                ? (string) $data['payment_method']
                : 'cash';

            $extraPayment = max(0.0, round((float) ($data['extra_payment'] ?? 0), 2));
            $maxRemaining = max(0.0, $newGrandTotal - (float) $lockedRental->paid_amount);
            $actualExtraPayment = min($maxRemaining, $extraPayment);
            $newPaidAmount = round((float) $lockedRental->paid_amount + $actualExtraPayment, 2);
            $newPaymentStatus = $newPaidAmount >= $newGrandTotal ? 'paid' : ($newPaidAmount > 0 ? 'partial' : 'unpaid');

            $depositStatus = $lockedRental->deposit_status;
            $depositAction = $data['deposit_action'] ?? 'return';
            if ((float) $lockedRental->deposit_amount > 0 && $lockedRental->deposit_status === 'held') {
                if ($depositAction === 'forfeit') {
                    $depositStatus = 'forfeited';
                } else {
                    $depositStatus = 'returned';
                    if ($returnPaymentMethod === 'cash') {
                        $this->cashService->recordTransaction(
                            cashShiftId: $currentShift?->id,
                            userId: $userId,
                            type: 'out',
                            category: 'rental_deposit_refund',
                            amount: (float) $lockedRental->deposit_amount,
                            refType: Rental::class,
                            refId: $lockedRental->id,
                            description: "Pengembalian Deposit Sewa Grill #{$lockedRental->rental_number} ({$lockedRental->customer_name})",
                            branchId: $branchId
                        );
                    }
                }
            }

            if ($actualExtraPayment > 0 && $returnPaymentMethod === 'cash') {
                $this->cashService->recordTransaction(
                    cashShiftId: $currentShift?->id,
                    userId: $userId,
                    type: 'in',
                    category: 'rental_settlement',
                    amount: $actualExtraPayment,
                    refType: Rental::class,
                    refId: $lockedRental->id,
                    description: "Pelunasan / Denda Kembali Sewa Grill #{$lockedRental->rental_number} ({$lockedRental->customer_name})",
                    branchId: $branchId
                );
            }

            $lockedRental->update([
                'late_fee' => $lateFee,
                'damage_fee' => $damageFee,
                'grand_total' => $newGrandTotal,
                'paid_amount' => $newPaidAmount,
                'payment_status' => $newPaymentStatus,
                'deposit_status' => $depositStatus,
                'status' => 'returned',
                'returned_at' => Carbon::now(),
                'return_notes' => !empty($data['return_notes']) ? trim((string) $data['return_notes']) : null,
            ]);

            ActivityLogger::log(
                module: 'sale',
                action: 'updated',
                description: "Pengembalian alat Sewa Grill #{$lockedRental->rental_number} selesai (Denda telat: Rp " . number_format($lateFee, 0, ',', '.') . ", Denda rusak/hilang: Rp " . number_format($damageFee, 0, ',', '.') . ")",
                subject: $lockedRental,
                branchId: $branchId
            );

            return $lockedRental->fresh(['equipmentLines', 'materialLines', 'sale', 'customer', 'user']);
        });
    }

    /**
     * Batalkan transaksi sewa aktif: kembalikan alat ke tersedia, kembalikan stok bahan, batalkan nota Sale terkait.
     *
     * @throws Exception
     */
    public function cancelRental(Rental $rental, int $userId): Rental
    {
        return DB::transaction(function () use ($rental, $userId) {
            $lockedRental = Rental::with(['equipmentLines', 'materialLines', 'sale'])
                ->where('id', $rental->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($lockedRental->status !== 'active') {
                throw new Exception('Hanya transaksi sewa berstatus aktif yang dapat dibatalkan.');
            }

            $branchId = $lockedRental->branch_id ?? BranchContext::operationalBranchId();
            $currentShift = CashShift::where('user_id', $userId)
                ->where('status', 'open')
                ->when($branchId, fn ($q) => $q->where('branch_id', $branchId))
                ->latest()
                ->first();

            foreach ($lockedRental->equipmentLines as $line) {
                if ($line->rental_item_id) {
                    $item = RentalItem::where('id', $line->rental_item_id)->lockForUpdate()->first();
                    if ($item) {
                        $item->rented_qty = max(0, $item->rented_qty - $line->qty);
                        $item->available_qty += $line->qty;
                        $item->save();
                    }
                }
            }

            foreach ($lockedRental->materialLines as $mat) {
                if ($mat->product_id && (float) $mat->qty > 0) {
                    $this->stockService->recordMovement(
                        product: (int) $mat->product_id,
                        type: 'adjustment',
                        qtyIn: (float) $mat->qty,
                        qtyOut: 0,
                        userId: $userId,
                        refType: Rental::class,
                        refId: $lockedRental->id,
                        notes: "Pembatalan Sewa Grill #{$lockedRental->rental_number} (pengembalian stok bahan)"
                    );
                }
            }

            if ($lockedRental->sale) {
                $lockedRental->sale->update(['status' => 'canceled']);
            }

            if ($lockedRental->payment_method === 'cash') {
                $cashRefund = (float) $lockedRental->paid_amount + ($lockedRental->deposit_status === 'held' ? (float) $lockedRental->deposit_amount : 0.0);
                if ($cashRefund > 0) {
                    $this->cashService->recordTransaction(
                        cashShiftId: $currentShift?->id,
                        userId: $userId,
                        type: 'out',
                        category: 'refund',
                        amount: $cashRefund,
                        refType: Rental::class,
                        refId: $lockedRental->id,
                        description: "Refund Pembatalan Sewa Grill #{$lockedRental->rental_number}",
                        branchId: $branchId
                    );
                }
            }

            $lockedRental->update([
                'status' => 'cancelled',
                'deposit_status' => $lockedRental->deposit_status === 'held' ? 'returned' : $lockedRental->deposit_status,
            ]);

            ActivityLogger::log(
                module: 'sale',
                action: 'deleted',
                description: "Membatalkan transaksi Sewa Grill #{$lockedRental->rental_number}",
                subject: $lockedRental,
                branchId: $branchId
            );

            return $lockedRental;
        });
    }
}
