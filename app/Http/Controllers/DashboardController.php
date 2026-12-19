<?php

namespace App\Http\Controllers;

use App\Models\Branch;
use App\Models\CashShift;
use App\Models\Customer;
use App\Models\Product;
use App\Models\Purchase;
use App\Models\Sale;
use App\Models\Supplier;
use App\Services\ReportService;
use App\Support\BranchContext;
use Carbon\Carbon;
use Illuminate\Http\Request;

class DashboardController extends Controller
{
    public function __construct(
        protected ReportService $reportService
    ) {}

    public function index(Request $request)
    {
        $period = $request->input('period', 'today');
        $customStart = $request->input('start_date');
        $customEnd = $request->input('end_date');

        [$startDate, $endDate] = $this->reportService->resolveDateRange($period, $customStart, $customEnd);

        // Period Sales Metrics
        $salesQuery = Sale::whereBetween('transaction_date', [$startDate, $endDate])
            ->where('status', 'completed');
        BranchContext::applyScope($salesQuery);

        $totalSalesAmount = (float) $salesQuery->sum('grand_total');
        $totalSalesCount  = (int) $salesQuery->count();

        // Period Purchases Metrics (Pembelian terpusat oleh Owner)
        $purchasesQuery = Purchase::whereBetween('purchase_date', [$startDate, $endDate]);
        $totalPurchasesAmount = (float) $purchasesQuery->sum('grand_total');
        $totalPurchasesCount  = (int) $purchasesQuery->count();

        // Profit & Loss for period
        $profitLoss = $this->reportService->getProfitLossReport($startDate, $endDate);

        // Overall Master counts
        $productCountQuery = Product::query();
        BranchContext::applyScope($productCountQuery);
        $totalProducts = $productCountQuery->count();

        $lowStockCountQuery = Product::lowStock();
        BranchContext::applyScope($lowStockCountQuery);
        $lowStockCount = $lowStockCountQuery->count();

        $totalCustomers = Customer::count();
        $totalSuppliers = Supplier::count();

        // Recent 7 days chart data
        $chartDates = [];
        $chartSales = [];
        $chartPurchases = [];

        for ($i = 6; $i >= 0; $i--) {
            $day = Carbon::today()->subDays($i);
            $dayStr = $day->translatedFormat('d M');
            $chartDates[] = $dayStr;

            $daySalesQuery = Sale::whereDate('transaction_date', $day)
                ->where('status', 'completed');
            BranchContext::applyScope($daySalesQuery);
            $chartSales[] = (float) $daySalesQuery->sum('grand_total');

            $chartPurchases[] = (float) Purchase::whereDate('purchase_date', $day)
                ->sum('grand_total');
        }

        // Top 5 Best Sellers
        $bestSellers = $this->reportService->getBestSellers($startDate, $endDate, 5);

        // Recent 10 Transactions
        $recentSalesQuery = Sale::with(['user', 'customer', 'branch'])
            ->latest('transaction_date')
            ->limit(10);
        BranchContext::applyScope($recentSalesQuery);
        $recentSales = $recentSalesQuery->get();

        // Low stock products alert list
        $lowStockQuery = Product::with(['category', 'unit', 'branch'])
            ->lowStock()
            ->orderBy('stock', 'asc')
            ->limit(8);
        BranchContext::applyScope($lowStockQuery);
        $lowStockProducts = $lowStockQuery->get();

        $activeBranch = BranchContext::currentBranch();
        $isAllBranchesMode = BranchContext::isAllBranchesMode();
        $canSwitchBranch = BranchContext::canSwitchBranch();
        $branchComparison = null;

        if ($canSwitchBranch && ($isAllBranchesMode || Branch::where('status', true)->count() > 1)) {
            $branchComparison = $this->reportService->getBranchComparisonSummary($startDate, $endDate);
        }

        // Informasi shift kasir dengan uang lebih yang belum ditandai sudah diketahui (khusus Owner / Super Admin / Admin)
        $unacknowledgedOveragesCount = 0;
        $unacknowledgedOveragesTotal = 0.0;
        $recentOverageShifts = collect();
        $authUser = $request->user();
        if ($authUser && $authUser->hasRole(['super-admin', 'owner', 'admin'])) {
            $overageQuery = CashShift::with(['user', 'branch'])
                ->where('status', 'closed')
                ->where('difference', '>', 0)
                ->whereNull('overage_acknowledged_at');
            BranchContext::applyScope($overageQuery);

            $unacknowledgedOveragesCount = (int) (clone $overageQuery)->count();
            $unacknowledgedOveragesTotal = (float) (clone $overageQuery)->sum('difference');
            $recentOverageShifts = $overageQuery->latest('closed_at')->limit(3)->get();
        }

        return view('dashboard.index', compact(
            'period',
            'startDate',
            'endDate',
            'totalSalesAmount',
            'totalSalesCount',
            'totalPurchasesAmount',
            'totalPurchasesCount',
            'profitLoss',
            'totalProducts',
            'lowStockCount',
            'totalCustomers',
            'totalSuppliers',
            'chartDates',
            'chartSales',
            'chartPurchases',
            'bestSellers',
            'recentSales',
            'lowStockProducts',
            'activeBranch',
            'isAllBranchesMode',
            'canSwitchBranch',
            'branchComparison',
            'unacknowledgedOveragesCount',
            'unacknowledgedOveragesTotal',
            'recentOverageShifts'
        ));
    }
}
