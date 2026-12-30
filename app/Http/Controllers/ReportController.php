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

        if (config('features.grill_rental', false)) {
            $plRows[] = ['INFO', 'Pendapatan Sewa Alat Grill (' . (int) ($pl['rental_count'] ?? 0) . ' Transaksi - Informasi Terpisah)', (float) ($pl['rental_equipment_income'] ?? 0)];
            $plRows[] = ['INFO', 'Pendapatan Jasa Pelayanan Grill (Informasi Terpisah)', (float) ($pl['rental_service_income'] ?? 0)];
            $plRows[] = ['INFO', 'Denda Sewa Alat Grill (Informasi Terpisah)', (float) ($pl['rental_penalty_income'] ?? 0)];
        }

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

    /**
     * Ekspor Excel/PDF detail transaksi dari modal Laporan Penjualan per Omset (per tanggal).
     */
    public function exportSalesByTurnoverDetail(Request $request)
    {
        $request->validate([
            'date' => ['required', 'date'],
            'format' => ['nullable', 'in:excel,pdf'],
        ]);

        $date = Carbon::parse($request->input('date'));
        $dateKey = $date->format('Y-m-d');
        $format = $request->input('format', 'excel');

        $data = $this->reportService->getSalesByTurnoverReport($date->copy()->startOfDay(), $date->copy()->endOfDay());
        $sales = collect($data['sales_by_date'][$dateKey] ?? []);

        $rows = $sales->map(fn (Sale $sale) => $this->normalizeDetailSaleForExport($sale))->values()->all();
        $totalAmount = array_sum(array_column($rows, 'amount'));

        return $this->exportDetailSalesModalResponse(
            format: $format,
            fileBase: "Detail-Omset-{$date->format('Ymd')}",
            title: 'Detail Penjualan — ' . $date->translatedFormat('d F Y'),
            subtitle: 'Laporan Penjualan per Omset | Tanggal: ' . $date->format('d/m/Y'),
            rows: $rows,
            totalLabel: 'Total Nominal Tanggal Ini',
            totalAmount: $totalAmount,
            isPaymentMethodMode: false
        );
    }

    /**
     * Ekspor Excel/PDF detail transaksi dari modal Laporan Penjualan per Customer.
     */
    public function exportSalesByCustomerDetail(Request $request)
    {
        $request->validate([
            'customer_key' => ['required', 'string'],
            'format' => ['nullable', 'in:excel,pdf'],
        ]);

        $period = $request->input('period', 'this_month');
        [$start, $end] = $this->reportService->resolveDateRange($period, $request->input('start_date'), $request->input('end_date'));
        $format = $request->input('format', 'excel');
        $customerKey = (string) $request->input('customer_key');

        $isUmum = $customerKey === 'umum' || $customerKey === 'non-member';
        $customerIdParam = $isUmum ? 'umum' : (is_numeric($customerKey) ? (int) $customerKey : null);
        $customer = (!$isUmum && is_numeric($customerKey)) ? Customer::find((int) $customerKey) : null;
        $customerName = $isUmum ? 'Pelanggan Umum (Non-Member)' : ($customer?->name ?? 'Pelanggan');
        $safeSlug = \Illuminate\Support\Str::slug($customerName) ?: 'customer';

        $data = $this->reportService->getSalesByCustomerReport($start, $end, null, 'total_desc', $customerIdParam);
        $lookupKey = $isUmum ? 'umum' : (string) $customerIdParam;
        $sales = collect($data['sales_by_customer'][$lookupKey] ?? []);

        $rows = $sales->map(fn (Sale $sale) => $this->normalizeDetailSaleForExport($sale))->values()->all();
        $totalAmount = array_sum(array_column($rows, 'amount'));

        $metaParts = ["Periode: {$start->format('d/m/Y')} s/d {$end->format('d/m/Y')}"];
        if ($customer?->code) {
            $metaParts[] = "ID: {$customer->code}";
        }
        if ($customer?->phone) {
            $metaParts[] = "HP: {$customer->phone}";
        }

        return $this->exportDetailSalesModalResponse(
            format: $format,
            fileBase: "Detail-Penjualan-Customer-{$safeSlug}-{$start->format('Ymd')}-{$end->format('Ymd')}",
            title: "Detail Penjualan — {$customerName}",
            subtitle: implode(' | ', $metaParts),
            rows: $rows,
            totalLabel: 'Total Belanja Bersih Pelanggan',
            totalAmount: $totalAmount,
            isPaymentMethodMode: false
        );
    }

    /**
     * Ekspor Excel/PDF detail transaksi dari modal Laporan Penjualan per Kasir.
     */
    public function exportSalesByCashierDetail(Request $request)
    {
        $request->validate([
            'user_id' => ['required', 'integer'],
            'format' => ['nullable', 'in:excel,pdf'],
        ]);

        $period = $request->input('period', 'this_month');
        [$start, $end] = $this->reportService->resolveDateRange($period, $request->input('start_date'), $request->input('end_date'));
        $format = $request->input('format', 'excel');
        $userId = (int) $request->input('user_id');

        $cashier = User::with('role')->find($userId);
        $cashierName = $cashier?->name ?? "Kasir #{$userId}";
        $safeSlug = \Illuminate\Support\Str::slug($cashierName) ?: "kasir-{$userId}";

        $data = $this->reportService->getSalesByCashierReport($start, $end, $userId);
        $sales = collect($data['sales_by_cashier'][(string) $userId] ?? []);

        $rows = $sales->map(fn (Sale $sale) => $this->normalizeDetailSaleForExport($sale))->values()->all();
        $totalAmount = array_sum(array_column($rows, 'amount'));

        $metaParts = ["Periode: {$start->format('d/m/Y')} s/d {$end->format('d/m/Y')}"];
        if ($cashier?->role?->name) {
            $metaParts[] = "Role: {$cashier->role->name}";
        }
        if ($cashier?->username) {
            $metaParts[] = "@{$cashier->username}";
        }

        return $this->exportDetailSalesModalResponse(
            format: $format,
            fileBase: "Detail-Penjualan-Kasir-{$safeSlug}-{$start->format('Ymd')}-{$end->format('Ymd')}",
            title: "Detail Penjualan — {$cashierName}",
            subtitle: implode(' | ', $metaParts),
            rows: $rows,
            totalLabel: 'Total Omset Bersih Kasir',
            totalAmount: $totalAmount,
            isPaymentMethodMode: false
        );
    }

    /**
     * Ekspor Excel/PDF detail transaksi dari modal Laporan Keuangan Cash & Transfer (per metode pembayaran).
     */
    public function exportFinanceCashBankDetail(Request $request)
    {
        $request->validate([
            'payment_method' => ['required', 'string', 'max:50'],
            'format' => ['nullable', 'in:excel,pdf'],
        ]);

        $period = $request->input('period', 'this_month');
        [$start, $end] = $this->reportService->resolveDateRange($period, $request->input('start_date'), $request->input('end_date'));
        $format = $request->input('format', 'excel');
        $methodKey = (string) $request->input('payment_method');
        $methodLabel = strtoupper($methodKey);
        $safeSlug = \Illuminate\Support\Str::slug($methodKey) ?: 'metode';

        $data = $this->reportService->getCashAndBankFinanceReport($start, $end);
        $entries = collect($data['transactions_by_method'][$methodKey] ?? []);

        $rows = $entries->map(function ($entry) use ($methodLabel) {
            $sale = $entry->sale;
            $base = $this->normalizeDetailSaleForExport($sale, false);
            $base['payment_method'] = $methodLabel;
            $base['amount'] = (float) $entry->amount;
            $base['returned_amount'] = 0.0;
            $base['is_split'] = (bool) $entry->is_split;
            $base['split_note'] = (string) ($entry->split_note ?? '');

            return $base;
        })->values()->all();

        $totalAmount = array_sum(array_column($rows, 'amount'));

        return $this->exportDetailSalesModalResponse(
            format: $format,
            fileBase: "Detail-Pembayaran-{$safeSlug}-{$start->format('Ymd')}-{$end->format('Ymd')}",
            title: "Detail Transaksi Metode {$methodLabel}",
            subtitle: "Laporan Keuangan Cash & Transfer | Periode: {$start->format('d/m/Y')} s/d {$end->format('d/m/Y')}",
            rows: $rows,
            totalLabel: 'Total Penerimaan Metode Ini',
            totalAmount: $totalAmount,
            isPaymentMethodMode: true
        );
    }

    /**
     * Ekspor Excel/PDF daftar pelunasan piutang dari modal Laporan Pendapatan Harian.
     */
    public function exportIncomeRepaymentsDetail(Request $request)
    {
        $request->validate([
            'date' => ['required', 'date'],
            'format' => ['nullable', 'in:excel,pdf'],
        ]);

        $date = Carbon::parse($request->input('date'));
        $dateKey = $date->format('Y-m-d');
        $format = $request->input('format', 'excel');

        $data = $this->reportService->getIncomeReport($date->copy()->startOfDay(), $date->copy()->endOfDay());
        $payments = collect($data['repayments_by_date'][$dateKey] ?? []);

        $rows = $payments->map(function ($pmt) {
            return [
                'payment_number' => (string) $pmt->payment_number,
                'date_time' => $pmt->payment_date ? $pmt->payment_date->format('d/m/Y H:i') : '-',
                'customer_name' => (string) ($pmt->customer?->name ?? 'Pelanggan'),
                'customer_code' => (string) ($pmt->customer?->code ?? ''),
                'payment_method' => strtoupper((string) ($pmt->payment_method ?? 'cash')),
                'notes' => (string) ($pmt->notes ?? ''),
                'user_name' => (string) ($pmt->user?->name ?? 'Admin'),
                'total_paid' => (float) $pmt->total_paid,
                'allocations' => $pmt->allocations->map(fn ($alloc) => [
                    'invoice_number' => (string) ($alloc->sale?->invoice_number ?? ('#' . $alloc->sale_id)),
                    'amount' => (float) $alloc->amount,
                ])->values()->all(),
            ];
        })->values()->all();

        $totalAmount = array_sum(array_column($rows, 'total_paid'));
        $settings = $this->getStoreSettings();
        $title = 'Daftar Pelunasan Piutang — ' . $date->format('d-m-Y');
        $subtitle = 'Laporan Pendapatan Harian | Tanggal: ' . $date->translatedFormat('d F Y');

        if ($format === 'pdf') {
            $pdf = Pdf::loadView('reports.detail_repayments_pdf', [
                'title' => $title,
                'subtitle' => $subtitle,
                'settings' => $settings,
                'rows' => $rows,
                'totalAmount' => $totalAmount,
            ])->setPaper('a4', 'landscape');

            return $pdf->download("Daftar-Pelunasan-Piutang-{$date->format('Ymd')}.pdf");
        }

        $excelRows = [];
        foreach ($rows as $idx => $r) {
            $allocText = collect($r['allocations'])
                ->map(fn ($a) => $a['invoice_number'] . ': Rp' . number_format($a['amount'], 0, ',', '.'))
                ->implode('; ');

            $excelRows[] = [
                $idx + 1,
                $r['payment_number'],
                $r['date_time'],
                $r['customer_name'],
                $r['customer_code'] ?: '-',
                $r['payment_method'],
                $allocText ?: '-',
                $r['notes'] ?: '-',
                $r['user_name'],
                $r['total_paid'],
            ];
        }

        return $this->excelExport->download("Daftar-Pelunasan-Piutang-{$date->format('Ymd')}.xlsx", [[
            'name' => 'Pelunasan Piutang',
            'title' => strtoupper($settings['store_name']) . ' - ' . strtoupper($title),
            'subtitle' => $subtitle . ' | Dicetak: ' . now()->format('d/m/Y H:i'),
            'headers' => ['No', 'No. Kwitansi', 'Tanggal & Jam', 'Pelanggan', 'Kode Pelanggan', 'Metode', 'Nota yang Dilunasi', 'Catatan', 'Petugas', 'Total Bayar'],
            'column_types' => ['int', 'text', 'center', 'text', 'text', 'center', 'text', 'text', 'text', 'currency'],
            'rows' => $excelRows,
            'totals' => ['', '', '', '', '', '', '', '', 'TOTAL', $totalAmount],
        ]]);
    }

    /**
     * Normalisasi model Sale menjadi array seragam untuk ekspor PDF/Excel detail modal.
     */
    private function normalizeDetailSaleForExport(Sale $sale, bool $deductReturns = true): array
    {
        $returnedAmount = $deductReturns
            ? (float) $sale->returns->where('refund_method', '!=', 'none')->sum('total_refund')
            : 0.0;
        $grossTotal = (float) $sale->grand_total;
        $netTotal = max(0.0, $grossTotal - $returnedAmount);

        $items = $sale->details->map(function ($d) {
            $unit = $d->product?->unit?->short_name ?? $d->product?->unit?->name ?? 'pcs';
            return [
                'name' => (string) $d->product_name,
                'qty' => (float) $d->qty,
                'unit' => (string) $unit,
                'price' => (float) $d->selling_price,
                'discount' => (float) $d->discount_amount,
                'subtotal' => (float) $d->subtotal,
            ];
        })->values()->all();

        return [
            'invoice_number' => (string) $sale->invoice_number,
            'date_label' => $sale->transaction_date ? $sale->transaction_date->translatedFormat('d M Y, H:i') : '-',
            'cashier_name' => (string) ($sale->user?->name ?? 'Admin'),
            'customer_name' => (string) ($sale->customer?->name ?? 'Pelanggan Umum'),
            'customer_level' => $sale->customer?->member_level ? strtoupper((string) $sale->customer->member_level) : '',
            'customer_phone' => (string) ($sale->customer?->phone ?? ''),
            'payment_method' => strtoupper((string) ($sale->payment_method ?? 'cash')),
            'payment_status' => strtolower((string) ($sale->payment_status ?? 'paid')),
            'discount_amount' => (float) $sale->discount_amount,
            'voucher_code' => (string) ($sale->voucher_code ?? ''),
            'voucher_discount' => (float) $sale->voucher_discount,
            'shipping_cost' => (float) $sale->shipping_cost,
            'tax_amount' => (float) $sale->tax_amount,
            'gross_total' => $grossTotal,
            'returned_amount' => $returnedAmount,
            'amount' => $netTotal,
            'is_split' => false,
            'split_note' => '',
            'items' => $items,
        ];
    }

    /**
     * Generator response PDF/Excel untuk modal detail penjualan (Omset/Customer/Kasir/Metode Bayar).
     */
    private function exportDetailSalesModalResponse(
        string $format,
        string $fileBase,
        string $title,
        string $subtitle,
        array $rows,
        string $totalLabel,
        float $totalAmount,
        bool $isPaymentMethodMode
    ) {
        $settings = $this->getStoreSettings();

        if ($format === 'pdf') {
            $pdf = Pdf::loadView('reports.detail_sales_pdf', [
                'title' => $title,
                'subtitle' => $subtitle,
                'settings' => $settings,
                'rows' => $rows,
                'totalLabel' => $totalLabel,
                'totalAmount' => $totalAmount,
            ])->setPaper('a4', 'landscape');

            return $pdf->download("{$fileBase}.pdf");
        }

        $summaryRows = [];
        $itemRows = [];
        $itemSeq = 1;
        $sumGross = 0.0;
        $sumRetur = 0.0;
        $sumDisc = 0.0;
        $sumVoucher = 0.0;
        $sumShipping = 0.0;
        $sumTax = 0.0;

        foreach ($rows as $idx => $r) {
            $statusLabel = match ($r['payment_status']) {
                'paid' => 'Lunas',
                'partial' => 'Sebagian',
                default => 'Belum Lunas',
            };

            $itemsSummary = collect($r['items'])->map(function ($it) {
                $qtyText = fmod((float) $it['qty'], 1.0) == 0.0
                    ? number_format((float) $it['qty'], 0, ',', '.')
                    : rtrim(rtrim(number_format((float) $it['qty'], 3, ',', '.'), '0'), ',');
                return "{$it['name']} ({$qtyText} {$it['unit']})";
            })->implode('; ');

            $sumGross += (float) $r['gross_total'];
            $sumRetur += (float) $r['returned_amount'];
            $sumDisc += (float) $r['discount_amount'];
            $sumVoucher += (float) $r['voucher_discount'];
            $sumShipping += (float) $r['shipping_cost'];
            $sumTax += (float) $r['tax_amount'];

            if ($isPaymentMethodMode) {
                $summaryRows[] = [
                    $idx + 1,
                    $r['invoice_number'],
                    $r['date_label'],
                    $r['cashier_name'],
                    $r['customer_name'],
                    $r['customer_level'] ?: '-',
                    $itemsSummary ?: '-',
                    $r['payment_method'],
                    $statusLabel,
                    !empty($r['is_split']) ? ('Split: ' . $r['split_note']) : 'Penuh',
                    (float) $r['gross_total'],
                    (float) $r['amount'],
                ];
            } else {
                $summaryRows[] = [
                    $idx + 1,
                    $r['invoice_number'],
                    $r['date_label'],
                    $r['cashier_name'],
                    $r['customer_name'],
                    $r['customer_level'] ?: '-',
                    $r['customer_phone'] ?: '-',
                    $itemsSummary ?: '-',
                    $r['payment_method'],
                    $statusLabel,
                    (float) $r['discount_amount'],
                    (float) $r['voucher_discount'],
                    (float) $r['shipping_cost'],
                    (float) $r['tax_amount'],
                    (float) $r['gross_total'],
                    (float) $r['returned_amount'],
                    (float) $r['amount'],
                ];
            }

            foreach ($r['items'] as $it) {
                $itemRows[] = [
                    $itemSeq++,
                    $r['invoice_number'],
                    $r['date_label'],
                    $r['customer_name'],
                    $it['name'],
                    (float) $it['qty'],
                    $it['unit'],
                    (float) $it['price'],
                    (float) $it['discount'],
                    (float) $it['subtotal'],
                ];
            }
        }

        if ($isPaymentMethodMode) {
            $sheet1 = [
                'name' => 'Ringkasan Transaksi',
                'title' => strtoupper($settings['store_name']) . ' - ' . strtoupper($title),
                'subtitle' => $subtitle . ' | Dicetak: ' . now()->format('d/m/Y H:i'),
                'headers' => ['No', 'No. Nota', 'Tanggal & Jam', 'Kasir', 'Nama Customer', 'Level', 'Barang yang Dibeli', 'Metode', 'Status', 'Keterangan Pembayaran', 'Total Nota', 'Nominal Metode'],
                'column_types' => ['int', 'text', 'center', 'text', 'text', 'center', 'text', 'center', 'center', 'text', 'currency', 'currency'],
                'rows' => $summaryRows,
                'totals' => ['', '', '', '', '', '', '', '', '', 'TOTAL', $sumGross, $totalAmount],
            ];
        } else {
            $sheet1 = [
                'name' => 'Ringkasan Transaksi',
                'title' => strtoupper($settings['store_name']) . ' - ' . strtoupper($title),
                'subtitle' => $subtitle . ' | Dicetak: ' . now()->format('d/m/Y H:i'),
                'headers' => ['No', 'No. Nota', 'Tanggal & Jam', 'Kasir', 'Nama Customer', 'Level', 'No. HP', 'Barang yang Dibeli', 'Metode', 'Status', 'Diskon Nota', 'Voucher', 'Ongkir', 'PPN', 'Total Nota', 'Retur', 'Nominal Bersih'],
                'column_types' => ['int', 'text', 'center', 'text', 'text', 'center', 'text', 'text', 'center', 'center', 'currency', 'currency', 'currency', 'currency', 'currency', 'currency', 'currency'],
                'rows' => $summaryRows,
                'totals' => ['', '', '', '', '', '', '', '', '', 'TOTAL', $sumDisc, $sumVoucher, $sumShipping, $sumTax, $sumGross, $sumRetur, $totalAmount],
            ];
        }

        $sheet2 = [
            'name' => 'Rincian Item',
            'title' => strtoupper($settings['store_name']) . ' - RINCIAN ITEM ' . strtoupper($title),
            'subtitle' => $subtitle . ' | Dicetak: ' . now()->format('d/m/Y H:i'),
            'headers' => ['No', 'No. Nota', 'Tanggal & Jam', 'Nama Customer', 'Nama Produk', 'Qty', 'Satuan', 'Harga Satuan', 'Diskon Item', 'Subtotal Item'],
            'column_types' => ['int', 'text', 'center', 'text', 'text', 'decimal', 'center', 'currency', 'currency', 'currency'],
            'rows' => $itemRows,
        ];

        return $this->excelExport->download("{$fileBase}.xlsx", [$sheet1, $sheet2]);
    }
}
