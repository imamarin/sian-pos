<?php

namespace App\Services;

use App\Models\CashShift;
use App\Models\CashTransaction;
use App\Models\Sale;
use App\Models\SalePayment;
use App\Models\SaleReturn;
use App\Models\User;
use App\Support\ActivityLogger;
use App\Support\BranchContext;
use Carbon\Carbon;
use Exception;
use Illuminate\Support\Facades\DB;

class CashService
{
    /**
     * Open a new cashier shift.
     *
     * @throws Exception
     */
    public function openShift(int $userId, float $openingCash, ?string $notes = null, ?int $branchId = null): CashShift
    {
        // Check if there is already an open shift for this user
        $existing = CashShift::where('user_id', $userId)->where('status', 'open')->first();
        if ($existing) {
            throw new Exception('Anda masih memiliki sesi shift kasir yang aktif. Harap tutup shift sebelumnya terlebih dahulu.');
        }

        $user = User::find($userId);
        $resolvedBranchId = $branchId ?? BranchContext::operationalBranchId($user);

        $shift = CashShift::create([
            'branch_id' => $resolvedBranchId,
            'user_id' => $userId,
            'opening_cash' => $openingCash,
            'opened_at' => Carbon::now(),
            'status' => 'open',
            'notes' => $notes,
        ]);

        ActivityLogger::log(
            module: 'cash',
            action: 'opened',
            description: 'Membuka Shift Kasir dengan modal awal Rp ' . number_format($openingCash, 0, ',', '.'),
            subject: $shift,
            newValues: ['opening_cash' => $openingCash, 'notes' => $notes],
            branchId: $resolvedBranchId,
            actor: $user
        );

        return $shift;
    }

    /**
     * Calculate expected cash balance in drawer for a shift.
     */
    public function calculateShiftSummary(CashShift $shift): array
    {
        // 1. Opening Cash
        $opening = (float) $shift->opening_cash;

        // 2. Sales in Cash during shift (Direct Cash + Cash portion of Split Payments)
        $directCashSales = (float) Sale::where('cash_shift_id', $shift->id)
            ->where('payment_method', 'cash')
            ->where('status', 'completed')
            ->sum('paid_amount') - (float) Sale::where('cash_shift_id', $shift->id)
            ->where('payment_method', 'cash')
            ->where('status', 'completed')
            ->sum('change_amount');

        $splitCashSales = (float) SalePayment::where('payment_method', 'cash')
            ->whereHas('sale', function ($q) use ($shift) {
                $q->where('cash_shift_id', $shift->id)
                  ->where('payment_method', 'split')
                  ->where('status', 'completed');
            })
            ->sum('amount');

        $cashSales = $directCashSales + $splitCashSales;

        // Non cash sales (Transfer, QRIS, Debit, dll.) + Split Non-Cash + Non-cash DP/Receivable payments during shift
        $nonCashDirectSales = (float) Sale::where('cash_shift_id', $shift->id)
            ->whereNotIn('payment_method', ['cash', 'debt', 'split'])
            ->where('status', 'completed')
            ->sum('grand_total');

        $splitNonCashSales = (float) SalePayment::where('payment_method', '!=', 'cash')
            ->whereHas('sale', function ($q) use ($shift) {
                $q->where('cash_shift_id', $shift->id)
                  ->where('payment_method', 'split')
                  ->where('status', 'completed');
            })
            ->sum('amount');

        $nonCashReceivablePayments = (float) \App\Models\ReceivablePayment::where('cash_shift_id', $shift->id)
            ->where('payment_method', '!=', 'cash')
            ->sum('total_paid');

        $nonCashSales = $nonCashDirectSales + $splitNonCashSales + $nonCashReceivablePayments;

        // 3. Cash In transactions (modal tambah, dll.)
        $cashIn = (float) CashTransaction::where('cash_shift_id', $shift->id)
            ->where('type', 'in')
            ->where('category', '!=', 'sale')
            ->sum('amount');

        // 4. Cash Out transactions (beban, pengeluaran kas, ongkir laci, dll.)
        $cashOut = (float) CashTransaction::where('cash_shift_id', $shift->id)
            ->where('type', 'out')
            ->sum('amount');

        $shippingCashOut = (float) CashTransaction::where('cash_shift_id', $shift->id)
            ->where('type', 'out')
            ->where('category', 'shipping')
            ->sum('amount');

        $changeCashOut = (float) CashTransaction::where('cash_shift_id', $shift->id)
            ->where('type', 'out')
            ->where('category', 'change')
            ->sum('amount');

        // 5. Cash Refunds from Returns
        $cashRefunds = (float) SaleReturn::where('cash_shift_id', $shift->id)
            ->where('refund_method', 'cash')
            ->sum('total_refund');

        $totalTransactions = Sale::where('cash_shift_id', $shift->id)
            ->where('status', 'completed')
            ->count();

        $totalPaidAmount = (float) Sale::where('cash_shift_id', $shift->id)
            ->where('status', 'completed')
            ->sum('paid_amount');

        $totalChangeAmount = (float) Sale::where('cash_shift_id', $shift->id)
            ->where('status', 'completed')
            ->sum('change_amount');

        $cashPaidAmount = (float) Sale::where('cash_shift_id', $shift->id)
            ->where('payment_method', 'cash')
            ->where('status', 'completed')
            ->sum('paid_amount') + $splitCashSales;

        $cashChangeAmount = (float) Sale::where('cash_shift_id', $shift->id)
            ->where('payment_method', 'cash')
            ->where('status', 'completed')
            ->sum('change_amount');

        $nonCashChangeAmount = (float) Sale::where('cash_shift_id', $shift->id)
            ->where('payment_method', '!=', 'cash')
            ->where('status', 'completed')
            ->sum('change_amount');

        $expectedCash = $opening + $cashSales + $cashIn - $cashOut - $cashRefunds;

        return [
            'opening_cash' => $opening,
            'cash_sales' => $cashSales,
            'non_cash_sales' => $nonCashSales,
            'total_sales' => $cashSales + $nonCashSales,
            'total_transactions' => $totalTransactions,
            'total_paid_amount' => $totalPaidAmount,
            'total_change_amount' => $totalChangeAmount,
            'cash_paid_amount' => $cashPaidAmount,
            'cash_change_amount' => $cashChangeAmount,
            'non_cash_change_amount' => $nonCashChangeAmount,
            'cash_in' => $cashIn,
            'cash_out' => $cashOut,
            'shipping_cash_out' => $shippingCashOut,
            'change_cash_out' => $changeCashOut,
            'cash_refunds' => $cashRefunds,
            'expected_cash' => $expectedCash,
        ];
    }

    /**
     * Close a cashier shift with physical cash count.
     */
    public function closeShift(
        CashShift $shift,
        float $actualCash,
        ?string $notes = null,
        ?string $overageReason = null,
        ?string $overageNotes = null
    ): CashShift {
        $summary = $this->calculateShiftSummary($shift);
        $expectedCash = $summary['expected_cash'];
        $difference = $actualCash - $expectedCash;

        $cleanOverageReason = ($difference > 0 && trim((string) $overageReason) !== '')
            ? trim((string) $overageReason)
            : null;
        $cleanOverageNotes = ($difference > 0 && trim((string) $overageNotes) !== '')
            ? trim((string) $overageNotes)
            : null;

        $shift->update([
            'closing_cash_system' => $expectedCash,
            'closing_cash_actual' => $actualCash,
            'difference' => $difference,
            'closed_at' => Carbon::now(),
            'status' => 'closed',
            'notes' => $notes ?? $shift->notes,
            'overage_reason' => $cleanOverageReason,
            'overage_notes' => $cleanOverageNotes,
        ]);

        $diffText = $difference == 0
            ? 'Sesuai (Rp 0)'
            : (($difference > 0 ? '+' : '-') . 'Rp ' . number_format(abs($difference), 0, ',', '.'));

        $extraOverageLog = $difference > 0 && ($cleanOverageReason || $cleanOverageNotes)
            ? ' | Info Uang Lebih: ' . trim(($cleanOverageReason ?? '') . ($cleanOverageNotes ? ' - ' . $cleanOverageNotes : ''), ' -')
            : '';

        ActivityLogger::log(
            module: 'cash',
            action: 'closed',
            description: "Menutup Shift Kasir #{$shift->id} (Sistem: Rp " . number_format($expectedCash, 0, ',', '.') . ', Aktual: Rp ' . number_format($actualCash, 0, ',', '.') . ", Selisih: {$diffText}){$extraOverageLog}",
            subject: $shift,
            oldValues: ['expected_cash' => $expectedCash],
            newValues: [
                'actual_cash' => $actualCash,
                'difference' => $difference,
                'notes' => $notes,
                'overage_reason' => $cleanOverageReason,
                'overage_notes' => $cleanOverageNotes,
            ],
            branchId: $shift->branch_id
        );

        return $shift;
    }

    /**
     * Record a manual or automated cash transaction.
     */
    public function recordTransaction(
        ?int $cashShiftId,
        int $userId,
        string $type,
        string $category,
        float $amount,
        ?string $refType = null,
        ?int $refId = null,
        ?string $description = null,
        ?int $branchId = null
    ): CashTransaction {
        $resolvedBranchId = $branchId;
        if ($resolvedBranchId === null && $cashShiftId) {
            $resolvedBranchId = CashShift::where('id', $cashShiftId)->value('branch_id');
        }
        if ($resolvedBranchId === null) {
            $resolvedBranchId = BranchContext::operationalBranchId(User::find($userId));
        }

        return CashTransaction::create([
            'branch_id' => $resolvedBranchId,
            'cash_shift_id' => $cashShiftId,
            'user_id' => $userId,
            'type' => $type,
            'category' => $category,
            'amount' => $amount,
            'reference_type' => $refType,
            'reference_id' => $refId,
            'description' => $description,
            'transaction_date' => Carbon::now(),
        ]);
    }
}
