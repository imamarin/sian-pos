<?php

namespace App\Http\Controllers;

use App\Models\CashShift;
use App\Models\CashTransaction;
use App\Services\CashService;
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
        protected CashService $cashService
    ) {}

    public function index(Request $request)
    {
        $user = Auth::user();
        $filter = $request->input('filter', 'all');

        $baseQuery = CashShift::query();
        BranchContext::applyScope($baseQuery);

        // Non-superadmin / non-owner / non-admin can only see their own shifts
        if (!$user->hasRole(['super-admin', 'admin', 'owner'])) {
            $baseQuery->where('user_id', $user->id);
        }

        // Ringkasan uang lebih shift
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

        $shifts = $query->paginate(15)->withQueryString();
        $currentShift = $user->currentOpenShift;

        return view('cash-shifts.index', compact('shifts', 'currentShift', 'filter', 'overageStats'));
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
