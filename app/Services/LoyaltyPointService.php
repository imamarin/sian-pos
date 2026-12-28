<?php

namespace App\Services;

use App\Models\Customer;
use App\Models\CustomerPointHistory;
use App\Models\Sale;
use App\Models\SaleReturn;
use App\Models\Setting;
use App\Support\BranchContext;

class LoyaltyPointService
{
    public const MODE_AMOUNT = 'amount';
    public const MODE_QTY = 'qty';
    public const MODE_COMBINED = 'combined';

    public const BASIS_GRAND_TOTAL = 'grand_total';
    public const BASIS_PRODUCT_NET_SALES = 'product_net_sales';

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
}
