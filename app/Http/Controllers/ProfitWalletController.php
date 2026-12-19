<?php

namespace App\Http\Controllers;

use App\Models\ProfitAllocationExpense;
use App\Services\ExcelExportService;
use App\Services\ProfitWalletService;
use App\Services\ReportService;
use App\Support\BranchContext;
use Carbon\Carbon;
use Exception;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;

class ProfitWalletController extends Controller
{
    public function __construct(
        protected ProfitWalletService $walletService,
        protected ReportService $reportService,
        protected ExcelExportService $excelExport
    ) {}

    private function canManageExpenses(): bool
    {
        $user = Auth::user();

        return $user !== null && ($user->isSuperAdmin() || $user->hasRole('owner'));
    }

    private function ensureCanManageExpenses(): void
    {
        if (!$this->canManageExpenses()) {
            abort(403, 'Akses Ditolak: Hanya Owner atau Super Admin yang dapat mencatat, mengubah, atau menghapus pengeluaran Dompet Alokasi Laba.');
        }
    }

    private function buildFilteredExpensesQuery(Request $request): array
    {
        $period = $request->input('period', 'all');
        $start = null;
        $end = null;

        if ($period !== 'all') {
            [$start, $end] = $this->reportService->resolveDateRange(
                $period,
                $request->input('start_date'),
                $request->input('end_date')
            );
        }

        $query = ProfitAllocationExpense::with(['user', 'branch'])
            ->orderByDesc('expense_date')
            ->orderByDesc('id');
        BranchContext::applyScope($query, 'branch_id');

        if ($start && $end) {
            $query->whereBetween('expense_date', [$start, $end]);
        }

        if ($selectedKey = trim((string) $request->input('allocation_key'))) {
            $query->where('allocation_key', $selectedKey);
        }

        if ($method = trim((string) $request->input('payment_method'))) {
            $query->where('payment_method', $method);
        }

        if ($search = trim((string) $request->input('search'))) {
            $query->where(function ($q) use ($search) {
                $q->where('expense_number', 'like', "%{$search}%")
                  ->orWhere('allocation_label', 'like', "%{$search}%")
                  ->orWhere('description', 'like', "%{$search}%");
            });
        }

        return [$query, $period, $start, $end];
    }

    public function index(Request $request)
    {
        $walletData = $this->walletService->getWalletsSummary();
        [$expensesQuery, $period, $start, $end] = $this->buildFilteredExpensesQuery($request);

        $filteredTotal = (float) (clone $expensesQuery)->sum('amount');
        $expenses = $expensesQuery->paginate(15)->withQueryString();
        $canManage = $this->canManageExpenses();

        return view('profit-wallets.index', [
            'wallets' => $walletData['wallets'],
            'summary' => $walletData['summary'],
            'expenses' => $expenses,
            'filteredTotal' => $filteredTotal,
            'period' => $period,
            'start' => $start,
            'end' => $end,
            'canManage' => $canManage,
        ]);
    }

    public function store(Request $request)
    {
        $this->ensureCanManageExpenses();

        if ($request->has('amount') && is_string($request->input('amount'))) {
            $raw = str_replace(['Rp', 'rp', ' ', '.'], '', $request->input('amount'));
            $raw = str_replace(',', '.', $raw);
            $request->merge(['amount' => $raw]);
        }

        $validated = $request->validate([
            'allocation_key' => ['required', 'string', 'max:80'],
            'expense_date' => ['nullable', 'date'],
            'amount' => ['required', 'numeric', 'gt:0'],
            'payment_method' => ['required', 'string', 'in:cash,transfer,qris,debit'],
            'description' => ['required', 'string', 'max:500'],
            'proof' => ['nullable', 'file', 'mimes:jpg,jpeg,png,webp,pdf', 'max:5120'],
        ], [
            'allocation_key.required' => 'Pos dompet alokasi wajib dipilih.',
            'amount.required' => 'Nominal pengeluaran wajib diisi.',
            'amount.gt' => 'Nominal pengeluaran harus lebih dari Rp 0.',
            'description.required' => 'Keterangan / keperluan pengeluaran wajib diisi.',
            'proof.mimes' => 'Bukti pengeluaran harus berformat gambar (JPG, PNG, WEBP) atau PDF.',
            'proof.max' => 'Ukuran file bukti pengeluaran maksimal 5 MB.',
        ]);

        $uploadedPath = null;
        if ($request->hasFile('proof')) {
            $file = $request->file('proof');
            $uploadedPath = $file->store('profit-wallet-proofs', 'public');
            $validated['proof_path'] = $uploadedPath;
            $validated['proof_name'] = $file->getClientOriginalName();
        }
        unset($validated['proof']);

        try {
            $expense = $this->walletService->recordExpense($validated, Auth::id());

            return redirect()->route('profit-wallets.index')
                ->with('success', "Pengeluaran dompet '{$expense->allocation_label}' (#{$expense->expense_number}) sebesar Rp " . number_format($expense->amount, 0, ',', '.') . ' berhasil dicatat.');
        } catch (Exception $e) {
            if ($uploadedPath && Storage::disk('public')->exists($uploadedPath)) {
                Storage::disk('public')->delete($uploadedPath);
            }

            return back()->withInput()->with('error', $e->getMessage());
        }
    }

    public function update(Request $request, ProfitAllocationExpense $expense)
    {
        $this->ensureCanManageExpenses();

        if ($request->has('amount') && is_string($request->input('amount'))) {
            $raw = str_replace(['Rp', 'rp', ' ', '.'], '', $request->input('amount'));
            $raw = str_replace(',', '.', $raw);
            $request->merge(['amount' => $raw]);
        }

        $validated = $request->validate([
            'allocation_key' => ['required', 'string', 'max:80'],
            'expense_date' => ['nullable', 'date'],
            'amount' => ['required', 'numeric', 'gt:0'],
            'payment_method' => ['required', 'string', 'in:cash,transfer,qris,debit'],
            'description' => ['required', 'string', 'max:500'],
            'proof' => ['nullable', 'file', 'mimes:jpg,jpeg,png,webp,pdf', 'max:5120'],
        ], [
            'allocation_key.required' => 'Pos dompet alokasi wajib dipilih.',
            'amount.required' => 'Nominal pengeluaran wajib diisi.',
            'amount.gt' => 'Nominal pengeluaran harus lebih dari Rp 0.',
            'description.required' => 'Keterangan / keperluan pengeluaran wajib diisi.',
            'proof.mimes' => 'Bukti pengeluaran harus berformat gambar (JPG, PNG, WEBP) atau PDF.',
            'proof.max' => 'Ukuran file bukti pengeluaran maksimal 5 MB.',
        ]);

        $uploadedPath = null;
        $oldProofPath = $expense->proof_path;
        if ($request->hasFile('proof')) {
            $file = $request->file('proof');
            $uploadedPath = $file->store('profit-wallet-proofs', 'public');
            $validated['proof_path'] = $uploadedPath;
            $validated['proof_name'] = $file->getClientOriginalName();
        }
        unset($validated['proof']);

        try {
            $updated = $this->walletService->updateExpense($expense, $validated);

            if ($uploadedPath && $oldProofPath && $oldProofPath !== $uploadedPath && Storage::disk('public')->exists($oldProofPath)) {
                Storage::disk('public')->delete($oldProofPath);
            }

            return redirect()->route('profit-wallets.index')
                ->with('success', "Pengeluaran #{$updated->expense_number} berhasil diperbarui.");
        } catch (Exception $e) {
            if ($uploadedPath && Storage::disk('public')->exists($uploadedPath)) {
                Storage::disk('public')->delete($uploadedPath);
            }

            return back()->withInput()->with('error', $e->getMessage());
        }
    }

    public function destroy(ProfitAllocationExpense $expense)
    {
        $this->ensureCanManageExpenses();

        $number = $expense->expense_number;
        $proofPath = $expense->proof_path;

        $this->walletService->deleteExpense($expense);

        if ($proofPath && Storage::disk('public')->exists($proofPath)) {
            Storage::disk('public')->delete($proofPath);
        }

        return redirect()->route('profit-wallets.index')
            ->with('success', "Pengeluaran #{$number} berhasil dihapus dan saldo dompet telah dikembalikan.");
    }

    public function showProof(Request $request, ProfitAllocationExpense $expense)
    {
        if (!$expense->proof_path || !Storage::disk('public')->exists($expense->proof_path)) {
            abort(404, 'File bukti pengeluaran tidak ditemukan.');
        }

        $filename = $expense->proof_name ?: basename($expense->proof_path);
        $safeFilename = str_replace(['"', '\\', "\r", "\n"], '_', $filename);

        if ($request->boolean('download')) {
            return Storage::disk('public')->download($expense->proof_path, $safeFilename);
        }

        return response()->file(Storage::disk('public')->path($expense->proof_path), [
            'Content-Disposition' => 'inline; filename="' . $safeFilename . '"',
        ]);
    }

    public function exportExcel(Request $request)
    {
        $walletData = $this->walletService->getWalletsSummary();
        [$expensesQuery, $period, $start, $end] = $this->buildFilteredExpensesQuery($request);
        $expenses = $expensesQuery->get();
        $settings = BranchContext::storeProfile();

        $walletRows = [];
        foreach ($walletData['wallets'] as $idx => $w) {
            $walletRows[] = [
                $idx + 1,
                $w->label,
                (float) $w->percentage,
                (float) $w->allocated,
                (float) $w->spent,
                (float) $w->balance,
                (int) $w->expense_count,
            ];
        }

        $expenseRows = [];
        foreach ($expenses as $idx => $exp) {
            $expenseRows[] = [
                $idx + 1,
                $exp->expense_date->format('d/m/Y H:i'),
                $exp->expense_number,
                $exp->allocation_label,
                strtoupper((string) $exp->payment_method),
                $exp->description,
                $exp->user?->name ?? 'Admin',
                (float) $exp->amount,
            ];
        }

        $s = $walletData['summary'];
        $periodSubtitle = ($start && $end)
            ? "Filter Riwayat: {$start->format('d/m/Y')} s/d {$end->format('d/m/Y')}"
            : 'Filter Riwayat: Semua Waktu';

        return $this->excelExport->download('Dompet-Alokasi-Laba-' . Carbon::now()->format('Ymd-Hi') . '.xlsx', [
            [
                'name' => 'Saldo Dompet Alokasi',
                'title' => strtoupper($settings['store_name']) . ' - SALDO DOMPET ALOKASI LABA KOTOR',
                'subtitle' => 'Saldo Live Akumulatif | Dicetak: ' . Carbon::now()->format('d/m/Y H:i'),
                'headers' => ['No', 'Pos Dompet Alokasi', 'Persentase (%)', 'Dana Masuk (Alokasi)', 'Total Pengeluaran', 'Sisa Saldo Dompet', 'Jml Transaksi'],
                'column_types' => ['int', 'text', 'percent', 'currency', 'currency', 'currency', 'int'],
                'rows' => $walletRows,
                'totals' => ['', 'TOTAL', 100.0, (float) $s['total_allocated'], (float) $s['total_spent'], (float) $s['total_balance'], (int) $s['total_expense_count']],
            ],
            [
                'name' => 'Riwayat Pengeluaran',
                'title' => strtoupper($settings['store_name']) . ' - RIWAYAT PENGELUARAN DOMPET ALOKASI',
                'subtitle' => "{$periodSubtitle} | Dicetak: " . Carbon::now()->format('d/m/Y H:i'),
                'headers' => ['No', 'Tanggal & Jam', 'No. Bukti', 'Pos Dompet', 'Metode', 'Keterangan / Keperluan', 'Petugas', 'Nominal Pengeluaran'],
                'column_types' => ['int', 'center', 'text', 'text', 'center', 'text', 'text', 'currency'],
                'rows' => $expenseRows,
                'totals' => ['', 'TOTAL PENGELUARAN', '', '', '', '', '', (float) $expenses->sum('amount')],
            ],
        ]);
    }
}
