<?php

namespace App\Http\Controllers;

use App\Models\Customer;
use App\Models\Rental;
use App\Models\RentalItem;
use App\Models\RentalPackage;
use App\Services\ExcelExportService;
use App\Services\RentalService;
use App\Services\ReportService;
use App\Support\BranchContext;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Throwable;

class RentalController extends Controller
{
    public function __construct(
        protected RentalService $rentalService,
        protected ReportService $reportService,
        protected ExcelExportService $excelExport
    ) {}

    public function index(Request $request)
    {
        $query = Rental::with(['equipmentLines', 'materialLines', 'customer', 'user', 'sale'])
            ->latest('rental_date')
            ->latest('id');
        BranchContext::applyScope($query, 'branch_id');

        if ($search = trim((string) $request->input('search', ''))) {
            $query->where(function ($q) use ($search) {
                $q->where('rental_number', 'like', "%{$search}%")
                  ->orWhere('customer_name', 'like', "%{$search}%")
                  ->orWhere('customer_phone', 'like', "%{$search}%")
                  ->orWhere('package_name', 'like', "%{$search}%");
            });
        }

        if ($status = $request->input('status')) {
            if ($status === 'overdue') {
                $query->where('status', 'active')->where('due_date', '<', now());
            } else {
                $query->where('status', $status);
            }
        }

        if ($type = $request->input('type')) {
            $query->where('type', $type);
        }

        $rentals = $query->paginate(15)->withQueryString();

        $statBase = Rental::query();
        BranchContext::applyScope($statBase, 'branch_id');
        $activeCount = (clone $statBase)->where('status', 'active')->count();
        $overdueCount = (clone $statBase)->where('status', 'active')->where('due_date', '<', now())->count();
        $returnedCount = (clone $statBase)->where('status', 'returned')->count();

        return view('rentals.index', compact('rentals', 'activeCount', 'overdueCount', 'returnedCount'));
    }

    public function create()
    {
        $itemsQuery = RentalItem::where('is_active', true)->orderBy('name');
        BranchContext::applyScope($itemsQuery, 'branch_id');
        $rentalItems = $itemsQuery->get();

        $packagesQuery = RentalPackage::with(['materials.product.unit', 'items.item'])
            ->where('is_active', true)
            ->orderBy('name');
        BranchContext::applyScope($packagesQuery, 'branch_id');
        $packages = $packagesQuery->get();

        $customers = Customer::orderBy('name')->get(['id', 'code', 'name', 'phone']);

        return view('rentals.create', compact('rentalItems', 'packages', 'customers'));
    }

    public function store(Request $request)
    {
        $cleanMoney = fn ($v) => $v !== null && $v !== '' ? str_replace(['.', 'Rp', ' '], '', (string) $v) : null;

        $request->merge([
            'deposit_amount' => $cleanMoney($request->input('deposit_amount')) ?? '0',
            'paid_amount' => $cleanMoney($request->input('paid_amount')),
        ]);

        $validated = $request->validate([
            'type' => ['required', 'in:equipment_only,package'],
            'rental_package_id' => ['nullable', 'exists:rental_packages,id'],
            'customer_id' => ['nullable', 'exists:customers,id'],
            'customer_name' => ['nullable', 'string', 'max:150'],
            'customer_phone' => ['nullable', 'string', 'max:50'],
            'event_address' => ['nullable', 'string', 'max:500'],
            'rental_date' => ['required', 'date'],
            'due_date' => ['required', 'date', 'after_or_equal:rental_date'],
            'duration_days' => ['required', 'integer', 'min:1'],
            'deposit_amount' => ['nullable', 'numeric', 'min:0'],
            'paid_amount' => ['nullable', 'numeric', 'min:0'],
            'payment_method' => ['required', 'in:cash,transfer,qris'],
            'notes' => ['nullable', 'string', 'max:500'],
            'equipment' => ['nullable', 'array'],
            'equipment.*.rental_item_id' => ['nullable', 'exists:rental_items,id'],
            'equipment.*.qty' => ['nullable', 'integer', 'min:1'],
        ]);

        try {
            $rental = $this->rentalService->createRental($validated, (int) Auth::id());
        } catch (Throwable $e) {
            return back()->withInput()->with('error', 'Gagal membuat transaksi sewa: ' . $e->getMessage());
        }

        return redirect()
            ->route('rentals.show', $rental->id)
            ->with('success', "Transaksi Sewa Grill #{$rental->rental_number} berhasil dibuat.");
    }

    public function show(Rental $rental)
    {
        $rental->load(['equipmentLines.item', 'materialLines.product.unit', 'sale', 'customer', 'user', 'package']);

        return view('rentals.show', compact('rental'));
    }

    /**
     * Nota / Struk Gabungan untuk Pelanggan:
     * Menampilkan nama bahan & sewa alat (qty) TANPA harga per item dan TANPA baris/nominal jasa pelayanan.
     */
    public function receipt(Rental $rental)
    {
        $rental->load(['equipmentLines', 'materialLines', 'customer', 'user', 'branch']);
        $storeProfile = BranchContext::storeProfile();

        return view('rentals.receipt', compact('rental', 'storeProfile'));
    }

    public function processReturn(Request $request, Rental $rental)
    {
        $cleanMoney = fn ($v) => $v !== null && $v !== '' ? str_replace(['.', 'Rp', ' '], '', (string) $v) : '0';

        $request->merge([
            'late_fee' => $cleanMoney($request->input('late_fee')),
            'damage_fee' => $cleanMoney($request->input('damage_fee')),
            'extra_payment' => $cleanMoney($request->input('extra_payment')),
        ]);

        $validated = $request->validate([
            'lines' => ['required', 'array'],
            'lines.*.good_qty' => ['required', 'integer', 'min:0'],
            'lines.*.damaged_qty' => ['required', 'integer', 'min:0'],
            'lines.*.lost_qty' => ['required', 'integer', 'min:0'],
            'lines.*.condition_notes' => ['nullable', 'string', 'max:255'],
            'late_fee' => ['nullable', 'numeric', 'min:0'],
            'damage_fee' => ['nullable', 'numeric', 'min:0'],
            'extra_payment' => ['nullable', 'numeric', 'min:0'],
            'deposit_action' => ['nullable', 'in:return,forfeit'],
            'payment_method' => ['nullable', 'in:cash,transfer,qris'],
            'return_notes' => ['nullable', 'string', 'max:500'],
        ]);

        try {
            $this->rentalService->processReturn($rental, $validated, (int) Auth::id());
        } catch (Throwable $e) {
            return back()->with('error', 'Gagal memproses pengembalian: ' . $e->getMessage());
        }

        return redirect()
            ->route('rentals.show', $rental->id)
            ->with('success', "Pengembalian alat untuk sewa #{$rental->rental_number} berhasil dicatat.");
    }

    public function cancel(Rental $rental)
    {
        try {
            $this->rentalService->cancelRental($rental, (int) Auth::id());
        } catch (Throwable $e) {
            return back()->with('error', 'Gagal membatalkan sewa: ' . $e->getMessage());
        }

        return redirect()
            ->route('rentals.show', $rental->id)
            ->with('success', "Transaksi sewa #{$rental->rental_number} berhasil dibatalkan.");
    }

    /**
     * Laporan Penyewaan Grill (terpisah dari laporan penjualan produk).
     */
    public function report(Request $request)
    {
        $period = $request->input('period', 'this_month');
        [$start, $end] = $this->reportService->resolveDateRange($period, $request->input('start_date'), $request->input('end_date'));

        $data = $this->buildRentalReportData($start, $end, $request->input('status'));

        return view('rentals.report', array_merge($data, [
            'period' => $period,
            'start' => $start,
            'end' => $end,
            'statusFilter' => $request->input('status'),
        ]));
    }

    public function exportReportExcel(Request $request)
    {
        $period = $request->input('period', 'this_month');
        [$start, $end] = $this->reportService->resolveDateRange($period, $request->input('start_date'), $request->input('end_date'));
        $data = $this->buildRentalReportData($start, $end, $request->input('status'));
        $store = BranchContext::storeProfile();

        $rows = [];
        foreach ($data['rentals'] as $idx => $r) {
            $rows[] = [
                $idx + 1,
                $r->rental_number,
                $r->rental_date->format('d/m/Y H:i'),
                $r->due_date->format('d/m/Y H:i'),
                $r->type === 'package' ? ('Paket: ' . $r->package_name) : 'Sewa Alat Saja',
                $r->customer_name,
                strtoupper($r->status),
                (float) $r->material_total,
                (float) $r->rental_fee_total,
                (float) $r->service_fee_total,
                (float) ($r->late_fee + $r->damage_fee),
                (float) $r->grand_total,
                (float) $r->deposit_amount,
            ];
        }

        $s = $data['summary'];

        return $this->excelExport->download("Laporan-Penyewaan-Grill-{$start->format('Ymd')}-{$end->format('Ymd')}.xlsx", [[
            'name' => 'Laporan Sewa Grill',
            'title' => strtoupper($store['store_name']) . ' - LAPORAN PENYEWAAN ALAT GRILL',
            'subtitle' => "Periode: {$start->format('d/m/Y')} s/d {$end->format('d/m/Y')} | Dicetak: " . now()->format('d/m/Y H:i'),
            'headers' => ['No', 'No. Sewa', 'Tgl Sewa', 'Jatuh Tempo', 'Tipe', 'Pelanggan', 'Status', 'Bahan (di Penjualan)', 'Sewa Alat', 'Jasa Pelayanan', 'Denda', 'Total Transaksi', 'Deposit'],
            'column_types' => ['int', 'text', 'center', 'center', 'text', 'text', 'center', 'currency', 'currency', 'currency', 'currency', 'currency', 'currency'],
            'rows' => $rows,
            'totals' => ['', '', '', '', '', '', 'TOTAL', $s['material_total'], $s['rental_fee_total'], $s['service_fee_total'], $s['fees_total'], $s['grand_total'], $s['deposit_held']],
        ]]);
    }

    public function exportReportPdf(Request $request)
    {
        $period = $request->input('period', 'this_month');
        [$start, $end] = $this->reportService->resolveDateRange($period, $request->input('start_date'), $request->input('end_date'));
        $data = $this->buildRentalReportData($start, $end, $request->input('status'));
        $settings = BranchContext::storeProfile();

        $pdf = Pdf::loadView('rentals.report_pdf', array_merge($data, [
            'startDate' => $start,
            'endDate' => $end,
            'settings' => $settings,
        ]))->setPaper('a4', 'landscape');

        return $pdf->download("Laporan-Penyewaan-Grill-{$start->format('Ymd')}-{$end->format('Ymd')}.pdf");
    }

    private function buildRentalReportData($start, $end, ?string $statusFilter = null): array
    {
        $query = Rental::with(['equipmentLines', 'materialLines', 'sale', 'user'])
            ->whereBetween('rental_date', [$start, $end])
            ->where('status', '!=', 'cancelled')
            ->orderByDesc('rental_date');
        BranchContext::applyScope($query, 'branch_id');

        if ($statusFilter && in_array($statusFilter, ['active', 'returned'], true)) {
            $query->where('status', $statusFilter);
        }

        $rentals = $query->get();

        $summary = [
            'count' => $rentals->count(),
            'active_count' => $rentals->where('status', 'active')->count(),
            'material_total' => (float) $rentals->sum('material_total'),
            'rental_fee_total' => (float) $rentals->sum('rental_fee_total'),
            'service_fee_total' => (float) $rentals->sum('service_fee_total'),
            'fees_total' => (float) $rentals->sum(fn ($r) => (float) $r->late_fee + (float) $r->damage_fee),
            'non_sales_income' => (float) $rentals->sum(fn ($r) => (float) $r->rental_fee_total + (float) $r->service_fee_total + (float) $r->late_fee + (float) $r->damage_fee),
            'grand_total' => (float) $rentals->sum('grand_total'),
            'deposit_held' => (float) $rentals->where('deposit_status', 'held')->sum('deposit_amount'),
        ];

        return compact('rentals', 'summary');
    }
}
