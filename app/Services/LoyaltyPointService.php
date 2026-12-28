<?php

namespace App\Services;

use App\Models\Customer;
use App\Models\CustomerPointHistory;
use App\Models\PointRedemption;
use App\Models\PointReward;
use App\Models\Sale;
use App\Models\SaleReturn;
use App\Models\Setting;
use App\Support\ActivityLogger;
use App\Support\BranchContext;
use Carbon\Carbon;
use Exception;
use Illuminate\Support\Facades\DB;

class LoyaltyPointService
{
    public const MODE_AMOUNT = 'amount';
    public const MODE_QTY = 'qty';
    public const MODE_COMBINED = 'combined';

    public const BASIS_GRAND_TOTAL = 'grand_total';
    public const BASIS_PRODUCT_NET_SALES = 'product_net_sales';

    public function __construct(
        protected StockService $stockService
    ) {}

    /**
     * Ambil konfigurasi pengaturan poin loyalitas dari tabel settings.
     *
     * @return array{
     *     enabled: bool,
     *     mode: string,
     *     amount_basis: string,
     *     amount_step: float,
     *     amount_points: int,
     *     qty_step: float,
     *     qty_points: int,
     *     min_purchase: float,
     * }
     */
    public function getConfig(): array
    {
        $mode = (string) Setting::get('loyalty_points_mode', self::MODE_AMOUNT);
        if (!in_array($mode, [self::MODE_AMOUNT, self::MODE_QTY, self::MODE_COMBINED], true)) {
            $mode = self::MODE_AMOUNT;
        }

        $amountBasis = (string) Setting::get('loyalty_amount_basis', self::BASIS_GRAND_TOTAL);
        if (!in_array($amountBasis, [self::BASIS_GRAND_TOTAL, self::BASIS_PRODUCT_NET_SALES], true)) {
            $amountBasis = self::BASIS_GRAND_TOTAL;
        }

        return [
            'enabled' => filter_var(Setting::get('loyalty_points_enabled', '1'), FILTER_VALIDATE_BOOLEAN),
            'mode' => $mode,
            'amount_basis' => $amountBasis,
            'amount_step' => max(1.0, (float) Setting::get('loyalty_amount_step', '10000')),
            'amount_points' => max(0, (int) Setting::get('loyalty_amount_points', '1')),
            'qty_step' => max(0.001, (float) Setting::get('loyalty_qty_step', '1')),
            'qty_points' => max(0, (int) Setting::get('loyalty_qty_points', '1')),
            'min_purchase' => max(0.0, (float) Setting::get('loyalty_min_purchase', '0')),
        ];
    }

    /**
     * Simpan konfigurasi pengaturan poin loyalitas.
     */
    public function saveConfig(array $data): void
    {
        $enabled = !empty($data['enabled']) ? '1' : '0';
        $mode = in_array($data['mode'] ?? '', [self::MODE_AMOUNT, self::MODE_QTY, self::MODE_COMBINED], true)
            ? (string) $data['mode']
            : self::MODE_AMOUNT;
        $amountBasis = in_array($data['amount_basis'] ?? '', [self::BASIS_GRAND_TOTAL, self::BASIS_PRODUCT_NET_SALES], true)
            ? (string) $data['amount_basis']
            : self::BASIS_GRAND_TOTAL;

        Setting::set('loyalty_points_enabled', $enabled, 'loyalty', 'Aktifkan Poin Loyalitas Pelanggan');
        Setting::set('loyalty_points_mode', $mode, 'loyalty', 'Mode Perhitungan Poin Loyalitas');
        Setting::set('loyalty_amount_basis', $amountBasis, 'loyalty', 'Dasar Nominal Perhitungan Poin');
        Setting::set('loyalty_amount_step', (string) max(1, (float) ($data['amount_step'] ?? 10000)), 'loyalty', 'Kelipatan Nominal Pembelian (Rp)');
        Setting::set('loyalty_amount_points', (string) max(0, (int) ($data['amount_points'] ?? 1)), 'loyalty', 'Poin per Kelipatan Nominal');
        Setting::set('loyalty_qty_step', (string) max(0.001, (float) ($data['qty_step'] ?? 1)), 'loyalty', 'Kelipatan Jumlah Qty Barang');
        Setting::set('loyalty_qty_points', (string) max(0, (int) ($data['qty_points'] ?? 1)), 'loyalty', 'Poin per Kelipatan Qty Barang');
        Setting::set('loyalty_min_purchase', (string) max(0, (float) ($data['min_purchase'] ?? 0)), 'loyalty', 'Minimal Belanja untuk Mendapat Poin');
    }

    /**
     * Hitung poin yang diperoleh berdasarkan nominal & total qty barang.
     *
     * @return array{total: int, from_amount: int, from_qty: int, mode: string}
     */
    public function calculatePoints(float $amount, float $totalQty, ?array $config = null): array
    {
        $cfg = $config ?? $this->getConfig();
        $mode = $cfg['mode'];

        if (!$cfg['enabled']) {
            return ['total' => 0, 'from_amount' => 0, 'from_qty' => 0, 'mode' => $mode];
        }

        if ($cfg['min_purchase'] > 0 && $amount < $cfg['min_purchase']) {
            return ['total' => 0, 'from_amount' => 0, 'from_qty' => 0, 'mode' => $mode];
        }

        $fromAmount = 0;
        $fromQty = 0;

        if ($mode === self::MODE_AMOUNT || $mode === self::MODE_COMBINED) {
            if ($cfg['amount_step'] > 0 && $cfg['amount_points'] > 0 && $amount > 0) {
                $fromAmount = (int) floor($amount / $cfg['amount_step']) * $cfg['amount_points'];
            }
        }

        if ($mode === self::MODE_QTY || $mode === self::MODE_COMBINED) {
            if ($cfg['qty_step'] > 0 && $cfg['qty_points'] > 0 && $totalQty > 0) {
                // Toleransi kecil untuk floating point (mis. 0.30000000000000004)
                $fromQty = (int) floor(($totalQty + 1e-9) / $cfg['qty_step']) * $cfg['qty_points'];
            }
        }

        return [
            'total' => max(0, $fromAmount + $fromQty),
            'from_amount' => max(0, $fromAmount),
            'from_qty' => max(0, $fromQty),
            'mode' => $mode,
        ];
    }

    /**
     * Berikan poin loyalitas saat transaksi checkout POS selesai (termasuk kasbon/hutang).
     */
    public function awardForSale(Sale $sale, ?int $userId = null): ?CustomerPointHistory
    {
        if (!$sale->customer_id) {
            return null;
        }

        $config = $this->getConfig();
        if (!$config['enabled']) {
            return null;
        }

        $sale->loadMissing('details');
        $basisAmount = $config['amount_basis'] === self::BASIS_PRODUCT_NET_SALES
            ? (float) $sale->product_net_sales
            : (float) $sale->grand_total;
        $basisQty = (float) $sale->details->sum('qty');

        $calc = $this->calculatePoints($basisAmount, $basisQty, $config);
        $earned = $calc['total'];

        if ($earned <= 0) {
            return null;
        }

        $customer = Customer::where('id', $sale->customer_id)->lockForUpdate()->first();
        if (!$customer) {
            return null;
        }

        $balanceBefore = (int) $customer->points;
        $balanceAfter = $balanceBefore + $earned;

        $customer->points = $balanceAfter;
        $customer->save();

        $qtyFormatted = fmod($basisQty, 1.0) == 0.0
            ? number_format($basisQty, 0, ',', '.')
            : rtrim(rtrim(number_format($basisQty, 3, ',', '.'), '0'), ',');

        $basisDesc = match ($calc['mode']) {
            self::MODE_QTY => "Qty {$qtyFormatted}",
            self::MODE_COMBINED => "Nominal Rp " . number_format($basisAmount, 0, ',', '.') . " + Qty {$qtyFormatted}",
            default => "Nominal Rp " . number_format($basisAmount, 0, ',', '.'),
        };

        $paymentNote = $sale->payment_method === 'debt' ? ' [Kasbon/Hutang]' : '';

        return CustomerPointHistory::create([
            'branch_id' => $sale->branch_id ?? BranchContext::operationalBranchId(),
            'customer_id' => $customer->id,
            'sale_id' => $sale->id,
            'user_id' => $userId,
            'type' => 'earned',
            'points' => $earned,
            'balance_before' => $balanceBefore,
            'balance_after' => $balanceAfter,
            'basis_mode' => $calc['mode'],
            'basis_amount' => round($basisAmount, 2),
            'basis_qty' => round($basisQty, 3),
            'description' => "Perolehan poin dari Nota #{$sale->invoice_number} ({$basisDesc}){$paymentNote}",
        ]);
    }

    /**
     * Kurangi poin pelanggan secara otomatis saat terjadi retur penjualan.
     * Perhitungan menggunakan proporsi sisa transaksi dari histori poin asli nota agar tetap akurat
     * meskipun pengaturan rasio poin diubah di kemudian hari.
     */
    public function deductForSaleReturn(SaleReturn $saleReturn, ?int $userId = null): ?CustomerPointHistory
    {
        $sale = Sale::with(['returns.details', 'returns.exchanges'])
            ->find($saleReturn->sale_id);

        if (!$sale || !$sale->customer_id) {
            return null;
        }

        $earnedHistory = CustomerPointHistory::where('sale_id', $sale->id)
            ->where('type', 'earned')
            ->first();

        // Jika nota lama belum memiliki catatan perolehan poin, lewati agar saldo tidak berubah tak terduga
        if (!$earnedHistory || (int) $earnedHistory->points <= 0) {
            return null;
        }

        $originalPoints = (int) $earnedHistory->points;
        $alreadyDeducted = (int) abs(
            CustomerPointHistory::where('sale_id', $sale->id)
                ->where('type', 'returned')
                ->sum('points')
        );
        $netEarnedSoFar = max(0, $originalPoints - $alreadyDeducted);
        if ($netEarnedSoFar <= 0) {
            return null;
        }

        $origAmount = max(0.0, (float) $earnedHistory->basis_amount);
        $origQty = max(0.0, (float) $earnedHistory->basis_qty);
        $mode = (string) ($earnedHistory->basis_mode ?: self::MODE_AMOUNT);

        // Akumulasi seluruh retur pada nota ini (termasuk retur yang sedang diproses)
        $cumNetReturnedAmount = 0.0;
        $cumNetReturnedQty = 0.0;

        foreach ($sale->returns as $ret) {
            $cumNetReturnedAmount += max(0.0, (float) $ret->net_returned_amount);
            $retQty = (float) $ret->details->sum('qty');
            $exQty = (float) $ret->exchanges->sum('qty');
            $cumNetReturnedQty += max(0.0, $retQty - $exQty);
        }

        $remainingAmountRatio = $origAmount > 0 ? max(0.0, min(1.0, ($origAmount - $cumNetReturnedAmount) / $origAmount)) : 0.0;
        $remainingQtyRatio = $origQty > 0 ? max(0.0, min(1.0, ($origQty - $cumNetReturnedQty) / $origQty)) : 0.0;

        $remainingRatio = match ($mode) {
            self::MODE_QTY => $remainingQtyRatio,
            self::MODE_COMBINED => ($remainingAmountRatio + $remainingQtyRatio) / 2,
            default => $remainingAmountRatio,
        };

        $newEligiblePoints = (int) floor(($originalPoints * $remainingRatio) + 1e-9);
        $toDeduct = max(0, $netEarnedSoFar - $newEligiblePoints);

        if ($toDeduct <= 0) {
            return null;
        }

        $customer = Customer::where('id', $sale->customer_id)->lockForUpdate()->first();
        if (!$customer) {
            return null;
        }

        $balanceBefore = (int) $customer->points;
        $actualDeduct = min($toDeduct, max(0, $balanceBefore));
        if ($actualDeduct <= 0) {
            return null;
        }

        $balanceAfter = $balanceBefore - $actualDeduct;
        $customer->points = $balanceAfter;
        $customer->save();

        $thisReturnQty = max(
            0.0,
            (float) $saleReturn->details->sum('qty') - (float) $saleReturn->exchanges->sum('qty')
        );
        $thisReturnAmount = max(0.0, (float) $saleReturn->net_returned_amount);

        return CustomerPointHistory::create([
            'branch_id' => $saleReturn->branch_id ?? $sale->branch_id ?? BranchContext::operationalBranchId(),
            'customer_id' => $customer->id,
            'sale_id' => $sale->id,
            'sale_return_id' => $saleReturn->id,
            'user_id' => $userId,
            'type' => 'returned',
            'points' => -$actualDeduct,
            'balance_before' => $balanceBefore,
            'balance_after' => $balanceAfter,
            'basis_mode' => $mode,
            'basis_amount' => round($thisReturnAmount, 2),
            'basis_qty' => round($thisReturnQty, 3),
            'description' => "Pengurangan poin otomatis Retur #{$saleReturn->return_number} (Nota #{$sale->invoice_number})",
        ]);
    }

    /**
     * Generate nomor bukti penukaran poin unik, mis. RDM-20261228-0001.
     */
    public function generateRedemptionNumber(): string
    {
        $date = Carbon::now()->format('Ymd');
        $count = PointRedemption::whereDate('created_at', Carbon::today())->count() + 1;
        $number = 'RDM-' . $date . '-' . str_pad((string) $count, 4, '0', STR_PAD_LEFT);

        while (PointRedemption::where('redemption_number', $number)->exists()) {
            $count++;
            $number = 'RDM-' . $date . '-' . str_pad((string) $count, 4, '0', STR_PAD_LEFT);
        }

        return $number;
    }

    /**
     * Tukar poin pelanggan dengan reward katalog (atomik: potong poin, kuota, dan stok produk bila terhubung).
     *
     * @throws Exception
     */
    public function redeemReward(
        Customer $customer,
        PointReward $reward,
        int $quantity = 1,
        ?int $userId = null,
        ?string $notes = null
    ): PointRedemption {
        if ($quantity < 1) {
            throw new Exception('Jumlah penukaran reward minimal 1.');
        }

        return DB::transaction(function () use ($customer, $reward, $quantity, $userId, $notes) {
            $lockedReward = PointReward::where('id', $reward->id)->lockForUpdate()->firstOrFail();
            $lockedCustomer = Customer::where('id', $customer->id)->lockForUpdate()->firstOrFail();

            if (!$lockedReward->is_active) {
                throw new Exception("Reward '{$lockedReward->name}' sedang nonaktif dan tidak dapat ditukar.");
            }

            if ($lockedReward->quota_remaining !== null && $lockedReward->quota_remaining < $quantity) {
                throw new Exception("Sisa kuota reward '{$lockedReward->name}' tidak mencukupi (tersisa: {$lockedReward->quota_remaining}).");
            }

            $pointsUsed = (int) $lockedReward->points_required * $quantity;
            $balanceBefore = (int) $lockedCustomer->points;

            if ($balanceBefore < $pointsUsed) {
                throw new Exception("Saldo poin {$lockedCustomer->name} tidak mencukupi. Dimiliki: {$balanceBefore} poin, dibutuhkan: {$pointsUsed} poin.");
            }

            $branchId = BranchContext::operationalBranchId();
            $redemptionNumber = $this->generateRedemptionNumber();
            $totalProductQty = $lockedReward->product_id
                ? round((float) $lockedReward->product_qty * $quantity, 3)
                : 0.0;

            $redemption = PointRedemption::create([
                'branch_id' => $branchId,
                'redemption_number' => $redemptionNumber,
                'customer_id' => $lockedCustomer->id,
                'point_reward_id' => $lockedReward->id,
                'reward_name' => $lockedReward->name,
                'product_id' => $lockedReward->product_id,
                'product_qty' => $totalProductQty,
                'quantity' => $quantity,
                'points_used' => $pointsUsed,
                'user_id' => $userId,
                'redeemed_at' => Carbon::now(),
                'notes' => $notes ? trim($notes) : null,
            ]);

            // Potong stok produk otomatis bila reward terhubung ke produk toko
            if ($lockedReward->product_id && $totalProductQty > 0) {
                $this->stockService->recordMovement(
                    product: (int) $lockedReward->product_id,
                    type: 'adjustment',
                    qtyIn: 0,
                    qtyOut: $totalProductQty,
                    userId: $userId,
                    refType: PointRedemption::class,
                    refId: $redemption->id,
                    notes: "Penukaran Poin Reward #{$redemptionNumber} — {$lockedReward->name} ({$lockedCustomer->name})"
                );
            }

            // Kurangi kuota reward bila dibatasi
            if ($lockedReward->quota_remaining !== null) {
                $lockedReward->quota_remaining = max(0, $lockedReward->quota_remaining - $quantity);
                $lockedReward->save();
            }

            // Kurangi saldo poin pelanggan
            $balanceAfter = $balanceBefore - $pointsUsed;
            $lockedCustomer->points = $balanceAfter;
            $lockedCustomer->save();

            $qtyLabel = $quantity > 1 ? " x{$quantity}" : '';
            $desc = "Penukaran poin: {$lockedReward->name}{$qtyLabel} (#{$redemptionNumber})";
            if ($notes) {
                $desc .= " — {$notes}";
            }

            CustomerPointHistory::create([
                'branch_id' => $branchId,
                'customer_id' => $lockedCustomer->id,
                'point_redemption_id' => $redemption->id,
                'user_id' => $userId,
                'type' => 'redeemed',
                'points' => -$pointsUsed,
                'balance_before' => $balanceBefore,
                'balance_after' => $balanceAfter,
                'basis_mode' => null,
                'basis_amount' => 0,
                'basis_qty' => $totalProductQty,
                'description' => $desc,
            ]);

            ActivityLogger::log(
                module: 'customer',
                action: 'updated',
                description: "Penukaran {$pointsUsed} poin oleh {$lockedCustomer->name} untuk reward '{$lockedReward->name}'{$qtyLabel} (#{$redemptionNumber})",
                subject: $redemption,
                newValues: [
                    'redemption_number' => $redemptionNumber,
                    'customer' => $lockedCustomer->name,
                    'reward' => $lockedReward->name,
                    'quantity' => $quantity,
                    'points_used' => $pointsUsed,
                    'product_qty_deducted' => $totalProductQty,
                    'balance_after' => $balanceAfter,
                ],
                branchId: $branchId
            );

            return $redemption->load(['customer', 'product.unit', 'user']);
        });
    }

    /**
     * Reset saldo poin 1 pelanggan menjadi 0 sambil mencatat histori audit.
     */
    public function resetCustomerPoints(Customer $customer, string $reason, ?int $userId = null): ?CustomerPointHistory
    {
        return DB::transaction(function () use ($customer, $reason, $userId) {
            $lockedCustomer = Customer::where('id', $customer->id)->lockForUpdate()->firstOrFail();
            $balanceBefore = (int) $lockedCustomer->points;
            if ($balanceBefore <= 0) {
                return null;
            }

            $lockedCustomer->points = 0;
            $lockedCustomer->save();

            $branchId = BranchContext::operationalBranchId();
            $history = CustomerPointHistory::create([
                'branch_id' => $branchId,
                'customer_id' => $lockedCustomer->id,
                'user_id' => $userId,
                'type' => 'reset',
                'points' => -$balanceBefore,
                'balance_before' => $balanceBefore,
                'balance_after' => 0,
                'description' => "Reset poin pelanggan: {$reason}",
            ]);

            ActivityLogger::log(
                module: 'customer',
                action: 'updated',
                description: "Reset poin pelanggan {$lockedCustomer->name} ({$balanceBefore} → 0): {$reason}",
                subject: $lockedCustomer,
                oldValues: ['points' => $balanceBefore],
                newValues: ['points' => 0, 'reason' => $reason],
                branchId: $branchId
            );

            return $history;
        });
    }

    /**
     * Reset saldo poin massal (semua pelanggan atau per level member) sambil mencatat histori per pelanggan.
     *
     * @return array{affected_customers: int, total_points_reset: int}
     */
    public function resetBulkPoints(?string $memberLevel, string $reason, ?int $userId = null): array
    {
        return DB::transaction(function () use ($memberLevel, $reason, $userId) {
            $query = Customer::where('points', '>', 0)->lockForUpdate();

            $levelLabel = 'Semua Level Member';
            if ($memberLevel !== null && $memberLevel !== '') {
                $normalized = strtolower(trim($memberLevel));
                $matchLevels = [$normalized];
                if ($normalized === 'reseller') {
                    $matchLevels[] = 'silver';
                } elseif ($normalized === 'dapur') {
                    $matchLevels[] = 'gold';
                }
                $query->whereIn(DB::raw('LOWER(member_level)'), $matchLevels);
                $levelLabel = 'Level ' . ucfirst($normalized);
            }

            $customers = $query->get();
            if ($customers->isEmpty()) {
                return ['affected_customers' => 0, 'total_points_reset' => 0];
            }

            $branchId = BranchContext::operationalBranchId();
            $totalPointsReset = 0;

            ActivityLogger::withoutLogging(function () use ($customers, $branchId, $userId, $reason, &$totalPointsReset) {
                foreach ($customers as $cust) {
                    $balanceBefore = (int) $cust->points;
                    $totalPointsReset += $balanceBefore;

                    $cust->points = 0;
                    $cust->save();

                    CustomerPointHistory::create([
                        'branch_id' => $branchId,
                        'customer_id' => $cust->id,
                        'user_id' => $userId,
                        'type' => 'reset',
                        'points' => -$balanceBefore,
                        'balance_before' => $balanceBefore,
                        'balance_after' => 0,
                        'description' => "Reset poin massal: {$reason}",
                    ]);
                }
            });

            ActivityLogger::log(
                module: 'customer',
                action: 'updated',
                description: "Reset poin massal ({$levelLabel}): {$customers->count()} pelanggan, total {$totalPointsReset} poin di-reset. Alasan: {$reason}",
                newValues: [
                    'member_level' => $memberLevel ?: 'all',
                    'affected_customers' => $customers->count(),
                    'total_points_reset' => $totalPointsReset,
                    'reason' => $reason,
                ],
                branchId: $branchId
            );

            return [
                'affected_customers' => $customers->count(),
                'total_points_reset' => $totalPointsReset,
            ];
        });
    }
}
