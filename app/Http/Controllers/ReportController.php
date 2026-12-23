<?php

namespace App\Http\Controllers;

use App\Models\Category;
use App\Models\Customer;
use App\Models\MemberLevel;
use App\Models\Product;
use App\Models\Purchase;
use App\Models\Sale;
use App\Models\Setting;
use App\Models\Supplier;
use App\Models\User;
use App\Services\ExcelExportService;
use App\Services\ReportService;
use App\Support\BranchContext;
use Barryvdh\DomPDF\Facade\Pdf;
use Carbon\Carbon;
use Illuminate\Http\Request;

class ReportController extends Controller
{
    public function __construct(
        protected ReportService $reportService,
        protected ExcelExportService $excelExport
    ) {}

    public function sales(Request $request)
    {
        $period = $request->input('period', 'this_month');
        [$start, $end] = $this->reportService->resolveDateRange($period, $request->input('start_date'), $request->input('end_date'));

        $userId = $request->filled('user_id') ? (int) $request->input('user_id') : null;
        $customerId = $request->filled('customer_id') ? (int) $request->input('customer_id') : null;

        $reportData = $this->reportService->getSalesReport($start, $end, $userId, $customerId);

        $cashiers = User::whereHas('role', function ($q) {
            $q->whereIn('slug', ['kasir', 'admin', 'super-admin']);
        })->get();

        $customers = Customer::orderBy('name')->get();

        return view('reports.sales', [
            'sales' => $reportData['sales'],
            'summary' => $reportData['summary'],
            'period' => $period,
            'startDate' => $start,
            'endDate' => $end,
            'cashiers' => $cashiers,
            'customers' => $customers,
        ]);
    }

    public function exportSalesPdf(Request $request)
    {
        $period = $request->input('period', 'this_month');
        [$start, $end] = $this->reportService->resolveDateRange($period, $request->input('start_date'), $request->input('end_date'));

        $userId = $request->filled('user_id') ? (int) $request->input('user_id') : null;
        $customerId = $request->filled('customer_id') ? (int) $request->input('customer_id') : null;

        $reportData = $this->reportService->getSalesReport($start, $end, $userId, $customerId);

        $settings = $this->getStoreSettings();

        $pdf = Pdf::loadView('reports.sales_pdf', [
            'sales' => $reportData['sales'],
            'summary' => $reportData['summary'],
            'startDate' => $start,
            'endDate' => $end,
            'settings' => $settings,
        ])->setPaper('a4', 'landscape');

        $fileName = "Laporan-Penjualan-{$start->format('Ymd')}-{$end->format('Ymd')}.pdf";

        return $request->has('stream') ? $pdf->stream($fileName) : $pdf->download($fileName);
    }

    public function purchases(Request $request)
    {
        $period = $request->input('period', 'this_month');
        [$start, $end] = $this->reportService->resolveDateRange($period, $request->input('start_date'), $request->input('end_date'));

        $query = Purchase::with(['supplier', 'user'])
            ->whereBetween('purchase_date', [$start, $end]);

        if ($request->filled('supplier_id')) {
            $query->where('supplier_id', (int) $request->input('supplier_id'));
        }

        $purchases = $query->latest('purchase_date')->get();
        $totalPurchases = $purchases->sum('grand_total');
        $totalPaid = $purchases->sum('paid_amount');

        $suppliers = Supplier::orderBy('name')->get();

        return view('reports.purchases', compact('purchases', 'totalPurchases', 'totalPaid', 'period', 'start', 'end', 'suppliers'));
    }

    public function exportPurchasesPdf(Request $request)
    {
        $period = $request->input('period', 'this_month');
        [$start, $end] = $this->reportService->resolveDateRange($period, $request->input('start_date'), $request->input('end_date'));

        $query = Purchase::with(['supplier', 'user'])
            ->whereBetween('purchase_date', [$start, $end]);

        if ($request->filled('supplier_id')) {
            $query->where('supplier_id', (int) $request->input('supplier_id'));
        }

        $purchases = $query->latest('purchase_date')->get();
        $totalPurchases = $purchases->sum('grand_total');
        $totalPaid = $purchases->sum('paid_amount');

        $settings = $this->getStoreSettings();

        $pdf = Pdf::loadView('reports.purchases_pdf', [
            'purchases' => $purchases,
            'totalPurchases' => $totalPurchases,
            'totalPaid' => $totalPaid,
            'startDate' => $start,
            'endDate' => $end,
            'settings' => $settings,
        ])->setPaper('a4', 'landscape');

        $fileName = "Laporan-Pembelian-{$start->format('Ymd')}-{$end->format('Ymd')}.pdf";

        return $request->has('stream') ? $pdf->stream($fileName) : $pdf->download($fileName);
    }

    public function profitLoss(Request $request)
    {
        $period = $request->input('period', 'this_month');
        [$start, $end] = $this->reportService->resolveDateRange($period, $request->input('start_date'), $request->input('end_date'));

        $profitLoss = $this->reportService->getProfitLossReport($start, $end);
        $allocationData = $this->reportService->getProfitAllocationReport($start, $end);
        $bestSellers = $this->reportService->getBestSellers($start, $end, 10);

        return view('reports.profit_loss', [
            'profitLoss' => $profitLoss,
            'allocations' => $allocationData['allocations'],
            'allocationSummary' => $allocationData['summary'],
            'bestSellers' => $bestSellers,
            'period' => $period,
            'start' => $start,
            'end' => $end,
        ]);
    }

    public function exportProfitLossPdf(Request $request)
    {
        $period = $request->input('period', 'this_month');
        [$start, $end] = $this->reportService->resolveDateRange($period, $request->input('start_date'), $request->input('end_date'));

        $profitLoss = $this->reportService->getProfitLossReport($start, $end);
        $allocationData = $this->reportService->getProfitAllocationReport($start, $end);
        $bestSellers = $this->reportService->getBestSellers($start, $end, 10);

        $settings = $this->getStoreSettings();

        $pdf = Pdf::loadView('reports.profit_loss_pdf', [
            'profitLoss' => $profitLoss,
            'allocations' => $allocationData['allocations'],
            'allocationSummary' => $allocationData['summary'],
            'bestSellers' => $bestSellers,
            'startDate' => $start,
            'endDate' => $end,
            'settings' => $settings,
        ])->setPaper('a4', 'portrait');

        $fileName = "Laporan-Laba-Rugi-{$start->format('Ymd')}-{$end->format('Ymd')}.pdf";

        return $request->has('stream') ? $pdf->stream($fileName) : $pdf->download($fileName);
    }

    public function stock(Request $request)
    {
        $query = Product::with(['category', 'unit', 'branch'])->orderBy('name');
        BranchContext::applyScope($query);

        if ($request->filled('category_id')) {
            $query->where('category_id', (int) $request->input('category_id'));
        }

        $products = $query->get();

        $totalInventoryCogs = 0;
        $totalInventorySalesValue = 0;

        foreach ($products as $p) {
            $totalInventoryCogs += ($p->cost_price * $p->stock);
            $totalInventorySalesValue += ($p->selling_price * $p->stock);
        }

        $categories = Category::where('status', true)->orderBy('name')->get();

        return view('reports.stock', compact('products', 'totalInventoryCogs', 'totalInventorySalesValue', 'categories'));
    }

    public function exportStockPdf(Request $request)
    {
        $query = Product::with(['category', 'unit', 'branch'])->orderBy('name');
        BranchContext::applyScope($query);

        if ($request->filled('category_id')) {
            $query->where('category_id', (int) $request->input('category_id'));
        }

        $products = $query->get();

        $totalInventoryCogs = 0;
        $totalInventorySalesValue = 0;

        foreach ($products as $p) {
            $totalInventoryCogs += ($p->cost_price * $p->stock);
            $totalInventorySalesValue += ($p->selling_price * $p->stock);
        }

        $settings = $this->getStoreSettings();

        $pdf = Pdf::loadView('reports.stock_pdf', [
            'products' => $products,
            'totalInventoryCogs' => $totalInventoryCogs,
            'totalInventorySalesValue' => $totalInventorySalesValue,
            'settings' => $settings,
        ])->setPaper('a4', 'landscape');

        $fileName = "Laporan-Stok-Persediaan-" . now()->format('Ymd') . ".pdf";

        return $request->has('stream') ? $pdf->stream($fileName) : $pdf->download($fileName);
    }

    /**
     * 1. Laporan Stok (Penyusutan)
     */
    public function stockShrinkage(Request $request)
    {
        $period = $request->input('period', 'this_month');
        [$start, $end] = $this->reportService->resolveDateRange($period, $request->input('start_date'), $request->input('end_date'));

        $categoryId = $request->filled('category_id') ? (int) $request->input('category_id') : null;
        $reason = $request->input('reason');

        $data = $this->reportService->getStockShrinkageReport($start, $end, $categoryId, $reason);
        $categories = Category::where('status', true)->orderBy('name')->get();

        return view('reports.stock_shrinkage', [
            'records' => $data['records'],
            'summary' => $data['summary'],
            'period' => $period,
            'start' => $start,
            'end' => $end,
            'categories' => $categories,
        ]);
    }

    public function exportStockShrinkagePdf(Request $request)
    {
        $period = $request->input('period', 'this_month');
        [$start, $end] = $this->reportService->resolveDateRange($period, $request->input('start_date'), $request->input('end_date'));

        $categoryId = $request->filled('category_id') ? (int) $request->input('category_id') : null;
        $reason = $request->input('reason');

        $data = $this->reportService->getStockShrinkageReport($start, $end, $categoryId, $reason);
        $settings = $this->getStoreSettings();

        $pdf = Pdf::loadView('reports.stock_shrinkage_pdf', [
            'records' => $data['records'],
            'summary' => $data['summary'],
            'startDate' => $start,
            'endDate' => $end,
            'settings' => $settings,
        ])->setPaper('a4', 'landscape');

        $fileName = "Laporan-Penyusutan-Stok-{$start->format('Ymd')}-{$end->format('Ymd')}.pdf";

        return $request->has('stream') ? $pdf->stream($fileName) : $pdf->download($fileName);
    }

    /**
     * 2. Laporan Penjualan per Item Produk
     */
    public function salesByProduct(Request $request)
    {
        $period = $request->input('period', 'this_month');
        [$start, $end] = $this->reportService->resolveDateRange($period, $request->input('start_date'), $request->input('end_date'));

        $categoryId = $request->filled('category_id') ? (int) $request->input('category_id') : null;
        $search = $request->input('search');
        $sortBy = $request->input('sort_by', 'qty_desc');

        $data = $this->reportService->getSalesByProductReport($start, $end, $categoryId, $search, $sortBy);
        $categories = Category::where('status', true)->orderBy('name')->get();

        return view('reports.sales_by_product', [
            'products' => $data['products'],
            'summary' => $data['summary'],
            'period' => $period,
            'start' => $start,
            'end' => $end,
            'categories' => $categories,
            'search' => $search,
            'sortBy' => $sortBy,
        ]);
    }

    public function exportSalesByProductPdf(Request $request)
    {
        $period = $request->input('period', 'this_month');
        [$start, $end] = $this->reportService->resolveDateRange($period, $request->input('start_date'), $request->input('end_date'));

        $categoryId = $request->filled('category_id') ? (int) $request->input('category_id') : null;
        $search = $request->input('search');
        $sortBy = $request->input('sort_by', 'qty_desc');

        $data = $this->reportService->getSalesByProductReport($start, $end, $categoryId, $search, $sortBy);
        $settings = $this->getStoreSettings();

        $pdf = Pdf::loadView('reports.sales_by_product_pdf', [
            'products' => $data['products'],
            'summary' => $data['summary'],
            'startDate' => $start,
            'endDate' => $end,
            'settings' => $settings,
        ])->setPaper('a4', 'landscape');

        $fileName = "Laporan-Penjualan-per-Produk-{$start->format('Ymd')}-{$end->format('Ymd')}.pdf";

        return $request->has('stream') ? $pdf->stream($fileName) : $pdf->download($fileName);
    }

    /**
     * 3. Laporan Penjualan per Omset (Tren & Rekap Omset)
     */
    public function salesByTurnover(Request $request)
    {
        $period = $request->input('period', 'this_month');
        [$start, $end] = $this->reportService->resolveDateRange($period, $request->input('start_date'), $request->input('end_date'));

        $data = $this->reportService->getSalesByTurnoverReport($start, $end);

        return view('reports.sales_by_turnover', [
            'turnovers' => $data['turnovers'],
            'salesByDate' => $data['sales_by_date'] ?? [],
            'summary' => $data['summary'],
            'period' => $period,
            'start' => $start,
            'end' => $end,
        ]);
    }

    public function exportSalesByTurnoverPdf(Request $request)
    {
        $period = $request->input('period', 'this_month');
        [$start, $end] = $this->reportService->resolveDateRange($period, $request->input('start_date'), $request->input('end_date'));

        $data = $this->reportService->getSalesByTurnoverReport($start, $end);
        $settings = $this->getStoreSettings();

        $pdf = Pdf::loadView('reports.sales_by_turnover_pdf', [
            'turnovers' => $data['turnovers'],
            'summary' => $data['summary'],
            'startDate' => $start,
            'endDate' => $end,
            'settings' => $settings,
        ])->setPaper('a4', 'landscape');

        $fileName = "Laporan-Penjualan-per-Omset-{$start->format('Ymd')}-{$end->format('Ymd')}.pdf";

        return $request->has('stream') ? $pdf->stream($fileName) : $pdf->download($fileName);
    }

    /**
     * 4. Laporan Penjualan per Customer
     */
    public function salesByCustomer(Request $request)
    {
        $period = $request->input('period', 'this_month');
        [$start, $end] = $this->reportService->resolveDateRange($period, $request->input('start_date'), $request->input('end_date'));

        $search = $request->input('search');
        $customerId = $request->input('customer_id');
        $memberLevel = $request->input('member_level');
        $sortBy = $request->input('sort_by', 'total_desc');

        $data = $this->reportService->getSalesByCustomerReport($start, $end, $search, $sortBy, $customerId, $memberLevel);

        $allCustomers = Customer::select('id', 'code', 'name', 'phone', 'member_level')
            ->orderBy('name')
            ->get();
        $memberLevels = MemberLevel::allOrdered();

        return view('reports.sales_by_customer', [
            'customers' => $data['customers'],
            'salesByCustomer' => $data['sales_by_customer'] ?? [],
            'summary' => $data['summary'],
            'period' => $period,
            'start' => $start,
            'end' => $end,
            'search' => $search,
            'customerId' => $customerId,
            'memberLevel' => $memberLevel,
            'memberLevels' => $memberLevels,
            'allCustomers' => $allCustomers,
            'sortBy' => $sortBy,
        ]);
    }

    public function exportSalesByCustomerPdf(Request $request)
    {
        $period = $request->input('period', 'this_month');
        [$start, $end] = $this->reportService->resolveDateRange($period, $request->input('start_date'), $request->input('end_date'));

        $search = $request->input('search');
        $customerId = $request->input('customer_id');
        $memberLevel = $request->input('member_level');
        $sortBy = $request->input('sort_by', 'total_desc');

        $data = $this->reportService->getSalesByCustomerReport($start, $end, $search, $sortBy, $customerId, $memberLevel);
        $settings = $this->getStoreSettings();

        $selectedCustomerName = null;
        if ($customerId === 'umum' || $customerId === 'non-member') {
            $selectedCustomerName = 'Pelanggan Umum (Non-Member)';
        } elseif ($customerId) {
            $c = Customer::find($customerId);
            if ($c) {
                $selectedCustomerName = "{$c->name} ({$c->code})";
            }
        } elseif ($search) {
            $selectedCustomerName = "Pencarian: \"{$search}\"";
        }

        $selectedMemberLevelName = $this->resolveMemberLevelFilterLabel($memberLevel);

        $pdf = Pdf::loadView('reports.sales_by_customer_pdf', [
            'customers' => $data['customers'],
            'summary' => $data['summary'],
            'startDate' => $start,
            'endDate' => $end,
            'settings' => $settings,
            'selectedCustomerName' => $selectedCustomerName,
            'selectedMemberLevelName' => $selectedMemberLevelName,
        ])->setPaper('a4', 'landscape');

        $fileName = "Laporan-Penjualan-per-Customer-{$start->format('Ymd')}-{$end->format('Ymd')}.pdf";

        return $request->has('stream') ? $pdf->stream($fileName) : $pdf->download($fileName);
    }

    /**
     * 5. Laporan Keuangan Cash & TF (Kas & Bank)
     */
    public function financeCashBank(Request $request)
    {
        $period = $request->input('period', 'this_month');
        [$start, $end] = $this->reportService->resolveDateRange($period, $request->input('start_date'), $request->input('end_date'));

        $data = $this->reportService->getCashAndBankFinanceReport($start, $end);

        return view('reports.finance_cash_bank', [
            'salesByMethod' => $data['sales_by_method'],
            'transactionsByMethod' => $data['transactions_by_method'] ?? [],
            'cashLogs' => $data['cash_logs'],
            'summary' => $data['summary'],
            'period' => $period,
            'start' => $start,
            'end' => $end,
        ]);
    }

    public function exportFinanceCashBankPdf(Request $request)
    {
        $period = $request->input('period', 'this_month');
        [$start, $end] = $this->reportService->resolveDateRange($period, $request->input('start_date'), $request->input('end_date'));

        $data = $this->reportService->getCashAndBankFinanceReport($start, $end);
        $settings = $this->getStoreSettings();

        $pdf = Pdf::loadView('reports.finance_cash_bank_pdf', [
            'salesByMethod' => $data['sales_by_method'],
            'cashLogs' => $data['cash_logs'],
            'summary' => $data['summary'],
            'startDate' => $start,
            'endDate' => $end,
            'settings' => $settings,
        ])->setPaper('a4', 'portrait');

        $fileName = "Laporan-Keuangan-Cash-TF-{$start->format('Ymd')}-{$end->format('Ymd')}.pdf";

        return $request->has('stream') ? $pdf->stream($fileName) : $pdf->download($fileName);
    }

    /**
     * 6. Laporan Penjualan per Kasir
     */
    public function salesByCashier(Request $request)
    {
        $period = $request->input('period', 'this_month');
        [$start, $end] = $this->reportService->resolveDateRange($period, $request->input('start_date'), $request->input('end_date'));

        $userId = $request->filled('user_id') ? (int) $request->input('user_id') : null;

        $data = $this->reportService->getSalesByCashierReport($start, $end, $userId);

        $cashiers = User::whereHas('role', function ($q) {
            $q->whereIn('slug', ['kasir', 'admin', 'super-admin']);
        })->get();

        return view('reports.sales_by_cashier', [
            'cashiers' => $data['cashiers'],
            'salesByCashier' => $data['sales_by_cashier'] ?? [],
            'summary' => $data['summary'],
            'period' => $period,
            'start' => $start,
            'end' => $end,
            'cashierList' => $cashiers,
            'selectedUserId' => $userId,
        ]);
    }

    public function exportSalesByCashierPdf(Request $request)
    {
        $period = $request->input('period', 'this_month');
        [$start, $end] = $this->reportService->resolveDateRange($period, $request->input('start_date'), $request->input('end_date'));

        $userId = $request->filled('user_id') ? (int) $request->input('user_id') : null;

        $data = $this->reportService->getSalesByCashierReport($start, $end, $userId);
        $settings = $this->getStoreSettings();

        $pdf = Pdf::loadView('reports.sales_by_cashier_pdf', [
            'cashiers' => $data['cashiers'],
            'summary' => $data['summary'],
            'startDate' => $start,
            'endDate' => $end,
            'settings' => $settings,
        ])->setPaper('a4', 'landscape');

        $fileName = "Laporan-Penjualan-per-Kasir-{$start->format('Ymd')}-{$end->format('Ymd')}.pdf";

        return $request->has('stream') ? $pdf->stream($fileName) : $pdf->download($fileName);
    }

    /**
     * 7. Laporan Pendapatan Harian (Penjualan, Pembayaran Real Kios, Cash/TF/QRIS/Credit, Modal, Laba Kotor)
     */
    public function income(Request $request)
    {
        $period = $request->input('period', 'this_month');
        [$start, $end] = $this->reportService->resolveDateRange($period, $request->input('start_date'), $request->input('end_date'));

        $data = $this->reportService->getIncomeReport($start, $end);

        return view('reports.income', [
            'records' => $data['records'],
            'repaymentsByDate' => $data['repayments_by_date'] ?? [],
            'summary' => $data['summary'],
            'period' => $period,
            'start' => $start,
            'end' => $end,
        ]);
    }

    public function incomeDetail(Request $request, string $type)
    {
        $period = $request->input('period', 'this_month');
        [$start, $end] = $this->reportService->resolveDateRange($period, $request->input('start_date'), $request->input('end_date'));

        $detail = $this->reportService->getIncomeDetail($start, $end, $type);

        return view('reports.income_detail', [
            'type' => $type,
            'salesRows' => $detail['sales_rows'],
            'realPaymentRows' => $detail['real_payment_rows'],
            'creditRows' => $detail['credit_rows'],
            'summary' => $detail['summary'],
            'period' => $period,
            'start' => $start,
            'end' => $end,
        ]);
    }

    public function exportIncomePdf(Request $request)
    {
        $period = $request->input('period', 'this_month');
        [$start, $end] = $this->reportService->resolveDateRange($period, $request->input('start_date'), $request->input('end_date'));

        $data = $this->reportService->getIncomeReport($start, $end);
        $settings = $this->getStoreSettings();

        $pdf = Pdf::loadView('reports.income_pdf', [
            'records' => $data['records'],
            'summary' => $data['summary'],
            'startDate' => $start,
            'endDate' => $end,
            'settings' => $settings,
        ])->setPaper('a4', 'landscape');

        $fileName = "Laporan-Pendapatan-{$start->format('Ymd')}-{$end->format('Ymd')}.pdf";

        return $request->has('stream') ? $pdf->stream($fileName) : $pdf->download($fileName);
    }

    /**
     * 8. Laporan Alokasi Laba Kotor (Pembagian % Pos SDM, Laba Bersih, Manajemen Resiko, Gudang, Transportasi, Marketing, ADM, Peralatan, Pajak)
     */
    public function profitAllocation(Request $request)
    {
        $period = $request->input('period', 'this_month');
        [$start, $end] = $this->reportService->resolveDateRange($period, $request->input('start_date'), $request->input('end_date'));

        $data = $this->reportService->getProfitAllocationReport($start, $end);

        return view('reports.profit_allocation', [
            'allocations' => $data['allocations'],
            'summary' => $data['summary'],
            'period' => $period,
            'start' => $start,
            'end' => $end,
        ]);
    }

    public function saveProfitAllocationCredits(Request $request)
    {
        $period = $request->input('period', 'this_month');
        [$start, $end] = $this->reportService->resolveDateRange($period, $request->input('start_date'), $request->input('end_date'));

        $rawCredits = $request->input('credits', []);
        $cleanCredits = [];

        foreach (\App\Services\ReportService::getProfitAllocationItems() as $item) {
            $key = $item['key'];
            $val = $rawCredits[$key] ?? 0;
            if (is_string($val)) {
                $val = str_replace(['Rp', 'rp', ' ', '.'], '', $val);
                $val = str_replace(',', '.', $val);
            }
            $cleanCredits[$key] = max(0.0, (float) $val);
        }

        $settingKey = \App\Services\ReportService::profitAllocationSettingKey($start, $end);
        Setting::set($settingKey, json_encode($cleanCredits), 'reports', "Kredit Alokasi Laba {$start->format('Y-m-d')} s/d {$end->format('Y-m-d')}");

        $targetRoute = $request->input('redirect_to') === 'profit-loss'
            ? 'reports.profit-loss'
            : 'reports.profit-allocation';

        return redirect()->route($targetRoute, [
            'period' => $period,
            'start_date' => $start->format('Y-m-d'),
            'end_date' => $end->format('Y-m-d'),
        ])->with('success', 'Data realisasi Kredit Alokasi Laba Kotor berhasil disimpan.');
    }

    public function exportProfitAllocationPdf(Request $request)
    {
        $period = $request->input('period', 'this_month');
        [$start, $end] = $this->reportService->resolveDateRange($period, $request->input('start_date'), $request->input('end_date'));

        $data = $this->reportService->getProfitAllocationReport($start, $end);
        $settings = $this->getStoreSettings();

        $pdf = Pdf::loadView('reports.profit_allocation_pdf', [
            'allocations' => $data['allocations'],
            'summary' => $data['summary'],
            'startDate' => $start,
            'endDate' => $end,
            'settings' => $settings,
        ])->setPaper('a4', 'portrait');

        $fileName = "Laporan-Alokasi-Laba-{$start->format('Ymd')}-{$end->format('Ymd')}.pdf";

        return $request->has('stream') ? $pdf->stream($fileName) : $pdf->download($fileName);
    }

    private function resolveMemberLevelFilterLabel(?string $memberLevel): ?string
    {
        if ($memberLevel === null || trim($memberLevel) === '') {
            return null;
        }
        $norm = strtolower(trim($memberLevel));
        if ($norm === 'umum' || $norm === 'non-member') {
            return 'Pelanggan Umum (Non-Member)';
        }
        if ($norm === 'all_members') {
            return 'Semua Member Terdaftar';
        }
        $lvl = MemberLevel::allOrdered()->firstWhere('slug', $norm);

        return $lvl ? $lvl->name : ucfirst($norm);
    }

    private function getStoreSettings(): array
    {
        return BranchContext::storeProfile();
    }

    /**
     * 1. Export Excel (.xlsx) - Laporan Penjualan Harian
     */
    public function exportSalesExcel(Request $request)
    {
        $period = $request->input('period', 'this_month');
        [$start, $end] = $this->reportService->resolveDateRange($period, $request->input('start_date'), $request->input('end_date'));

        $userId = $request->filled('user_id') ? (int) $request->input('user_id') : null;
        $customerId = $request->filled('customer_id') ? (int) $request->input('customer_id') : null;

        $data = $this->reportService->getSalesReport($start, $end, $userId, $customerId);
        $settings = $this->getStoreSettings();

        $rows = [];
        foreach ($data['sales'] as $idx => $sale) {
            $methodLabel = $sale->payment_method === 'split' && $sale->payments->isNotEmpty()
                ? 'SPLIT (' . $sale->payments->map(fn ($sp) => strtoupper($sp->payment_method) . ' ' . number_format((float) $sp->amount, 0, ',', '.'))->implode(' + ') . ')'
                : strtoupper((string) $sale->payment_method);

            $rows[] = [
                $idx + 1,
                $sale->invoice_number,
                $sale->transaction_date->format('d/m/Y H:i'),
                $sale->user?->name ?? 'Kasir',
                $sale->customer?->name ?? 'Umum',
                $methodLabel,
                strtoupper((string) $sale->payment_status),
                (float) $sale->subtotal,
                (float) $sale->discount_amount,
                (float) $sale->total_returned,
                (float) $sale->shipping_cost,
                (float) $sale->net_grand_total,
                (float) $sale->remaining_debt,
            ];
        }

        $s = $data['summary'];

        return $this->excelExport->download("Laporan-Penjualan-{$start->format('Ymd')}-{$end->format('Ymd')}.xlsx", [[
            'name' => 'Penjualan Harian',
            'title' => strtoupper($settings['store_name']) . ' - LAPORAN PENJUALAN HARIAN',
            'subtitle' => "Periode: {$start->format('d/m/Y')} s/d {$end->format('d/m/Y')} | Dicetak: " . now()->format('d/m/Y H:i'),
            'headers' => ['No', 'No. Invoice', 'Tanggal', 'Kasir', 'Pelanggan', 'Metode Bayar', 'Status Bayar', 'Subtotal', 'Diskon', 'Retur', 'Ongkir', 'Total Bersih', 'Sisa Hutang'],
            'column_types' => ['int', 'text', 'center', 'text', 'text', 'text', 'center', 'currency', 'currency', 'currency', 'currency', 'currency', 'currency'],
            'rows' => $rows,
            'totals' => ['', '', '', '', '', '', 'TOTAL', (float) $s['total_subtotal'], (float) $s['total_discount'], (float) $s['total_returns'], (float) $s['total_shipping'], (float) $s['total_grand_total'], (float) $data['sales']->sum('remaining_debt')],
        ]]);
    }

    /**
     * 2. Export Excel (.xlsx) - Laporan Penjualan per Produk
     */
    public function exportSalesByProductExcel(Request $request)
    {
        $period = $request->input('period', 'this_month');
        [$start, $end] = $this->reportService->resolveDateRange($period, $request->input('start_date'), $request->input('end_date'));

        $categoryId = $request->filled('category_id') ? (int) $request->input('category_id') : null;
        $search = $request->input('search');
        $sortBy = $request->input('sort_by', 'qty_desc');

        $data = $this->reportService->getSalesByProductReport($start, $end, $categoryId, $search, $sortBy);
        $settings = $this->getStoreSettings();

        $rows = [];
        foreach ($data['products'] as $idx => $p) {
            $rows[] = [
                $idx + 1,
                $p->sku,
                $p->product_name,
                $p->category_name,
                $p->unit_name,
                (float) $p->gross_qty,
                (float) $p->returned_qty,
                (float) $p->total_qty,
                (float) $p->total_sales,
                (float) $p->total_cogs,
                (float) $p->total_profit,
                round((float) $p->margin_percentage, 2),
            ];
        }

        $s = $data['summary'];

        return $this->excelExport->download("Laporan-Penjualan-per-Produk-{$start->format('Ymd')}-{$end->format('Ymd')}.xlsx", [[
            'name' => 'Penjualan per Produk',
            'title' => strtoupper($settings['store_name']) . ' - LAPORAN PENJUALAN PER PRODUK',
            'subtitle' => "Periode: {$start->format('d/m/Y')} s/d {$end->format('d/m/Y')} | Dicetak: " . now()->format('d/m/Y H:i'),
            'headers' => ['No', 'SKU', 'Nama Produk', 'Kategori', 'Satuan', 'Qty Terjual', 'Qty Retur', 'Qty Bersih', 'Omset Bersih', 'Total Modal (HPP)', 'Laba Kotor', 'Margin (%)'],
            'column_types' => ['int', 'text', 'text', 'text', 'center', 'decimal', 'decimal', 'decimal', 'currency', 'currency', 'currency', 'decimal'],
            'rows' => $rows,
            'totals' => ['', '', '', '', 'TOTAL', (float) $data['products']->sum('gross_qty'), (float) $s['overall_returned_qty'], (float) $s['overall_qty'], (float) $s['overall_sales'], (float) $s['overall_cogs'], (float) $s['overall_profit'], round((float) $s['overall_margin'], 2)],
        ]]);
    }

    /**
     * 3. Export Excel (.xlsx) - Laporan Penjualan per Omset
     */
    public function exportSalesByTurnoverExcel(Request $request)
    {
        $period = $request->input('period', 'this_month');
        [$start, $end] = $this->reportService->resolveDateRange($period, $request->input('start_date'), $request->input('end_date'));

        $data = $this->reportService->getSalesByTurnoverReport($start, $end);
        $settings = $this->getStoreSettings();

        $rows = [];
        foreach ($data['turnovers'] as $idx => $t) {
            $rows[] = [
                $idx + 1,
                Carbon::parse($t->date)->format('d/m/Y'),
                (int) $t->total_transactions,
                (float) $t->total_subtotal,
                (float) $t->total_discount,
                (float) $t->total_returns,
                (float) $t->total_tax,
                (float) $t->total_shipping,
                (float) $t->total_grand_total,
            ];
        }

        $s = $data['summary'];

        return $this->excelExport->download("Laporan-Penjualan-per-Omset-{$start->format('Ymd')}-{$end->format('Ymd')}.xlsx", [[
            'name' => 'Penjualan per Omset',
            'title' => strtoupper($settings['store_name']) . ' - LAPORAN PENJUALAN PER OMSET',
            'subtitle' => "Periode: {$start->format('d/m/Y')} s/d {$end->format('d/m/Y')} | Dicetak: " . now()->format('d/m/Y H:i'),
            'headers' => ['No', 'Tanggal', 'Jml Transaksi', 'Subtotal', 'Diskon', 'Retur', 'Pajak', 'Ongkir', 'Omset Bersih'],
            'column_types' => ['int', 'center', 'int', 'currency', 'currency', 'currency', 'currency', 'currency', 'currency'],
            'rows' => $rows,
            'totals' => ['', 'TOTAL', (int) $s['total_transactions'], (float) $s['total_subtotal'], (float) $s['total_discount'], (float) $s['total_returns'], (float) $s['total_tax'], (float) $s['total_shipping'], (float) $s['total_grand_total']],
        ]]);
    }

    /**
     * 4. Export Excel (.xlsx) - Laporan Penjualan per Customer
     */
    public function exportSalesByCustomerExcel(Request $request)
    {
        $period = $request->input('period', 'this_month');
        [$start, $end] = $this->reportService->resolveDateRange($period, $request->input('start_date'), $request->input('end_date'));

        $search = $request->input('search');
        $customerId = $request->input('customer_id');
        $memberLevel = $request->input('member_level');
        $sortBy = $request->input('sort_by', 'total_desc');

        $data = $this->reportService->getSalesByCustomerReport($start, $end, $search, $sortBy, $customerId, $memberLevel);
        $settings = $this->getStoreSettings();
        $levelLabel = $this->resolveMemberLevelFilterLabel($memberLevel);

        $rows = [];
        foreach ($data['customers'] as $idx => $c) {
            $rows[] = [
                $idx + 1,
                $c->customer_code,
                $c->customer_name,
                $c->customer_phone,
                $c->member_level_name ?? ($c->is_member ? 'Member' : 'Non-Member'),
                (int) $c->total_transactions,
                (float) $c->gross_spent,
                (float) $c->total_returns,
                (float) $c->total_spent,
                (float) $c->avg_per_transaction,
                $c->last_transaction_date ? $c->last_transaction_date->format('d/m/Y H:i') : '-',
            ];
        }

        $s = $data['summary'];
        $subtitle = "Periode: {$start->format('d/m/Y')} s/d {$end->format('d/m/Y')}"
            . ($levelLabel ? " | Level Member: {$levelLabel}" : '')
            . ' | Dicetak: ' . now()->format('d/m/Y H:i');

        return $this->excelExport->download("Laporan-Penjualan-per-Customer-{$start->format('Ymd')}-{$end->format('Ymd')}.xlsx", [[
            'name' => 'Penjualan per Customer',
            'title' => strtoupper($settings['store_name']) . ' - LAPORAN PENJUALAN PER CUSTOMER',
            'subtitle' => $subtitle,
            'headers' => ['No', 'Kode', 'Nama Customer', 'No. HP', 'Level Member', 'Jml Transaksi', 'Total Bruto', 'Total Retur', 'Total Belanja Bersih', 'Rata-rata / Transaksi', 'Transaksi Terakhir'],
            'column_types' => ['int', 'center', 'text', 'text', 'center', 'int', 'currency', 'currency', 'currency', 'currency', 'center'],
            'rows' => $rows,
            'totals' => ['', '', '', '', 'TOTAL', (int) $s['total_transactions'], (float) $data['customers']->sum('gross_spent'), (float) $s['total_returns'], (float) $s['total_spent'], '', ''],
        ]]);
    }

    /**
     * 5. Export Excel (.xlsx) - Laporan Penjualan per Kasir
     */
    public function exportSalesByCashierExcel(Request $request)
    {
        $period = $request->input('period', 'this_month');
        [$start, $end] = $this->reportService->resolveDateRange($period, $request->input('start_date'), $request->input('end_date'));

        $userId = $request->filled('user_id') ? (int) $request->input('user_id') : null;
        $data = $this->reportService->getSalesByCashierReport($start, $end, $userId);
        $settings = $this->getStoreSettings();

        $rows = [];
        foreach ($data['cashiers'] as $idx => $c) {
            $rows[] = [
                $idx + 1,
                $c->cashier_name,
                $c->cashier_username,
                $c->cashier_role,
                (int) $c->total_transactions,
                (float) $c->total_subtotal,
                (float) $c->total_discount,
                (float) $c->total_returns,
                (float) $c->total_grand_total,
                (float) $c->avg_per_transaction,
                round((float) $c->contribution_percentage, 2),
            ];
        }

        $s = $data['summary'];

        return $this->excelExport->download("Laporan-Penjualan-per-Kasir-{$start->format('Ymd')}-{$end->format('Ymd')}.xlsx", [[
            'name' => 'Penjualan per Kasir',
            'title' => strtoupper($settings['store_name']) . ' - LAPORAN PENJUALAN PER KASIR',
            'subtitle' => "Periode: {$start->format('d/m/Y')} s/d {$end->format('d/m/Y')} | Dicetak: " . now()->format('d/m/Y H:i'),
            'headers' => ['No', 'Nama Kasir', 'Username', 'Peran', 'Jml Transaksi', 'Subtotal', 'Diskon', 'Retur', 'Omset Bersih', 'Rata-rata / Transaksi', 'Kontribusi (%)'],
            'column_types' => ['int', 'text', 'text', 'center', 'int', 'currency', 'currency', 'currency', 'currency', 'currency', 'decimal'],
            'rows' => $rows,
            'totals' => ['', '', '', 'TOTAL', (int) $s['overall_transactions'], (float) $data['cashiers']->sum('total_subtotal'), (float) $data['cashiers']->sum('total_discount'), (float) $s['overall_returns'], (float) $s['overall_turnover'], (float) $s['avg_store_basket_size'], 100.0],
        ]]);
    }

    /**
     * 6. Export Excel (.xlsx) - Laporan Pendapatan Harian (2 Sheet: Laporan Pendapatan + Rincian Pelunasan Piutang)
     */
    public function exportIncomeExcel(Request $request)
    {
        $period = $request->input('period', 'this_month');
        [$start, $end] = $this->reportService->resolveDateRange($period, $request->input('start_date'), $request->input('end_date'));

        $data = $this->reportService->getIncomeReport($start, $end);
        $settings = $this->getStoreSettings();

        $rows = [];
        foreach ($data['records'] as $idx => $r) {
            $rows[] = [
                $idx + 1,
                Carbon::parse($r->date)->format('d/m/Y'),
                (int) $r->total_transactions,
                (float) $r->penjualan,
                (float) $r->pembayaran_real_kios,
                (float) $r->debt_repayment,
                (float) $r->cash,
                (float) $r->tf,
                (float) $r->qris,
                (float) $r->credit,
                (float) $r->modal,
                (float) $r->laba_kotor,
            ];
        }

        $repaymentRows = [];
        $repaymentNo = 1;
        foreach (($data['repayments_by_date'] ?? []) as $dateKey => $pmtList) {
            foreach ($pmtList as $pmt) {
                $allocText = $pmt->allocations
                    ->map(fn ($a) => ($a->sale?->invoice_number ?? '#' . $a->sale_id) . ' (Rp' . number_format((float) $a->amount, 0, ',', '.') . ')')
                    ->implode('; ');

                $repaymentRows[] = [
                    $repaymentNo++,
                    $pmt->payment_date ? $pmt->payment_date->format('d/m/Y') : Carbon::parse($dateKey)->format('d/m/Y'),
                    $pmt->payment_date ? $pmt->payment_date->format('H:i') : '-',
                    $pmt->payment_number,
                    $pmt->customer?->name ?? '-',
                    strtoupper((string) ($pmt->payment_method ?? 'cash')),
                    $allocText !== '' ? $allocText : '-',
                    $pmt->user?->name ?? 'Admin',
                    (float) $pmt->total_paid,
                    $pmt->notes ?? '-',
                ];
            }
        }

        $s = $data['summary'];

        return $this->excelExport->download("Laporan-Pendapatan-{$start->format('Ymd')}-{$end->format('Ymd')}.xlsx", [
            [
                'name' => 'Laporan Pendapatan',
                'title' => strtoupper($settings['store_name']) . ' - LAPORAN PENDAPATAN HARIAN',
                'subtitle' => "Periode: {$start->format('d/m/Y')} s/d {$end->format('d/m/Y')} | Dicetak: " . now()->format('d/m/Y H:i'),
                'headers' => ['No', 'Tanggal', 'Transaksi', 'Penjualan', 'Pembayaran Real Kios', 'Pelunasan Piutang', 'Cash', 'TF', 'QRIS', 'Credit / Piutang', 'Modal (HPP)', 'Laba Kotor'],
                'column_types' => ['int', 'center', 'int', 'currency', 'currency', 'currency', 'currency', 'currency', 'currency', 'currency', 'currency', 'currency'],
                'rows' => $rows,
                'totals' => ['', 'TOTAL', (int) $s['total_transactions'], (float) $s['total_penjualan'], (float) $s['total_pembayaran_real_kios'], (float) $s['total_debt_repayment'], (float) $s['total_cash'], (float) $s['total_tf'], (float) $s['total_qris'], (float) $s['total_credit'], (float) $s['total_modal'], (float) $s['total_laba_kotor']],
            ],
            [
                'name' => 'Rincian Pelunasan',
                'title' => strtoupper($settings['store_name']) . ' - RINCIAN PELUNASAN PIUTANG PELANGGAN',
                'subtitle' => "Periode: {$start->format('d/m/Y')} s/d {$end->format('d/m/Y')} | Dicetak: " . now()->format('d/m/Y H:i'),
                'headers' => ['No', 'Tanggal', 'Jam', 'No. Kwitansi', 'Pelanggan', 'Metode', 'Nota yang Dilunasi', 'Petugas', 'Nominal Pelunasan', 'Catatan'],
                'column_types' => ['int', 'center', 'center', 'text', 'text', 'center', 'text', 'text', 'currency', 'text'],
                'rows' => $repaymentRows,
                'totals' => ['', 'TOTAL PELUNASAN', '', '', '', '', '', '', (float) $s['total_debt_repayment'], ''],
            ],
        ]);
    }

    /**
     * 7. Export Excel (.xlsx) - Laporan Keuangan Cash & TF (2 Sheet: Ringkasan Metode Bayar & Mutasi Kas Laci)
     */
    public function exportFinanceCashBankExcel(Request $request)
    {
        $period = $request->input('period', 'this_month');
        [$start, $end] = $this->reportService->resolveDateRange($period, $request->input('start_date'), $request->input('end_date'));

        $data = $this->reportService->getCashAndBankFinanceReport($start, $end);
        $settings = $this->getStoreSettings();
        $s = $data['summary'];

        $methodRows = [];
        foreach ($data['sales_by_method'] as $idx => $m) {
            $methodRows[] = [
                $idx + 1,
                strtoupper((string) $m->payment_method),
                (int) $m->total_transactions,
                (float) $m->total_amount,
            ];
        }

        // Tambahan baris ringkasan kas & bank
        $methodRows[] = ['', '', '', ''];
        $methodRows[] = ['', 'Total Penjualan Tunai (Cash)', '', (float) $s['cash_sales']];
        $methodRows[] = ['', 'Total Penjualan Transfer (TF)', '', (float) $s['transfer_sales']];
        $methodRows[] = ['', 'Total Penjualan QRIS', '', (float) $s['qris_sales']];
        $methodRows[] = ['', 'Total Non-Tunai Lainnya', '', (float) $s['other_non_cash_sales']];
        $methodRows[] = ['', 'Kas Masuk Manual / Lainnya', '', (float) $s['cash_in']];
        $methodRows[] = ['', 'Kas Keluar (Biaya / Belanja / Ongkir)', '', (float) (-$s['cash_out'])];
        $methodRows[] = ['', 'Refund Retur Tunai', '', (float) (-$s['cash_refunds'])];
        $methodRows[] = ['', 'ESTIMASI SALDO BERSIH KAS LACI', '', (float) $s['net_cash_drawer']];

        $logRows = [];
        foreach ($data['cash_logs'] as $idx => $log) {
            $logRows[] = [
                $idx + 1,
                $log->transaction_date ? $log->transaction_date->format('d/m/Y H:i') : '-',
                $log->type === 'in' ? 'KAS MASUK (+)' : 'KAS KELUAR (-)',
                strtoupper((string) $log->category),
                $log->user?->name ?? 'Sistem',
                $log->description ?? '-',
                $log->type === 'in' ? (float) $log->amount : 0.0,
                $log->type === 'out' ? (float) $log->amount : 0.0,
            ];
        }

        return $this->excelExport->download("Laporan-Keuangan-Cash-TF-{$start->format('Ymd')}-{$end->format('Ymd')}.xlsx", [
            [
                'name' => 'Ringkasan Cash & TF',
                'title' => strtoupper($settings['store_name']) . ' - LAPORAN KEUANGAN CASH & TF',
                'subtitle' => "Periode: {$start->format('d/m/Y')} s/d {$end->format('d/m/Y')} | Dicetak: " . now()->format('d/m/Y H:i'),
                'headers' => ['No', 'Metode Pembayaran / Pos', 'Jml Transaksi', 'Nominal (Rp)'],
                'column_types' => ['int', 'text', 'int', 'currency'],
                'rows' => $methodRows,
                'totals' => ['', 'TOTAL DANA DITERIMA TOKO (NETTO)', '', (float) $s['total_store_funds_received']],
            ],
            [
                'name' => 'Mutasi Kas Laci',
                'title' => strtoupper($settings['store_name']) . ' - LOG MUTASI KAS LACI',
                'subtitle' => "Periode: {$start->format('d/m/Y')} s/d {$end->format('d/m/Y')}",
                'headers' => ['No', 'Tanggal & Jam', 'Tipe', 'Kategori', 'Petugas', 'Keterangan', 'Kas Masuk (+)', 'Kas Keluar (-)'],
                'column_types' => ['int', 'center', 'center', 'center', 'text', 'text', 'currency', 'currency'],
                'rows' => $logRows,
                'totals' => ['', '', '', '', '', 'TOTAL', (float) $s['cash_in'], (float) $s['cash_out']],
            ],
        ]);
    }

    /**
     * 8. Export Excel (.xlsx) - Laporan Laba Rugi & Alokasi Laba (2 Sheet)
     */
    public function exportProfitLossExcel(Request $request)
    {
        $period = $request->input('period', 'this_month');
        [$start, $end] = $this->reportService->resolveDateRange($period, $request->input('start_date'), $request->input('end_date'));

        $pl = $this->reportService->getProfitLossReport($start, $end);
        $allocData = $this->reportService->getProfitAllocationReport($start, $end);
        $settings = $this->getStoreSettings();

        $plRows = [
            ['PENDAPATAN', 'Penjualan Produk Kotor (Subtotal)', (float) $pl['total_subtotal']],
            ['PENDAPATAN', 'Potongan Diskon Penjualan', (float) (-$pl['total_discounts'])],
            ['PENDAPATAN', 'Retur Penjualan', (float) (-$pl['total_returns'])],
            ['PENDAPATAN', 'Pendapatan Penjualan Bersih', (float) $pl['total_product_revenue']],
            ['HPP', 'Harga Pokok Penjualan (HPP Kotor)', (float) (-$pl['gross_cogs'])],
            ['HPP', 'Pengembalian HPP dari Retur', (float) $pl['returned_cogs']],
            ['HPP', 'Total HPP Bersih', (float) (-$pl['total_cogs'])],
            ['MARGIN', 'Margin Produk Sebelum Beban & Penyusutan', (float) $pl['product_gross_profit']],
            ['BEBAN', 'Beban Operasional (Kas Keluar)', (float) (-$pl['expenses'])],
            ['BEBAN', 'Penyusutan & Kerugian Stok', (float) (-$pl['stock_shrinkage'])],
            ['BEBAN', 'Total Beban Operasional & Penyusutan', (float) (-$pl['total_expenses_and_shrinkage'])],
            ['LABA KOTOR', 'LABA KOTOR (GROSS PROFIT)', (float) $pl['gross_profit']],
            ['INFO', 'Uang Lebih Shift Kasir (' . (int) ($pl['cash_overage_shifts_count'] ?? 0) . ' Shift - Informasi Terpisah)', (float) ($pl['cash_overage'] ?? 0)],
            ['INFO', 'Voucher Terpakai (' . (int) ($pl['voucher_usage_count'] ?? 0) . ' Transaksi - Informasi Terpisah)', (float) ($pl['voucher_discount'] ?? 0)],
        ];

        $allocRows = [];
        foreach ($allocData['allocations'] as $idx => $al) {
            $alObj = (object) $al;
            $allocRows[] = [
                $idx + 1,
                $alObj->name,
                (float) $alObj->percentage,
                (float) $alObj->debit,
                (float) $alObj->credit,
                (float) ($alObj->balance ?? 0),
            ];
        }
        $alSum = $allocData['summary'];

        return $this->excelExport->download("Laporan-Laba-Rugi-{$start->format('Ymd')}-{$end->format('Ymd')}.xlsx", [
            [
                'name' => 'Laba Rugi',
                'title' => strtoupper($settings['store_name']) . ' - LAPORAN LABA RUGI (PROFIT & LOSS)',
                'subtitle' => "Periode: {$start->format('d/m/Y')} s/d {$end->format('d/m/Y')} | Dicetak: " . now()->format('d/m/Y H:i'),
                'headers' => ['Kategori', 'Komponen Laba Rugi', 'Nominal (Rp)'],
                'column_types' => ['center', 'text', 'currency'],
                'rows' => $plRows,
                'totals' => ['', 'LABA KOTOR (GROSS PROFIT)', (float) $pl['gross_profit']],
            ],
            [
                'name' => 'Alokasi Laba Kotor',
                'title' => strtoupper($settings['store_name']) . ' - ALOKASI PEMBAGIAN LABA KOTOR',
                'subtitle' => "Periode: {$start->format('d/m/Y')} s/d {$end->format('d/m/Y')} | Dasar Laba Kotor: Rp " . number_format((float) $alSum['gross_profit'], 0, ',', '.'),
                'headers' => ['No', 'Pos Alokasi', 'Persentase (%)', 'Debit (Alokasi)', 'Kredit (Terpakai)', 'Saldo Akhir'],
                'column_types' => ['int', 'text', 'decimal', 'currency', 'currency', 'currency'],
                'rows' => $allocRows,
                'totals' => ['', 'TOTAL ALOKASI', (float) $alSum['total_percentage'], (float) $alSum['total_debit'], (float) $alSum['total_credit'], (float) ($alSum['remaining_balance'] ?? 0)],
            ],
        ]);
    }

    /**
     * 9. Export Excel (.xlsx) - Laporan Stok Barang (Valuasi Aset)
     */
    public function exportStockExcel(Request $request)
    {
        $query = Product::with(['category', 'unit', 'branch'])->orderBy('name');
        BranchContext::applyScope($query);

        if ($request->filled('category_id')) {
            $query->where('category_id', (int) $request->input('category_id'));
        }

        $products = $query->get();
        $settings = $this->getStoreSettings();

        $rows = [];
        $totalStock = 0.0;
        $totalCogsVal = 0.0;
        $totalSalesVal = 0.0;

        foreach ($products as $idx => $p) {
            $cogsVal = (float) $p->cost_price * (float) $p->stock;
            $salesVal = (float) $p->selling_price * (float) $p->stock;
            $totalStock += (float) $p->stock;
            $totalCogsVal += $cogsVal;
            $totalSalesVal += $salesVal;

            $statusStok = $p->stock <= 0 ? 'Habis' : ($p->stock <= $p->min_stock ? 'Menipis' : 'Aman');

            $rows[] = [
                $idx + 1,
                $p->sku,
                $p->name,
                $p->category?->name ?? '-',
                $p->unit?->short_name ?? 'pcs',
                (float) $p->stock,
                (float) $p->min_stock,
                $statusStok,
                (float) $p->cost_price,
                (float) $p->selling_price,
                $cogsVal,
                $salesVal,
            ];
        }

        return $this->excelExport->download('Laporan-Stok-Barang-' . now()->format('Ymd') . '.xlsx', [[
            'name' => 'Valuasi Stok Barang',
            'title' => strtoupper($settings['store_name']) . ' - LAPORAN STOK & VALUASI ASET BARANG',
            'subtitle' => 'Per Tanggal: ' . now()->format('d/m/Y H:i'),
            'headers' => ['No', 'SKU', 'Nama Produk', 'Kategori', 'Satuan', 'Stok Saat Ini', 'Batas Min', 'Status Stok', 'HPP Satuan', 'Harga Jual', 'Nilai Aset (HPP)', 'Potensi Nilai Jual'],
            'column_types' => ['int', 'text', 'text', 'text', 'center', 'decimal', 'decimal', 'center', 'currency', 'currency', 'currency', 'currency'],
            'rows' => $rows,
            'totals' => ['', '', '', '', 'TOTAL', $totalStock, '', '', '', '', $totalCogsVal, $totalSalesVal],
        ]]);
    }

    /**
     * 10. Export Excel (.xlsx) - Laporan Penyusutan & Kerugian Stok
     */
    public function exportStockShrinkageExcel(Request $request)
    {
        $period = $request->input('period', 'this_month');
        [$start, $end] = $this->reportService->resolveDateRange($period, $request->input('start_date'), $request->input('end_date'));

        $categoryId = $request->filled('category_id') ? (int) $request->input('category_id') : null;
        $reason = $request->input('reason');

        $data = $this->reportService->getStockShrinkageReport($start, $end, $categoryId, $reason);
        $settings = $this->getStoreSettings();

        $rows = [];
        foreach ($data['records'] as $idx => $item) {
            $rows[] = [
                $idx + 1,
                $item->created_at->format('d/m/Y H:i'),
                $item->product?->sku ?? '-',
                $item->product?->name ?? 'Produk Dihapus',
                $item->product?->category?->name ?? '-',
                $item->product?->unit?->short_name ?? 'pcs',
                (float) $item->qty_out,
                (float) $item->cost_price,
                (float) $item->total_loss,
                $item->user?->name ?? 'Sistem',
                $item->notes ?? '-',
            ];
        }

        $s = $data['summary'];

        return $this->excelExport->download("Laporan-Penyusutan-Stok-{$start->format('Ymd')}-{$end->format('Ymd')}.xlsx", [[
            'name' => 'Penyusutan Stok',
            'title' => strtoupper($settings['store_name']) . ' - LAPORAN PENYUSUTAN & KERUGIAN STOK',
            'subtitle' => "Periode: {$start->format('d/m/Y')} s/d {$end->format('d/m/Y')} | Dicetak: " . now()->format('d/m/Y H:i'),
            'headers' => ['No', 'Tanggal & Waktu', 'SKU', 'Nama Produk', 'Kategori', 'Satuan', 'Qty Menyusut', 'HPP Satuan', 'Total Kerugian (HPP)', 'Petugas', 'Keterangan'],
            'column_types' => ['int', 'center', 'text', 'text', 'text', 'center', 'decimal', 'currency', 'currency', 'text', 'text'],
            'rows' => $rows,
            'totals' => ['', '', '', '', '', 'TOTAL', (float) $s['total_items'], '', (float) $s['total_loss'], '', ''],
        ]]);
    }

    /**
     * 11. Export Excel (.xlsx) - Laporan Pembelian (PO)
     */
    public function exportPurchasesExcel(Request $request)
    {
        $period = $request->input('period', 'this_month');
        [$start, $end] = $this->reportService->resolveDateRange($period, $request->input('start_date'), $request->input('end_date'));

        $query = Purchase::with(['supplier', 'user', 'details'])
            ->whereBetween('purchase_date', [$start, $end]);

        if ($request->filled('supplier_id')) {
            $query->where('supplier_id', (int) $request->input('supplier_id'));
        }

        $purchases = $query->latest('purchase_date')->get();
        $settings = $this->getStoreSettings();

        $rows = [];
        $totalOrdered = 0;
        $totalReceived = 0;
        $totalRemaining = 0;
        $totalGrand = 0.0;
        $totalPaid = 0.0;
        $totalDebt = 0.0;

        foreach ($purchases as $idx => $po) {
            $ordered = $po->total_ordered_qty;
            $received = $po->total_received_qty;
            $remaining = $po->total_remaining_qty;
            $debt = (float) $po->remaining_debt;

            $totalOrdered += $ordered;
            $totalReceived += $received;
            $totalRemaining += $remaining;
            $totalGrand += (float) $po->grand_total;
            $totalPaid += (float) $po->paid_amount;
            $totalDebt += $debt;

            $rows[] = [
                $idx + 1,
                $po->purchase_number,
                $po->purchase_date->format('d/m/Y'),
                $po->supplier?->name ?? '-',
                $po->user?->name ?? 'Owner',
                strtoupper((string) $po->payment_method),
                strtoupper((string) $po->payment_status),
                $po->receive_status_label,
                $ordered,
                $received,
                $remaining,
                (float) $po->grand_total,
                (float) $po->paid_amount,
                $debt,
            ];
        }

        return $this->excelExport->download("Laporan-Pembelian-{$start->format('Ymd')}-{$end->format('Ymd')}.xlsx", [[
            'name' => 'Laporan Pembelian',
            'title' => strtoupper($settings['store_name']) . ' - LAPORAN PEMBELIAN SUPPLIER (PO)',
            'subtitle' => "Periode: {$start->format('d/m/Y')} s/d {$end->format('d/m/Y')} | Dicetak: " . now()->format('d/m/Y H:i'),
            'headers' => ['No', 'No. PO', 'Tanggal PO', 'Supplier', 'Dicatat Oleh', 'Metode Bayar', 'Status Bayar', 'Status Gudang', 'Qty Beli', 'Diambil Gudang', 'Sisa di Owner', 'Grand Total', 'Dibayarkan', 'Sisa Hutang'],
            'column_types' => ['int', 'text', 'center', 'text', 'text', 'center', 'center', 'center', 'int', 'int', 'int', 'currency', 'currency', 'currency'],
            'rows' => $rows,
            'totals' => ['', '', '', '', '', '', '', 'TOTAL', $totalOrdered, $totalReceived, $totalRemaining, $totalGrand, $totalPaid, $totalDebt],
        ]]);
    }
}
