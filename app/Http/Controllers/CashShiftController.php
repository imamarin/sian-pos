<?php

namespace App\Http\Controllers;

use App\Models\CashShift;
use App\Models\CashTransaction;
use App\Models\User;
use App\Services\CashService;
use App\Services\ExcelExportService;
use App\Services\ReportService;
use App\Support\ActivityLogger;
use App\Support\BranchContext;
use Barryvdh\DomPDF\Facade\Pdf;
use Carbon\Carbon;
use Exception;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class CashShiftController extends Controller
{
    public function __construct(
        protected CashService $cashService,
        protected ReportService $reportService,
        protected ExcelExportService $excelExport
    ) {}

    private function buildFilteredShiftsQuery(Request $request): array
    {
        $user = Auth::user();
        $canFilterCashier = $user->hasRole(['super-admin', 'admin', 'owner']);
        $filter = (string) $request->input('filter', 'all');
        $period = (string) $request->input('period', 'this_month');
        $selectedUserId = ($canFilterCashier && $request->filled('user_id')) ? (int) $request->input('user_id') : null;

        $start = null;
        $end = null;
        if ($period !== 'all') {
            [$start, $end] = $this->reportService->resolveDateRange(
                $period,
                $request->input('start_date'),
                $request->input('end_date')
            );
        }

        $baseQuery = CashShift::query();
        BranchContext::applyScope($baseQuery);

        if (!$canFilterCashier) {
            $baseQuery->where('user_id', $user->id);
        } elseif ($selectedUserId) {
            $baseQuery->where('user_id', $selectedUserId);
        }

        if ($start && $end) {
            $baseQuery->where(function ($q) use ($start, $end) {
                $q->whereBetween('closed_at', [$start, $end])
                  ->orWhere(function ($sq) use ($start, $end) {
                      $sq->whereNull('closed_at')
                         ->whereBetween('opened_at', [$start, $end]);
                  });
            });
        }

        $overageBase = (clone $baseQuery)->where('status', 'closed')->where('difference', '>', 0);
        $overageStats = [
            'total_count' => (int) (clone $overageBase)->count(),
            'total_amount' => (float) (clone $overageBase)->sum('difference'),
            'unacknowledged_count' => (int) (clone $overageBase)->whereNull('overage_acknowledged_at')->count(),
            'unacknowledged_amount' => (float) (clone $overageBase)->whereNull('overage_acknowledged_at')->sum('difference'),
        ];

        $query = (clone $baseQuery)
            ->with(['user', 'branch', 'overageAcknowledgedBy'])
            ->latest('opened_at');

        if ($filter === 'overage') {
            $query->where('status', 'closed')->where('difference', '>', 0);
        } elseif ($filter === 'unacknowledged') {
            $query->where('status', 'closed')->where('difference', '>', 0)->whereNull('overage_acknowledged_at');
        } elseif ($filter === 'shortage') {
            $query->where('status', 'closed')->where('difference', '<', 0);
        }

        return [
            'query' => $query,
            'overageStats' => $overageStats,
            'period' => $period,
            'start' => $start,
            'end' => $end,
            'filter' => $filter,
            'selectedUserId' => $selectedUserId,
            'canFilterCashier' => $canFilterCashier,
        ];
    }

    public function index(Request $request)
    {
        $user = Auth::user();
        $ctx = $this->buildFilteredShiftsQuery($request);

        $shifts = $ctx['query']->paginate(15)->withQueryString();
        $currentShift = $user->currentOpenShift;
        $cashiers = $ctx['canFilterCashier'] ? User::orderBy('name')->get(['id', 'name']) : collect();

        return view('cash-shifts.index', [
            'shifts' => $shifts,
            'currentShift' => $currentShift,
            'filter' => $ctx['filter'],
            'overageStats' => $ctx['overageStats'],
            'period' => $ctx['period'],
            'start' => $ctx['start'],
            'end' => $ctx['end'],
            'selectedUserId' => $ctx['selectedUserId'],
            'canFilterCashier' => $ctx['canFilterCashier'],
            'cashiers' => $cashiers,
        ]);
    }

    public function exportExcel(Request $request)
    {
        $ctx = $this->buildFilteredShiftsQuery($request);
        $shifts = $ctx['query']->get();
        $settings = BranchContext::storeProfile();

        $rows = [];
        foreach ($shifts as $idx => $s) {
            $ackStatus = '-';
            if ($s->hasOverage()) {
                $ackStatus = $s->isOverageAcknowledged()
                    ? 'Sudah Diketahui (' . ($s->overageAcknowledgedBy?->name ?? 'Admin') . ' - ' . $s->overage_acknowledged_at->format('d/m/Y H:i') . ')'
                    : 'Belum Diketahui';
            }

            $rows[] = [
                $idx + 1,
                $s->user?->name ?? 'Kasir',
                $s->branch?->name ?? '-',
                $s->opened_at ? $s->opened_at->format('d/m/Y H:i') : '-',
                $s->closed_at ? $s->closed_at->format('d/m/Y H:i') : 'Masih Aktif',
                (float) $s->opening_cash,
                $s->closing_cash_system !== null ? (float) $s->closing_cash_system : 0.0,
                $s->closing_cash_actual !== null ? (float) $s->closing_cash_actual : 0.0,
                $s->difference !== null ? (float) $s->difference : 0.0,
                $s->status === 'open' ? 'Aktif' : 'Closed',
                $s->overage_reason ?? '-',
                $s->overage_notes ?? '-',
                $ackStatus,
                $s->notes ?? '-',
            ];
        }

        $periodLabel = ($ctx['start'] && $ctx['end'])
            ? $ctx['start']->format('d/m/Y') . ' s/d ' . $ctx['end']->format('d/m/Y')
            : 'Semua Waktu';

        $filterLabel = match ($ctx['filter']) {
            'overage' => 'Ada Uang Lebih (+)',
            'unacknowledged' => 'Uang Lebih Belum Diketahui',
            'shortage' => 'Ada Uang Kurang (-)',
            default => 'Semua Shift',
        };

        $dateSuffix = ($ctx['start'] && $ctx['end'])
            ? $ctx['start']->format('Ymd') . '-' . $ctx['end']->format('Ymd')
            : 'semua-waktu';

        return $this->excelExport->download("Rekap-Shift-Kasir-{$dateSuffix}.xlsx", [[
            'name' => 'Rekap Shift Kasir',
            'title' => strtoupper($settings['store_name']) . ' - REKAP SHIFT KASIR & SELISIH KAS',
            'subtitle' => "Periode: {$periodLabel} | Filter: {$filterLabel} | Dicetak: " . Carbon::now()->format('d/m/Y H:i'),
            'headers' => [
                'No', 'Petugas Kasir', 'Cabang', 'Waktu Buka', 'Waktu Tutup',
                'Modal Awal', 'Saldo Sistem', 'Fisik Nyata', 'Selisih Kas',
                'Status', 'Penyebab Uang Lebih', 'Keterangan Uang Lebih', 'Status Konfirmasi', 'Catatan Closing',
            ],
            'column_types' => [
                'int', 'text', 'text', 'center', 'center',
                'currency', 'currency', 'currency', 'currency',
                'center', 'text', 'text', 'text', 'text',
            ],
            'rows' => $rows,
            'totals' => [
                '', 'TOTAL', '', '', '',
                (float) $shifts->sum('opening_cash'),
                (float) $shifts->sum('closing_cash_system'),
                (float) $shifts->sum('closing_cash_actual'),
                (float) $shifts->sum('difference'),
                '', '', '', '', '',
            ],
        ]]);
    }

    public function current(Request $request)
    {
        $user = Auth::user();
        $shiftId = $request->query('shift_id');

        if ($shiftId) {
            $currentShift = CashShift::find($shiftId);
        } else {
            $currentShift = $user->currentOpenShift;
            // If admin or owner is viewing, allow seeing the latest active shift in the system
            if (!$currentShift && $user->hasRole(['super-admin', 'admin', 'owner'])) {
                $currentShift = CashShift::where('status', 'open')->latest('opened_at')->first();
            }
        }

        if (!$currentShift || $currentShift->status !== 'open') {
            return redirect()->route('cash-shifts.index')->with('info', 'Tidak ada sesi shift kasir aktif yang sedang berjalan.');
        }

        $summary = $this->cashService->calculateShiftSummary($currentShift);
        $transactions = CashTransaction::with('reference')
            ->where('cash_shift_id', $currentShift->id)
            ->latest()
            ->get();

        return view('cash-shifts.current', compact('currentShift', 'summary', 'transactions'));
    }

    public function openShift(Request $request)
    {
        $rawCash = $request->input('opening_cash');
        if (is_string($rawCash)) {
            $rawCash = str_replace(['Rp', 'rp', ' ', '.'], '', $rawCash);
            $rawCash = str_replace(',', '.', $rawCash);
            $request->merge(['opening_cash' => $rawCash]);
        }

        $validated = $request->validate([
            'opening_cash' => ['required', 'numeric', 'min:0'],
            'notes' => ['nullable', 'string'],
        ], [
            'opening_cash.required' => 'Nominal modal awal kas wajib diisi.',
        ]);

        try {
            $shift = $this->cashService->openShift(Auth::id(), (float) $validated['opening_cash'], $validated['notes'] ?? null);

            return redirect()->route('pos.index')->with('success', 'Sesi shift kasir berhasil dibuka dengan modal awal Rp ' . number_format($shift->opening_cash, 0, ',', '.') . '. Selamat bertugas!');
        } catch (Exception $e) {
            return back()->with('error', $e->getMessage());
        }
    }

    public function closeShift(Request $request)
    {
        // Sanitize closing_cash_actual if submitted with dots or currency formatting (e.g. "368.500" or "Rp 368.500")
        $rawCash = $request->input('closing_cash_actual');
        if (is_string($rawCash)) {
            $rawCash = str_replace(['Rp', 'rp', ' ', '.'], '', $rawCash);
            $rawCash = str_replace(',', '.', $rawCash);
            $request->merge(['closing_cash_actual' => $rawCash]);
        }

        $validated = $request->validate([
            'cash_shift_id' => ['nullable', 'exists:cash_shifts,id'],
            'closing_cash_actual' => ['required', 'numeric', 'min:0'],
            'notes' => ['nullable', 'string'],
            'overage_reason' => ['nullable', 'string', 'max:120'],
            'overage_notes' => ['nullable', 'string', 'max:500'],
        ], [
            'closing_cash_actual.required' => 'Penghitungan fisik uang tunai di laci wajib diisi.',
            'closing_cash_actual.numeric' => 'Nominal uang fisik harus berupa angka yang valid.',
        ]);

        $user = Auth::user();
        $shiftId = $request->input('cash_shift_id');

        if ($shiftId) {
            $currentShift = CashShift::where('id', $shiftId)->where('status', 'open')->first();
            // Non-admin can only close their own shift
            if ($currentShift && !$user->hasRole(['super-admin', 'admin', 'owner']) && $currentShift->user_id !== $user->id) {
                return redirect()->route('cash-shifts.index')->with('error', 'Anda tidak memiliki hak untuk menutup shift kasir ini.');
            }
        } else {
            $currentShift = $user->currentOpenShift;
            if (!$currentShift && $user->hasRole(['super-admin', 'admin', 'owner'])) {
                $currentShift = CashShift::where('status', 'open')->latest('opened_at')->first();
            }
        }

        if (!$currentShift) {
            return redirect()->route('cash-shifts.index')->with('error', 'Tidak ada sesi shift aktif yang dapat ditutup.');
        }

        try {
            $shift = $this->cashService->closeShift(
                $currentShift,
                (float) $validated['closing_cash_actual'],
                $validated['notes'] ?? null,
                $validated['overage_reason'] ?? null,
                $validated['overage_notes'] ?? null
            );

            $successMsg = 'Sesi shift kasir berhasil ditutup (Closing). Riwayat rekonsiliasi kas telah tersimpan rapi.';
            if ((float) $shift->difference > 0) {
                $successMsg .= ' Informasi uang lebih (+Rp ' . number_format((float) $shift->difference, 0, ',', '.') . ') telah tercatat dan diinformasikan ke Owner/Admin.';
            }

            return redirect()->route('cash-shifts.show', $shift->id)
                ->with('success', $successMsg);
        } catch (Exception $e) {
            return back()->with('error', 'Gagal menutup shift: ' . $e->getMessage());
        }
    }

    public function acknowledgeOverage(Request $request, CashShift $cashShift)
    {
        $user = Auth::user();
        if (!$user || !$user->hasRole(['super-admin', 'owner', 'admin'])) {
            abort(403, 'Hanya Owner, Super Admin, atau Admin yang dapat menandai informasi uang lebih shift.');
        }

        if (!$cashShift->hasOverage()) {
            return back()->with('info', 'Shift ini tidak memiliki catatan uang lebih.');
        }

        if (!$cashShift->isOverageAcknowledged()) {
            $cashShift->update([
                'overage_acknowledged_at' => Carbon::now(),
                'overage_acknowledged_by' => $user->id,
            ]);

            ActivityLogger::log(
                module: 'cash',
                action: 'updated',
                description: "Menandai informasi uang lebih Shift #{$cashShift->id} (+Rp " . number_format((float) $cashShift->difference, 0, ',', '.') . ') sudah diketahui',
                subject: $cashShift,
                newValues: ['overage_acknowledged_by' => $user->name],
                branchId: $cashShift->branch_id
            );
        }

        return back()->with('success', "Informasi uang lebih Shift #{$cashShift->id} telah ditandai sudah diketahui.");
    }

    public function show(CashShift $cashShift)
    {
        $cashShift->load([
            'user',
            'branch',
            'overageAcknowledgedBy',
            'sales' => fn ($q) => $q->with(['customer', 'details.product.unit', 'payments'])->orderBy('transaction_date', 'asc'),
            'transactions' => fn ($q) => $q->with('reference')->orderBy('transaction_date', 'asc'),
        ]);
        $summary = $this->cashService->calculateShiftSummary($cashShift);

        return view('cash-shifts.show', compact('cashShift', 'summary'));
    }

    public function downloadPdf(CashShift $cashShift)
    {
        $cashShift->load([
            'user',
            'branch',
            'overageAcknowledgedBy',
            'sales' => fn ($q) => $q->with(['customer', 'details.product.unit', 'payments'])->orderBy('transaction_date', 'asc'),
            'transactions' => fn ($q) => $q->with('reference')->orderBy('transaction_date', 'asc'),
        ]);
        $summary = $this->cashService->calculateShiftSummary($cashShift);
        $settings = BranchContext::storeProfile($cashShift->branch_id);

        $pdf = Pdf::loadView('cash-shifts.show_pdf', compact('cashShift', 'summary', 'settings'))
            ->setPaper('a4', 'portrait');

        $filename = 'Rekonsiliasi-Shift-' . $cashShift->id . '-' . $cashShift->opened_at->format('Ymd-Hi') . '.pdf';

        return $pdf->download($filename);
    }
}
