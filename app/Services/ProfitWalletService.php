<?php

namespace App\Services;

use App\Models\ProfitAllocationExpense;
use App\Support\ActivityLogger;
use App\Support\BranchContext;
use Carbon\Carbon;
use Exception;
use Illuminate\Support\Facades\DB;

class ProfitWalletService
{
    public function __construct(
        protected ReportService $reportService
    ) {}

    /**
     * Hitung saldo live masing-masing dompet alokasi laba kotor (Opsi A - akumulatif semua waktu sesuai cabang aktif).
     */
    public function getWalletsSummary(): array
    {
        $start = Carbon::create(2000, 1, 1)->startOfDay();
        $end = Carbon::now()->endOfDay();

        $profitLoss = $this->reportService->getProfitLossReport($start, $end);
        $grossProfit = (float) ($profitLoss['gross_profit'] ?? 0.0);
        $allocatableProfit = max(0.0, $grossProfit);

        $spentQuery = ProfitAllocationExpense::query()
            ->selectRaw('allocation_key, COALESCE(SUM(amount), 0) as total_spent, COUNT(id) as expense_count')
            ->groupBy('allocation_key');
        BranchContext::applyScope($spentQuery, 'branch_id');
        $spentByKey = $spentQuery->get()->keyBy('allocation_key');

        $items = ReportService::getProfitAllocationItems();
        $wallets = collect();
        $runningAllocated = 0.0;
        $totalItems = count($items);

        foreach ($items as $idx => $item) {
            $pct = (float) $item['percentage'];
            if ($idx === $totalItems - 1 && $allocatableProfit > 0) {
                $allocated = round($allocatableProfit - $runningAllocated);
            } else {
                $allocated = round(($allocatableProfit * $pct) / 100);
                $runningAllocated += $allocated;
            }

            $key = (string) $item['key'];
            $spentRow = $spentByKey->get($key);
            $spent = (float) ($spentRow->total_spent ?? 0.0);
            $count = (int) ($spentRow->expense_count ?? 0);
            $balance = round($allocated - $spent, 2);
            $usedPct = $allocated > 0 ? min(100, round(($spent / $allocated) * 100, 1)) : ($spent > 0 ? 100.0 : 0.0);

            $wallets->push((object) [
                'key' => $key,
                'label' => (string) $item['label'],
                'name' => (string) $item['name'],
                'percentage' => $pct,
                'allocated' => $allocated,
                'spent' => $spent,
                'balance' => $balance,
                'used_percentage' => $usedPct,
                'expense_count' => $count,
                'is_active_config' => true,
            ]);
        }

        // Sertakan pos historis jika sebelumnya pernah dipakai namun key-nya dihapus dari pengaturan
        $configuredKeys = $wallets->pluck('key')->all();
        foreach ($spentByKey as $histKey => $histRow) {
            if (in_array($histKey, $configuredKeys, true)) {
                continue;
            }
            $sampleLabel = ProfitAllocationExpense::where('allocation_key', $histKey)->latest('id')->value('allocation_label') ?: strtoupper((string) $histKey);
            $spent = (float) $histRow->total_spent;
            $wallets->push((object) [
                'key' => (string) $histKey,
                'label' => $sampleLabel,
                'name' => $sampleLabel . ' (Historis)',
                'percentage' => 0.0,
                'allocated' => 0.0,
                'spent' => $spent,
                'balance' => round(-$spent, 2),
                'used_percentage' => 100.0,
                'expense_count' => (int) $histRow->expense_count,
                'is_active_config' => false,
            ]);
        }

        $totalAllocated = (float) $wallets->sum('allocated');
        $totalSpent = (float) $wallets->sum('spent');
        $totalBalance = round($totalAllocated - $totalSpent, 2);

        return [
            'wallets' => $wallets,
            'summary' => [
                'gross_profit' => $grossProfit,
                'total_revenue' => (float) ($profitLoss['total_revenue'] ?? 0.0),
                'total_cogs' => (float) ($profitLoss['total_cogs'] ?? 0.0),
                'total_expenses_and_shrinkage' => (float) ($profitLoss['total_expenses_and_shrinkage'] ?? 0.0),
                'total_allocated' => $totalAllocated,
                'total_spent' => $totalSpent,
                'total_balance' => $totalBalance,
                'total_expense_count' => (int) $wallets->sum('expense_count'),
            ],
        ];
    }

    public function generateExpenseNumber(): string
    {
        $date = Carbon::now()->format('Ymd');
        $count = ProfitAllocationExpense::whereDate('created_at', Carbon::today())->count() + 1;
        $number = 'DMP-' . $date . '-' . str_pad((string) $count, 4, '0', STR_PAD_LEFT);

        while (ProfitAllocationExpense::where('expense_number', $number)->exists()) {
            $count++;
            $number = 'DMP-' . $date . '-' . str_pad((string) $count, 4, '0', STR_PAD_LEFT);
        }

        return $number;
    }

    /**
     * Catat pengeluaran baru dari dompet alokasi tertentu (wajib blokir jika saldo tidak mencukupi).
     *
     * @throws Exception
     */
    public function recordExpense(array $data, int $userId): ProfitAllocationExpense
    {
        return DB::transaction(function () use ($data, $userId) {
            $allocationKey = (string) $data['allocation_key'];
            $amount = round((float) $data['amount'], 2);

            if ($amount <= 0) {
                throw new Exception('Nominal pengeluaran harus lebih besar dari Rp 0.');
            }

            $walletData = $this->getWalletsSummary();
            $wallet = $walletData['wallets']->firstWhere('key', $allocationKey);

            if (!$wallet || !$wallet->is_active_config) {
                throw new Exception('Pos dompet alokasi yang dipilih tidak ditemukan.');
            }

            $availableBalance = (float) $wallet->balance;
            if ($amount > $availableBalance) {
                $availFmt = number_format(max(0, $availableBalance), 0, ',', '.');
                $reqFmt = number_format($amount, 0, ',', '.');
                throw new Exception("Saldo dompet '{$wallet->label}' tidak mencukupi! Pengeluaran Rp {$reqFmt} melebihi sisa saldo tersedia Rp {$availFmt}.");
            }

            $expenseDate = !empty($data['expense_date']) ? Carbon::parse($data['expense_date']) : Carbon::now();
            $branchId = BranchContext::currentBranchId() ?? BranchContext::operationalBranchId();
            $expenseNumber = $this->generateExpenseNumber();

            $expense = ProfitAllocationExpense::create([
                'branch_id' => $branchId,
                'allocation_key' => $wallet->key,
                'allocation_label' => $wallet->label,
                'expense_number' => $expenseNumber,
                'expense_date' => $expenseDate,
                'amount' => $amount,
                'payment_method' => $data['payment_method'] ?? 'cash',
                'description' => trim((string) $data['description']),
                'proof_path' => $data['proof_path'] ?? null,
                'proof_name' => $data['proof_name'] ?? null,
                'user_id' => $userId,
            ]);

            ActivityLogger::log(
                module: 'finance',
                action: 'created',
                description: "Mencatat pengeluaran Dompet Alokasi '{$wallet->label}' #{$expenseNumber} sebesar Rp " . number_format($amount, 0, ',', '.') . " ({$expense->description})",
                subject: $expense,
                newValues: [
                    'expense_number' => $expenseNumber,
                    'allocation_key' => $wallet->key,
                    'allocation_label' => $wallet->label,
                    'amount' => $amount,
                    'payment_method' => $expense->payment_method,
                    'description' => $expense->description,
                ],
                branchId: $branchId
            );

            return $expense;
        });
    }

    /**
     * Perbarui catatan pengeluaran dompet alokasi (wajib cek kecukupan saldo dengan memperhitungkan nominal lama).
     *
     * @throws Exception
     */
    public function updateExpense(ProfitAllocationExpense $expense, array $data): ProfitAllocationExpense
    {
        return DB::transaction(function () use ($expense, $data) {
            $allocationKey = (string) $data['allocation_key'];
            $amount = round((float) $data['amount'], 2);

            if ($amount <= 0) {
                throw new Exception('Nominal pengeluaran harus lebih besar dari Rp 0.');
            }

            $walletData = $this->getWalletsSummary();
            $wallet = $walletData['wallets']->firstWhere('key', $allocationKey);

            if (!$wallet) {
                throw new Exception('Pos dompet alokasi yang dipilih tidak ditemukan.');
            }

            $availableBalance = (float) $wallet->balance;
            if ($expense->allocation_key === $allocationKey) {
                // Kembalikan nominal lama sebelum membandingkan nominal baru
                $availableBalance += (float) $expense->amount;
            }

            if ($amount > $availableBalance) {
                $availFmt = number_format(max(0, $availableBalance), 0, ',', '.');
                $reqFmt = number_format($amount, 0, ',', '.');
                throw new Exception("Saldo dompet '{$wallet->label}' tidak mencukupi! Pengeluaran Rp {$reqFmt} melebihi sisa saldo tersedia Rp {$availFmt}.");
            }

            $oldValues = [
                'allocation_key' => $expense->allocation_key,
                'amount' => (float) $expense->amount,
                'description' => $expense->description,
            ];

            $updatePayload = [
                'allocation_key' => $wallet->key,
                'allocation_label' => $wallet->label,
                'expense_date' => !empty($data['expense_date']) ? Carbon::parse($data['expense_date']) : $expense->expense_date,
                'amount' => $amount,
                'payment_method' => $data['payment_method'] ?? $expense->payment_method,
                'description' => trim((string) $data['description']),
            ];

            if (array_key_exists('proof_path', $data)) {
                $updatePayload['proof_path'] = $data['proof_path'];
                $updatePayload['proof_name'] = $data['proof_name'] ?? null;
            }

            $expense->update($updatePayload);

            ActivityLogger::log(
                module: 'finance',
                action: 'updated',
                description: "Memperbarui pengeluaran Dompet Alokasi '{$wallet->label}' #{$expense->expense_number} menjadi Rp " . number_format($amount, 0, ',', '.'),
                subject: $expense,
                oldValues: $oldValues,
                newValues: [
                    'allocation_key' => $expense->allocation_key,
                    'amount' => (float) $expense->amount,
                    'description' => $expense->description,
                ],
                branchId: $expense->branch_id
            );

            return $expense->fresh();
        });
    }

    /**
     * Hapus catatan pengeluaran dompet alokasi (saldo dompet otomatis kembali).
     */
    public function deleteExpense(ProfitAllocationExpense $expense): void
    {
        DB::transaction(function () use ($expense) {
            $label = $expense->allocation_label;
            $number = $expense->expense_number;
            $amount = (float) $expense->amount;
            $branchId = $expense->branch_id;

            ActivityLogger::log(
                module: 'finance',
                action: 'deleted',
                description: "Menghapus pengeluaran Dompet Alokasi '{$label}' #{$number} sebesar Rp " . number_format($amount, 0, ',', '.'),
                subject: $expense,
                oldValues: [
                    'expense_number' => $number,
                    'allocation_key' => $expense->allocation_key,
                    'amount' => $amount,
                    'description' => $expense->description,
                ],
                branchId: $branchId
            );

            $expense->delete();
        });
    }
}
