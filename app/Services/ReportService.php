<?php

namespace App\Services;

use App\Models\Branch;
use App\Models\CashShift;
use App\Models\CashTransaction;
use App\Models\Product;
use App\Models\Purchase;
use App\Models\ReceivablePayment;
use App\Models\Sale;
use App\Models\SaleDetail;
use App\Models\SalePayment;
use App\Models\SaleReturn;
use App\Models\SaleReturnDetail;
use App\Models\StockTransfer;
use App\Support\BranchContext;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

class ReportService
{
    /**
     * Resolve date range from string preset or custom inputs.
     */
    public function resolveDateRange(?string $period = 'today', ?string $customStart = null, ?string $customEnd = null): array
    {
        $now = Carbon::now();

        switch ($period) {
            case 'yesterday':
                $start = Carbon::yesterday()->startOfDay();
                $end = Carbon::yesterday()->endOfDay();
                break;
            case 'this_week':
                $start = Carbon::now()->startOfWeek();
                $end = Carbon::now()->endOfWeek();
                break;
            case 'this_month':
                $start = Carbon::now()->startOfMonth();
                $end = Carbon::now()->endOfMonth();
                break;
            case 'this_year':
                $start = Carbon::now()->startOfYear();
                $end = Carbon::now()->endOfYear();
                break;
            case 'custom':
                $start = $customStart ? Carbon::parse($customStart)->startOfDay() : $now->copy()->startOfDay();
                $end = $customEnd ? Carbon::parse($customEnd)->endOfDay() : $now->copy()->endOfDay();
                break;
            case 'today':
            default:
                $start = Carbon::today()->startOfDay();
                $end = Carbon::today()->endOfDay();
                break;
        }

        return [$start, $end];
    }

    /**
     * Get Sales summary and records.
     */
    public function getSalesReport(Carbon $start, Carbon $end, $userId = null, $customerId = null)
    {
        $userId = !empty($userId) ? (int) $userId : null;
        $customerId = !empty($customerId) ? (int) $customerId : null;

        $query = Sale::with(['user', 'customer', 'branch', 'details', 'returns', 'payments'])
            ->whereBetween('transaction_date', [$start, $end])
            ->where('status', 'completed');
        BranchContext::applyScope($query, 'branch_id');

        if ($userId) {
            $query->where('user_id', $userId);
        }
        if ($customerId) {
            $query->where('customer_id', $customerId);
        }

        $sales = $query->latest('transaction_date')->get();

        $totalSubtotal = (float) $sales->sum('subtotal');
        $totalDiscount = (float) $sales->sum('discount_amount');
        $totalVoucherDiscount = (float) $sales->sum('voucher_discount');
        $totalVoucherCount = (int) $sales->filter(fn (Sale $s) => (float) $s->voucher_discount > 0)->count();
        $totalTax = (float) $sales->sum('tax_amount');
        $totalShipping = (float) $sales->sum('shipping_cost');
        $grossGrandTotal = (float) $sales->sum('grand_total');
        $totalReturns = (float) $sales->sum(fn (Sale $s) => $s->total_returned);
        $totalGrandTotal = max(0.0, $grossGrandTotal - $totalReturns);
        $totalTransactions = $sales->count();
        $totalProductSales = max(0.0, $totalSubtotal - $totalDiscount - $totalReturns);

        return [
            'sales' => $sales,
            'summary' => [
                'total_subtotal' => $totalSubtotal,
                'total_discount' => $totalDiscount,
                'total_voucher_discount' => $totalVoucherDiscount,
                'total_voucher_count' => $totalVoucherCount,
                'total_returns' => $totalReturns,
                'total_tax' => $totalTax,
                'total_shipping' => $totalShipping,
                'total_product_sales' => $totalProductSales,
                'gross_grand_total' => $grossGrandTotal,
                'total_grand_total' => $totalGrandTotal,
                'total_transactions' => $totalTransactions,
            ],
        ];
    }

    /**
     * Get Profit and Loss report.
     */
    public function getProfitLossReport(Carbon $start, Carbon $end): array
    {
        $salesQuery = Sale::with(['details', 'returns.details', 'returns.exchanges'])
            ->whereBetween('transaction_date', [$start, $end])
            ->where('status', 'completed');
        BranchContext::applyScope($salesQuery, 'branch_id');
        $sales = $salesQuery->get();

        $totalSubtotal = (float) $sales->sum('subtotal');
        // Voucher tidak mengurangi Laba Rugi (dicatat terpisah sebagai informasi)
        $totalDiscounts = (float) $sales->sum('discount_amount');
        $voucherDiscount = (float) $sales->sum('voucher_discount');
        $voucherUsageCount = (int) $sales->filter(fn (Sale $s) => (float) $s->voucher_discount > 0)->count();
        $totalShippingCost = (float) $sales->sum('shipping_cost');
        $totalGrandTotal = (float) $sales->sum('grand_total');

        // Total Cost of Goods Sold (HPP) & Retur Penjualan
        $grossCogs = 0.0;
        $totalReturns = 0.0;
        $returnedCogs = 0.0;

        foreach ($sales as $sale) {
            foreach ($sale->details as $detail) {
                $grossCogs += ((float) $detail->cost_price * (float) $detail->qty);
            }

            foreach ($sale->returns as $saleReturn) {
                if ($saleReturn->is_exchange && $saleReturn->exchanges->isEmpty() && (float) $saleReturn->exchange_total <= 0) {
                    continue;
                }

                $totalReturns += $saleReturn->net_returned_amount;

                foreach ($saleReturn->details as $retDetail) {
                    $origDetail = $sale->details->firstWhere('product_id', $retDetail->product_id);
                    $unitCost = (float) ($retDetail->cost_price > 0 ? $retDetail->cost_price : ($origDetail?->cost_price ?? 0));
                    $returnedCogs += ($unitCost * (float) $retDetail->qty);
                }

                foreach ($saleReturn->exchanges as $exDetail) {
                    $returnedCogs -= ((float) $exDetail->cost_price * (float) $exDetail->qty);
                }
            }
        }

        // Total Product Net Revenue (Penjualan Produk Bersih setelah diskon & retur)
        $totalProductRevenue = max(0.0, $totalSubtotal - $totalDiscounts - $totalReturns);
        $netGrandTotal = max(0.0, $totalGrandTotal - $totalReturns);
        $totalCogs = max(0.0, $grossCogs - $returnedCogs);

        // Product Margin before Operating Expenses & Shrinkage
        $productGrossProfit = $totalProductRevenue - $totalCogs;

        // Operating Expenses (Cash out transactions categorized as expense/other)
        $expensesQuery = CashTransaction::whereBetween('transaction_date', [$start, $end])
            ->where('type', 'out')
            ->whereIn('category', ['expense', 'other']);
        BranchContext::applyScope($expensesQuery, 'branch_id');
        $expenses = (float) $expensesQuery->sum('amount');

        // Stock Shrinkage / Loss (Penyusutan & Kerugian Stok dari Opname / Penyesuaian Keluar)
        $shrinkageReport = $this->getStockShrinkageReport($start, $end);
        $stockShrinkage = (float) ($shrinkageReport['summary']['total_loss'] ?? 0.0);
        $stockShrinkageItems = (float) ($shrinkageReport['summary']['total_items'] ?? 0.0);
        $stockShrinkageEvents = (int) ($shrinkageReport['summary']['total_events'] ?? 0);

        $totalExpensesAndShrinkage = $expenses + $stockShrinkage;

        // Opsi A: Laba Kotor (Gross Profit) = Pendapatan Bersih - HPP - Beban Operasional & Penyusutan
        $grossProfit = $productGrossProfit - $totalExpensesAndShrinkage;
        $netProfit = $grossProfit;

        // Informasi Uang Lebih Shift Kasir pada periode terpilih (terpisah, tidak mengubah Laba Kotor)
        $overageQuery = CashShift::where('status', 'closed')
            ->where('difference', '>', 0)
            ->whereBetween('closed_at', [$start, $end]);
        BranchContext::applyScope($overageQuery, 'branch_id');
        $cashOverage = (float) (clone $overageQuery)->sum('difference');
        $cashOverageShiftsCount = (int) (clone $overageQuery)->count();

        // Informasi Penyewaan Alat Grill pada periode terpilih (terpisah, tidak mengubah Laba Kotor produk)
        $rentalQuery = \App\Models\Rental::where('status', '!=', 'cancelled')
            ->whereBetween('rental_date', [$start, $end]);
        BranchContext::applyScope($rentalQuery, 'branch_id');
        $rentalCount = (int) (clone $rentalQuery)->count();
        $rentalEquipmentIncome = (float) (clone $rentalQuery)->sum('rental_fee_total');
        $rentalServiceIncome = (float) (clone $rentalQuery)->sum('service_fee_total');
        $rentalPenaltyIncome = (float) (clone $rentalQuery)->sum(DB::raw('late_fee + damage_fee'));
        $rentalTotalNonSales = $rentalEquipmentIncome + $rentalServiceIncome + $rentalPenaltyIncome;

        return [
            'total_revenue' => $totalProductRevenue,
            'total_product_revenue' => $totalProductRevenue,
            'total_shipping' => $totalShippingCost,
            'total_grand_total' => $netGrandTotal,
            'total_subtotal' => $totalSubtotal,
            'total_discounts' => $totalDiscounts,
            'total_returns' => $totalReturns,
            'gross_cogs' => $grossCogs,
            'returned_cogs' => $returnedCogs,
            'total_cogs' => $totalCogs,
            'product_gross_profit' => $productGrossProfit,
            'gross_profit' => $grossProfit,
            'expenses' => $expenses,
            'stock_shrinkage' => $stockShrinkage,
            'stock_shrinkage_items' => $stockShrinkageItems,
            'stock_shrinkage_events' => $stockShrinkageEvents,
            'total_expenses_and_shrinkage' => $totalExpensesAndShrinkage,
            'net_profit' => $netProfit,
            'cash_overage' => $cashOverage,
            'cash_overage_shifts_count' => $cashOverageShiftsCount,
            'voucher_discount' => $voucherDiscount,
            'voucher_usage_count' => $voucherUsageCount,
            'rental_count' => $rentalCount,
            'rental_equipment_income' => $rentalEquipmentIncome,
            'rental_service_income' => $rentalServiceIncome,
            'rental_penalty_income' => $rentalPenaltyIncome,
            'rental_total_non_sales' => $rentalTotalNonSales,
        ];
    }

    /**
     * Get Best Selling Products (Net of Returns).
     */
    public function getBestSellers(Carbon $start, Carbon $end, int $limit = 10)
    {
        $items = SaleDetail::select(
                'product_id',
                'product_name',
                DB::raw('SUM(qty) as total_qty'),
                DB::raw('SUM(subtotal - discount_amount) as total_sales'),
                DB::raw('SUM(qty * cost_price) as total_cogs'),
                DB::raw('SUM((subtotal - discount_amount) - (qty * cost_price)) as total_profit')
            )
            ->whereHas('sale', function ($query) use ($start, $end) {
                $query->whereBetween('transaction_date', [$start, $end])
                      ->where('status', 'completed');
                BranchContext::applyScope($query, 'branch_id');
            })
            ->groupBy('product_id', 'product_name')
            ->get();

        $returnedMap = $this->getReturnedProductStatsMap($start, $end);

        foreach ($items as $item) {
            $ret = $returnedMap[$item->product_id] ?? null;
            $item->gross_qty = (float) $item->total_qty;
            $item->returned_qty = (float) ($ret['returned_qty'] ?? 0);
            $item->total_qty = max(0, $item->gross_qty - $item->returned_qty);
            $item->total_sales = max(0, (float) $item->total_sales - (float) ($ret['returned_sales'] ?? 0));
            $item->total_cogs = max(0, (float) $item->total_cogs - (float) ($ret['returned_cogs'] ?? 0));
            $item->total_profit = $item->total_sales - $item->total_cogs;
        }

        return $items
            ->filter(fn ($i) => $i->total_qty > 0 || $i->gross_qty > 0)
            ->sortByDesc('total_qty')
            ->take($limit)
            ->values();
    }

    /**
     * Helper: Calculate returned qty, sales, and COGS per product_id for sales in [$start, $end].
     */
    private function getReturnedProductStatsMap(Carbon $start, Carbon $end): array
    {
        $salesWithReturnsQuery = Sale::with(['details', 'returns.details'])
            ->where('status', 'completed')
            ->whereBetween('transaction_date', [$start, $end])
            ->whereHas('returns', function ($q) {
                $q->where('refund_method', '!=', 'none');
            });
        BranchContext::applyScope($salesWithReturnsQuery, 'branch_id');
        $salesWithReturns = $salesWithReturnsQuery->get();

        $map = [];
        foreach ($salesWithReturns as $sale) {
            foreach ($sale->returns as $ret) {
                if ($ret->refund_method === 'none') {
                    continue;
                }
                foreach ($ret->details as $retDetail) {
                    $pid = $retDetail->product_id;
                    if (!isset($map[$pid])) {
                        $map[$pid] = [
                            'returned_qty' => 0.0,
                            'returned_sales' => 0.0,
                            'returned_cogs' => 0.0,
                        ];
                    }
                    $origDetail = $sale->details->firstWhere('product_id', $pid);
                    $unitCost = (float) ($origDetail?->cost_price ?? 0);

                    $map[$pid]['returned_qty'] += (float) $retDetail->qty;
                    $map[$pid]['returned_sales'] += (float) $retDetail->subtotal;
                    $map[$pid]['returned_cogs'] += ((float) $retDetail->qty * $unitCost);
                }
            }
        }

        return $map;
    }

    /**
     * 1. Get Stock Shrinkage / Loss Report (Penyusutan Stok).
     */
    public function getStockShrinkageReport(Carbon $start, Carbon $end, ?int $categoryId = null, ?string $reason = null): array
    {
        $query = \App\Models\StockMovement::with(['product.category', 'product.unit', 'user', 'branch'])
            ->whereIn('type', ['adjustment', 'opname', 'damaged_return'])
            ->where('qty_out', '>', 0)
            ->where(function ($q) {
                $q->whereNull('reference_type')
                  ->orWhere('reference_type', '!=', StockTransfer::class);
            })
            ->whereBetween('created_at', [$start, $end]);
        BranchContext::applyScope($query, 'branch_id');

        if ($categoryId) {
            $query->whereHas('product', function ($q) use ($categoryId) {
                $q->where('category_id', $categoryId);
            });
        }

        if ($reason) {
            $query->where('notes', 'like', "%{$reason}%");
        }

        $records = $query->latest('created_at')->get();

        $totalItems = 0;
        $totalLoss = 0;

        foreach ($records as $item) {
            $costPrice = (float) ($item->product?->cost_price ?? 0);
            $loss = $item->qty_out * $costPrice;
            $item->cost_price = $costPrice;
            $item->total_loss = $loss;
            $totalItems += $item->qty_out;
            $totalLoss += $loss;
        }

        return [
            'records' => $records,
            'summary' => [
                'total_events' => $records->count(),
                'total_items' => $totalItems,
                'total_loss' => $totalLoss,
            ],
        ];
    }

    /**
     * 2. Get Sales By Product Item Report (Laporan Penjualan per Item Produk).
     */
    public function getSalesByProductReport(Carbon $start, Carbon $end, ?int $categoryId = null, ?string $search = null, string $sortBy = 'qty_desc'): array
    {
        $query = SaleDetail::select(
                'sale_details.product_id',
                'sale_details.product_name',
                DB::raw('SUM(sale_details.qty) as total_qty'),
                DB::raw('SUM(sale_details.subtotal) as total_subtotal'),
                DB::raw('SUM(sale_details.discount_amount) as total_discount'),
                DB::raw('SUM(sale_details.subtotal - sale_details.discount_amount) as total_sales'),
                DB::raw('SUM(sale_details.qty * sale_details.cost_price) as total_cogs'),
                DB::raw('SUM((sale_details.subtotal - sale_details.discount_amount) - (sale_details.qty * sale_details.cost_price)) as total_profit')
            )
            ->join('sales', 'sales.id', '=', 'sale_details.sale_id')
            ->leftJoin('products', 'products.id', '=', 'sale_details.product_id')
            ->where('sales.status', 'completed')
            ->whereBetween('sales.transaction_date', [$start, $end]);
        BranchContext::applyScope($query, 'sales.branch_id');

        if ($categoryId) {
            $query->where('products.category_id', $categoryId);
        }

        if ($search) {
            $query->where(function ($q) use ($search) {
                $q->where('sale_details.product_name', 'like', "%{$search}%")
                  ->orWhere('products.sku', 'like', "%{$search}%");
            });
        }

        $query->groupBy('sale_details.product_id', 'sale_details.product_name');

        if ($sortBy === 'sales_desc') {
            $query->orderByDesc('total_sales');
        } elseif ($sortBy === 'profit_desc') {
            $query->orderByDesc('total_profit');
        } else {
            $query->orderByDesc('total_qty');
        }

        $products = $query->get();

        $productModels = Product::with(['category', 'unit'])->whereIn('id', $products->pluck('product_id')->filter())->get()->keyBy('id');
        $returnedMap = $this->getReturnedProductStatsMap($start, $end);

        $overallQty = 0.0;
        $overallReturnedQty = 0.0;
        $overallSales = 0.0;
        $overallCogs = 0.0;
        $overallProfit = 0.0;

        foreach ($products as $p) {
            $prodModel = $productModels->get($p->product_id);
            $ret = $returnedMap[$p->product_id] ?? null;

            $p->gross_qty = (float) $p->total_qty;
            $p->returned_qty = (float) ($ret['returned_qty'] ?? 0);
            $p->returned_sales = (float) ($ret['returned_sales'] ?? 0);
            $p->returned_cogs = (float) ($ret['returned_cogs'] ?? 0);

            $p->total_qty = max(0.0, $p->gross_qty - $p->returned_qty);
            $p->total_sales = max(0.0, (float) $p->total_sales - $p->returned_sales);
            $p->total_cogs = max(0.0, (float) $p->total_cogs - $p->returned_cogs);
            $p->total_profit = $p->total_sales - $p->total_cogs;

            $p->sku = $prodModel?->sku ?? '-';
            $p->category_name = $prodModel?->category?->name ?? '-';
            $p->unit_name = $prodModel?->unit?->short_name ?? 'pcs';
            $p->margin_percentage = $p->total_sales > 0 ? ($p->total_profit / $p->total_sales) * 100 : 0;

            $overallQty += $p->total_qty;
            $overallReturnedQty += $p->returned_qty;
            $overallSales += $p->total_sales;
            $overallCogs += $p->total_cogs;
            $overallProfit += $p->total_profit;
        }

        if ($sortBy === 'sales_desc') {
            $products = $products->sortByDesc('total_sales')->values();
        } elseif ($sortBy === 'profit_desc') {
            $products = $products->sortByDesc('total_profit')->values();
        } else {
            $products = $products->sortByDesc('total_qty')->values();
        }

        $overallMargin = $overallSales > 0 ? ($overallProfit / $overallSales) * 100 : 0;

        return [
            'products' => $products,
            'summary' => [
                'total_products_count' => $products->count(),
                'overall_qty' => $overallQty,
                'overall_returned_qty' => $overallReturnedQty,
                'overall_sales' => $overallSales,
                'overall_cogs' => $overallCogs,
                'overall_profit' => $overallProfit,
                'overall_margin' => $overallMargin,
            ],
        ];
    }

    /**
     * 3. Get Sales By Turnover Report (Laporan Penjualan per Omset).
     */
    public function getSalesByTurnoverReport(Carbon $start, Carbon $end): array
    {
        $salesByDateQuery = Sale::select(
                DB::raw('DATE(transaction_date) as date'),
                DB::raw('COUNT(id) as total_transactions'),
                DB::raw('SUM(subtotal) as total_subtotal'),
                DB::raw('SUM(discount_amount) as total_discount'),
                DB::raw('SUM(voucher_discount) as total_voucher_discount'),
                DB::raw('SUM(tax_amount) as total_tax'),
                DB::raw('SUM(shipping_cost) as total_shipping'),
                DB::raw('SUM(grand_total) as total_grand_total')
            )
            ->where('status', 'completed')
            ->whereBetween('transaction_date', [$start, $end]);
        BranchContext::applyScope($salesByDateQuery, 'branch_id');
        $salesByDate = $salesByDateQuery
            ->groupBy(DB::raw('DATE(transaction_date)'))
            ->orderBy('date', 'desc')
            ->get();

        // Hitung retur penjualan per tanggal transaksi nota asal
        $returnsByDateQuery = SaleReturn::select(
                DB::raw('DATE(sales.transaction_date) as date'),
                DB::raw('SUM(sale_returns.total_refund) as total_returns')
            )
            ->join('sales', 'sales.id', '=', 'sale_returns.sale_id')
            ->where('sales.status', 'completed')
            ->where('sale_returns.refund_method', '!=', 'none')
            ->whereBetween('sales.transaction_date', [$start, $end]);
        BranchContext::applyScope($returnsByDateQuery, 'sales.branch_id');
        $returnsByDate = $returnsByDateQuery
            ->groupBy(DB::raw('DATE(sales.transaction_date)'))
            ->pluck('total_returns', 'date');

        foreach ($salesByDate as $t) {
            $t->gross_grand_total = (float) $t->total_grand_total;
            $t->total_returns = (float) ($returnsByDate[$t->date] ?? 0);
            $t->total_grand_total = max(0.0, $t->gross_grand_total - $t->total_returns);
        }

        // Ambil detail transaksi per tanggal untuk modal rincian saat tanggal diklik
        $detailSalesQuery = Sale::with(['customer', 'user', 'details.product.unit', 'returns', 'payments'])
            ->where('status', 'completed')
            ->whereBetween('transaction_date', [$start, $end]);
        BranchContext::applyScope($detailSalesQuery, 'branch_id');
        $salesByDateDetail = $detailSalesQuery
            ->orderBy('transaction_date', 'asc')
            ->get()
            ->groupBy(fn (Sale $sale) => $sale->transaction_date->format('Y-m-d'));

        $totalTransactions = (int) $salesByDate->sum('total_transactions');
        $totalSubtotal = (float) $salesByDate->sum('total_subtotal');
        $totalDiscount = (float) $salesByDate->sum('total_discount');
        $totalVoucherDiscount = (float) $salesByDate->sum('total_voucher_discount');
        $totalReturns = (float) $salesByDate->sum('total_returns');
        $totalTax = (float) $salesByDate->sum('total_tax');
        $totalShipping = (float) $salesByDate->sum('total_shipping');
        $totalGrandTotal = (float) $salesByDate->sum('total_grand_total');

        $daysCount = max(1, $salesByDate->count());
        $avgDailyTurnover = $totalGrandTotal / $daysCount;
        $avgBasketSize = $totalTransactions > 0 ? ($totalGrandTotal / $totalTransactions) : 0;

        return [
            'turnovers' => $salesByDate,
            'sales_by_date' => $salesByDateDetail,
            'summary' => [
                'total_transactions' => $totalTransactions,
                'total_subtotal' => $totalSubtotal,
                'total_discount' => $totalDiscount,
                'total_voucher_discount' => $totalVoucherDiscount,
                'total_returns' => $totalReturns,
                'total_tax' => $totalTax,
                'total_shipping' => $totalShipping,
                'total_product_sales' => max(0.0, $totalSubtotal - $totalDiscount - $totalReturns),
                'total_grand_total' => $totalGrandTotal,
                'active_days' => $salesByDate->count(),
                'avg_daily_turnover' => $avgDailyTurnover,
                'avg_basket_size' => $avgBasketSize,
            ],
        ];
    }

    /**
     * 4. Get Sales By Customer Report (Laporan Penjualan per Customer).
     */
    public function getSalesByCustomerReport(Carbon $start, Carbon $end, ?string $search = null, string $sortBy = 'total_desc', mixed $customerId = null, ?string $memberLevel = null): array
    {
        $query = Sale::select(
                'customer_id',
                DB::raw('COUNT(id) as total_transactions'),
                DB::raw('SUM(subtotal) as total_subtotal'),
                DB::raw('SUM(discount_amount) as total_discount'),
                DB::raw('SUM(voucher_discount) as total_voucher_discount'),
                DB::raw('SUM(grand_total) as total_spent'),
                DB::raw('MAX(transaction_date) as last_transaction_date')
            )
            ->where('status', 'completed')
            ->whereBetween('transaction_date', [$start, $end]);
        BranchContext::applyScope($query, 'branch_id');

        if ($memberLevel !== null && $memberLevel !== '') {
            $normalizedLevel = strtolower(trim($memberLevel));
            if ($normalizedLevel === 'umum' || $normalizedLevel === 'non-member') {
                $query->whereNull('customer_id');
            } elseif ($normalizedLevel === 'all_members') {
                $query->whereNotNull('customer_id');
            } else {
                $matchLevels = [$normalizedLevel];
                if ($normalizedLevel === 'reseller') {
                    $matchLevels[] = 'silver';
                } elseif ($normalizedLevel === 'dapur') {
                    $matchLevels[] = 'gold';
                }
                $query->whereHas('customer', function ($sub) use ($matchLevels) {
                    $sub->whereIn(DB::raw('LOWER(member_level)'), $matchLevels);
                });
            }
        }

        if ($customerId !== null && $customerId !== '') {
            if ($customerId === 'umum' || $customerId === 'non-member') {
                $query->whereNull('customer_id');
            } elseif (is_numeric($customerId)) {
                $query->where('customer_id', $customerId);
            }
        } elseif ($search) {
            $query->where(function ($q) use ($search) {
                $q->whereHas('customer', function ($sub) use ($search) {
                    $sub->where('name', 'like', "%{$search}%")
                        ->orWhere('phone', 'like', "%{$search}%")
                        ->orWhere('code', 'like', "%{$search}%");
                });
                if (stripos('umum', $search) !== false || stripos('non-member', $search) !== false) {
                    $q->orWhereNull('customer_id');
                }
            });
        }

        $query->groupBy('customer_id');

        if ($sortBy === 'tx_desc') {
            $query->orderByDesc('total_transactions');
        } else {
            $query->orderByDesc('total_spent');
        }

        $customerSales = $query->get();

        // Hitung retur per customer untuk nota pada periode ini
        $returnsByCustomerQuery = SaleReturn::select(
                'sales.customer_id',
                DB::raw('SUM(sale_returns.total_refund) as total_returns')
            )
            ->join('sales', 'sales.id', '=', 'sale_returns.sale_id')
            ->where('sales.status', 'completed')
            ->where('sale_returns.refund_method', '!=', 'none')
            ->whereBetween('sales.transaction_date', [$start, $end]);
        BranchContext::applyScope($returnsByCustomerQuery, 'sales.branch_id');
        $returnsByCustomerRows = $returnsByCustomerQuery
            ->groupBy('sales.customer_id')
            ->get();

        $returnsByCustomer = [];
        foreach ($returnsByCustomerRows as $rRow) {
            $key = $rRow->customer_id ?? 'umum';
            $returnsByCustomer[$key] = (float) $rRow->total_returns;
        }

        $customerModels = \App\Models\Customer::whereIn('id', $customerSales->pluck('customer_id')->filter())->get()->keyBy('id');
        $memberLevelsMap = \App\Models\MemberLevel::allOrdered()->keyBy('slug');

        $memberSpent = 0.0;
        $memberTx = 0;
        $generalSpent = 0.0;
        $generalTx = 0;
        $totalReturns = 0.0;

        foreach ($customerSales as $item) {
            $retKey = $item->customer_id ?? 'umum';
            $item->gross_spent = (float) $item->total_spent;
            $item->total_returns = (float) ($returnsByCustomer[$retKey] ?? 0);
            $item->total_spent = max(0.0, $item->gross_spent - $item->total_returns);
            $totalReturns += $item->total_returns;

            if ($item->customer_id && $cust = $customerModels->get($item->customer_id)) {
                $lvlSlug = strtolower(trim((string) ($cust->member_level ?? 'regular')));
                if ($lvlSlug === 'silver') {
                    $lvlSlug = 'reseller';
                } elseif ($lvlSlug === 'gold') {
                    $lvlSlug = 'dapur';
                }
                $lvlObj = $memberLevelsMap->get($lvlSlug);

                $item->customer_name = $cust->name;
                $item->customer_code = $cust->code ?? '-';
                $item->customer_phone = $cust->phone ?? '-';
                $item->is_member = true;
                $item->member_level = $lvlSlug;
                $item->member_level_name = $lvlObj ? $lvlObj->name : ucfirst($lvlSlug);
                $item->member_level_badge = $lvlObj ? $lvlObj->badge_class : 'bg-primary-subtle text-primary';
                $memberSpent += (float) $item->total_spent;
                $memberTx += (int) $item->total_transactions;
            } else {
                $item->customer_name = 'Pelanggan Umum (Non-Member)';
                $item->customer_code = '-';
                $item->customer_phone = '-';
                $item->is_member = false;
                $item->member_level = 'umum';
                $item->member_level_name = 'Umum (Non-Member)';
                $item->member_level_badge = 'bg-secondary-subtle text-secondary';
                $generalSpent += (float) $item->total_spent;
                $generalTx += (int) $item->total_transactions;
            }

            $item->avg_per_transaction = $item->total_transactions > 0 ? ($item->total_spent / $item->total_transactions) : 0;
            $item->last_transaction_date = $item->last_transaction_date ? Carbon::parse($item->last_transaction_date) : null;
        }

        if ($sortBy === 'total_desc') {
            $customerSales = $customerSales->sortByDesc('total_spent')->values();
        }

        // Ambil detail transaksi per customer untuk modal rincian saat nama pelanggan diklik
        $salesByCustomer = collect();
        if ($customerSales->isNotEmpty()) {
            $memberCustomerIds = $customerSales->pluck('customer_id')->filter()->values()->all();
            $includeGeneral = $customerSales->contains(fn ($c) => empty($c->customer_id));

            $detailSalesQuery = Sale::with(['user', 'details.product.unit', 'returns'])
                ->where('status', 'completed')
                ->whereBetween('transaction_date', [$start, $end])
                ->where(function ($q) use ($memberCustomerIds, $includeGeneral) {
                    if (!empty($memberCustomerIds)) {
                        $q->whereIn('customer_id', $memberCustomerIds);
                    }
                    if ($includeGeneral) {
                        $q->orWhereNull('customer_id');
                    }
                });
            BranchContext::applyScope($detailSalesQuery, 'branch_id');

            $salesByCustomer = $detailSalesQuery
                ->orderByDesc('transaction_date')
                ->get()
                ->groupBy(fn (Sale $sale) => $sale->customer_id ? (string) $sale->customer_id : 'umum');
        }

        $totalSpent = $memberSpent + $generalSpent;
        $totalTx = $memberTx + $generalTx;

        return [
            'customers' => $customerSales,
            'sales_by_customer' => $salesByCustomer,
            'summary' => [
                'total_customers_count' => $customerSales->count(),
                'total_spent' => $totalSpent,
                'total_returns' => $totalReturns,
                'total_transactions' => $totalTx,
                'member_spent' => $memberSpent,
                'member_transactions' => $memberTx,
                'general_spent' => $generalSpent,
                'general_transactions' => $generalTx,
                'member_contribution_percentage' => $totalSpent > 0 ? ($memberSpent / $totalSpent) * 100 : 0,
            ],
        ];
    }

    /**
     * 5. Get Cash & Bank (TF) Finance Report (Laporan Keuangan Cash & TF).
     */
    public function getCashAndBankFinanceReport(Carbon $start, Carbon $end): array
    {
        // 1. Sales grouped by payment method (excluding split, which is broken down via SalePayment)
        $salesByMethodQuery = Sale::select(
                'payment_method',
                DB::raw('COUNT(id) as total_transactions'),
                DB::raw('SUM(grand_total) as total_amount')
            )
            ->where('status', 'completed')
            ->where('payment_method', '!=', 'split')
            ->whereBetween('transaction_date', [$start, $end]);
        BranchContext::applyScope($salesByMethodQuery, 'branch_id');
        $salesByMethod = $salesByMethodQuery
            ->groupBy('payment_method')
            ->get()
            ->keyBy('payment_method');

        $splitPaymentsQuery = SalePayment::select(
                'sale_payments.payment_method',
                DB::raw('COUNT(DISTINCT sale_payments.sale_id) as total_transactions'),
                DB::raw('SUM(sale_payments.amount) as total_amount')
            )
            ->join('sales', 'sales.id', '=', 'sale_payments.sale_id')
            ->where('sales.status', 'completed')
            ->where('sales.payment_method', 'split')
            ->whereBetween('sales.transaction_date', [$start, $end]);
        BranchContext::applyScope($splitPaymentsQuery, 'sales.branch_id');
        $splitPaymentsByMethod = $splitPaymentsQuery
            ->groupBy('sale_payments.payment_method')
            ->get();

        foreach ($splitPaymentsByMethod as $spRow) {
            $method = $spRow->payment_method;
            if ($salesByMethod->has($method)) {
                $existing = $salesByMethod->get($method);
                $existing->total_transactions = (int) $existing->total_transactions + (int) $spRow->total_transactions;
                $existing->total_amount = (float) $existing->total_amount + (float) $spRow->total_amount;
            } else {
                $salesByMethod->put($method, (object) [
                    'payment_method' => $method,
                    'total_transactions' => (int) $spRow->total_transactions,
                    'total_amount' => (float) $spRow->total_amount,
                ]);
            }
        }

        $salesByMethod = $salesByMethod->values();

        $cashSales = (float) ($salesByMethod->where('payment_method', 'cash')->first()?->total_amount ?? 0);
        $transferSales = (float) ($salesByMethod->where('payment_method', 'transfer')->first()?->total_amount ?? 0);
        $qrisSales = (float) ($salesByMethod->where('payment_method', 'qris')->first()?->total_amount ?? 0);
        $otherNonCashSales = (float) ($salesByMethod->whereNotIn('payment_method', ['cash', 'transfer', 'qris'])->sum('total_amount'));
        $totalNonCashSales = $transferSales + $qrisSales + $otherNonCashSales;
        $totalSales = $cashSales + $totalNonCashSales;

        // 2. Cash Drawer in/out transactions
        $cashInQuery = CashTransaction::whereBetween('transaction_date', [$start, $end])
            ->where('type', 'in');
        BranchContext::applyScope($cashInQuery, 'branch_id');
        $cashIn = (float) $cashInQuery->sum('amount');

        $cashOutQuery = CashTransaction::whereBetween('transaction_date', [$start, $end])
            ->where('type', 'out');
        BranchContext::applyScope($cashOutQuery, 'branch_id');
        $cashOut = (float) $cashOutQuery->sum('amount');

        // 3. Cash returns refunds
        $cashRefundsQuery = SaleReturn::whereBetween('created_at', [$start, $end])
            ->where('refund_method', 'cash');
        BranchContext::applyScope($cashRefundsQuery, 'branch_id');
        $cashRefunds = (float) $cashRefundsQuery->sum('total_refund');

        $netCashDrawer = $cashSales + $cashIn - $cashOut - $cashRefunds;

        // 4. Cash Transactions log list
        $cashLogsQuery = CashTransaction::with('user')
            ->whereBetween('transaction_date', [$start, $end]);
        BranchContext::applyScope($cashLogsQuery, 'branch_id');
        $cashLogs = $cashLogsQuery
            ->latest('transaction_date')
            ->get();

        // 5. Detail transaksi per metode pembayaran (termasuk pecahan split payment) untuk modal
        $detailSalesQuery = Sale::with(['customer', 'user', 'details.product.unit', 'payments'])
            ->where('status', 'completed')
            ->whereBetween('transaction_date', [$start, $end])
            ->orderByDesc('transaction_date');
        BranchContext::applyScope($detailSalesQuery, 'branch_id');
        $detailSales = $detailSalesQuery->get();

        $transactionsByMethod = [];
        foreach ($detailSales as $sale) {
            if ($sale->payment_method === 'split') {
                $groupedPayments = $sale->payments->groupBy('payment_method');
                foreach ($groupedPayments as $payMethod => $payRows) {
                    $mKey = (string) $payMethod;
                    $transactionsByMethod[$mKey][] = (object) [
                        'sale' => $sale,
                        'method' => $mKey,
                        'amount' => (float) $payRows->sum('amount'),
                        'is_split' => true,
                        'split_note' => $sale->payments->map(fn ($p) => strtoupper((string) $p->payment_method) . ': Rp' . number_format((float) $p->amount, 0, ',', '.'))->implode(', '),
                    ];
                }
            } else {
                $mKey = (string) $sale->payment_method;
                $transactionsByMethod[$mKey][] = (object) [
                    'sale' => $sale,
                    'method' => $mKey,
                    'amount' => (float) $sale->grand_total,
                    'is_split' => false,
                    'split_note' => '',
                ];
            }
        }

        return [
            'sales_by_method' => $salesByMethod,
            'transactions_by_method' => $transactionsByMethod,
            'cash_logs' => $cashLogs,
            'summary' => [
                'cash_sales' => $cashSales,
                'transfer_sales' => $transferSales,
                'qris_sales' => $qrisSales,
                'other_non_cash_sales' => $otherNonCashSales,
                'total_non_cash_sales' => $totalNonCashSales,
                'total_sales' => $totalSales,
                'cash_in' => $cashIn,
                'cash_out' => $cashOut,
                'cash_refunds' => $cashRefunds,
                'net_cash_drawer' => $netCashDrawer,
                'total_store_funds_received' => $totalSales + $cashIn - $cashOut - $cashRefunds,
            ],
        ];
    }

    /**
     * 6. Get Sales By Cashier Report (Laporan Penjualan per Kasir).
     */
    public function getSalesByCashierReport(Carbon $start, Carbon $end, ?int $userId = null): array
    {
        $query = Sale::select(
                'user_id',
                DB::raw('COUNT(id) as total_transactions'),
                DB::raw('SUM(subtotal) as total_subtotal'),
                DB::raw('SUM(discount_amount) as total_discount'),
                DB::raw('SUM(voucher_discount) as total_voucher_discount'),
                DB::raw('SUM(tax_amount) as total_tax'),
                DB::raw('SUM(grand_total) as total_grand_total')
            )
            ->where('status', 'completed')
            ->whereBetween('transaction_date', [$start, $end]);
        BranchContext::applyScope($query, 'branch_id');

        if ($userId) {
            $query->where('user_id', $userId);
        }

        $query->groupBy('user_id')
              ->orderByDesc('total_grand_total');

        $cashierSales = $query->get();

        // Hitung retur per kasir untuk nota pada periode ini
        $returnsByCashierQuery = SaleReturn::select(
                'sales.user_id',
                DB::raw('SUM(sale_returns.total_refund) as total_returns')
            )
            ->join('sales', 'sales.id', '=', 'sale_returns.sale_id')
            ->where('sales.status', 'completed')
            ->where('sale_returns.refund_method', '!=', 'none')
            ->whereBetween('sales.transaction_date', [$start, $end]);
        BranchContext::applyScope($returnsByCashierQuery, 'sales.branch_id');
        $returnsByCashier = $returnsByCashierQuery
            ->groupBy('sales.user_id')
            ->pluck('total_returns', 'user_id');

        $userModels = \App\Models\User::with('role')->whereIn('id', $cashierSales->pluck('user_id')->filter())->get()->keyBy('id');

        foreach ($cashierSales as $item) {
            $item->gross_grand_total = (float) $item->total_grand_total;
            $item->total_returns = (float) ($returnsByCashier[$item->user_id] ?? 0);
            $item->total_grand_total = max(0.0, $item->gross_grand_total - $item->total_returns);
        }

        $cashierSales = $cashierSales->sortByDesc('total_grand_total')->values();

        $overallTurnover = (float) $cashierSales->sum('total_grand_total');
        $overallReturns = (float) $cashierSales->sum('total_returns');
        $overallTransactions = (int) $cashierSales->sum('total_transactions');

        foreach ($cashierSales as $item) {
            $user = $userModels->get($item->user_id);
            $item->cashier_name = $user?->name ?? 'Kasir #' . $item->user_id;
            $item->cashier_username = $user?->username ?? '-';
            $item->cashier_role = $user?->role?->name ?? 'Kasir';
            $item->avg_per_transaction = $item->total_transactions > 0 ? ($item->total_grand_total / $item->total_transactions) : 0;
            $item->contribution_percentage = $overallTurnover > 0 ? ($item->total_grand_total / $overallTurnover) * 100 : 0;
        }

        // Ambil detail transaksi per kasir untuk modal rincian saat nama kasir diklik
        $salesByCashier = collect();
        $cashierIds = $cashierSales->pluck('user_id')->filter()->values()->all();
        if (!empty($cashierIds)) {
            $detailSalesQuery = Sale::with(['customer', 'details.product.unit', 'returns'])
                ->where('status', 'completed')
                ->whereBetween('transaction_date', [$start, $end])
                ->whereIn('user_id', $cashierIds);
            BranchContext::applyScope($detailSalesQuery, 'branch_id');

            $salesByCashier = $detailSalesQuery
                ->orderByDesc('transaction_date')
                ->get()
                ->groupBy(fn (Sale $sale) => (string) $sale->user_id);
        }

        return [
            'cashiers' => $cashierSales,
            'sales_by_cashier' => $salesByCashier,
            'summary' => [
                'total_cashiers_count' => $cashierSales->count(),
                'overall_turnover' => $overallTurnover,
                'overall_returns' => $overallReturns,
                'overall_transactions' => $overallTransactions,
                'avg_store_basket_size' => $overallTransactions > 0 ? ($overallTurnover / $overallTransactions) : 0,
            ],
        ];
    }

    /**
     * 7. Get Daily Income Report (Laporan Pendapatan Harian - Opsi B).
     *
     * Columns:
     * - TANGGAL
     * - PENJUALAN (Grand Total penjualan completed pada tanggal tsb)
     * - PEMBAYARAN REAL KIOS (CASH + TF + QRIS yang benar-benar diterima di tanggal tsb)
     * - CASH (Penjualan tunai + DP piutang tunai + Pelunasan piutang tunai pada tanggal tsb)
     * - TF (Penjualan transfer/debit + DP piutang TF/debit + Pelunasan piutang TF/debit pada tanggal tsb)
     * - QRIS (Penjualan QRIS + DP piutang QRIS + Pelunasan piutang QRIS pada tanggal tsb)
     * - CREDIT (Nilai piutang awal pada tanggal transaksi: grand_total - initial_dp)
     * - MODAL (HPP barang terjual pada tanggal tsb: SUM(qty * cost_price))
     * - LABA KOTOR (PENJUALAN - MODAL)
     */
    public function getIncomeReport(Carbon $start, Carbon $end): array
    {
        $salesQuery = Sale::with(['details', 'returns.details', 'returns.exchanges', 'paymentAllocations.receivablePayment', 'payments'])
            ->where('status', 'completed')
            ->whereBetween('transaction_date', [$start, $end])
            ->orderBy('transaction_date', 'asc');
        BranchContext::applyScope($salesQuery, 'branch_id');
        $sales = $salesQuery->get();

        // Subsequent receivable payments (cicilan/pelunasan uang riil di luar DP awal & di luar potongan retur)
        $subsequentPaymentsQuery = ReceivablePayment::with(['customer', 'user', 'allocations.sale'])
            ->whereBetween('payment_date', [$start, $end])
            ->where('payment_method', '!=', 'return')
            ->where(function ($q) {
                $q->whereNull('notes')
                  ->orWhere(function ($sq) {
                      $sq->where('notes', 'not like', 'Uang Muka (DP)%')
                         ->where('notes', 'not like', 'Potongan Retur%');
                  });
            })
            ->orderBy('payment_date', 'asc');
        BranchContext::applyScope($subsequentPaymentsQuery, 'branch_id');
        $subsequentPayments = $subsequentPaymentsQuery->get();

        $dailyMap = [];

        $initDay = function (string $dateKey) use (&$dailyMap) {
            if (!isset($dailyMap[$dateKey])) {
                $dailyMap[$dateKey] = [
                    'date' => $dateKey,
                    'total_transactions' => 0,
                    'penjualan' => 0.0,
                    'pembayaran_real_kios' => 0.0,
                    'cash' => 0.0,
                    'tf' => 0.0,
                    'qris' => 0.0,
                    'credit' => 0.0,
                    'modal' => 0.0,
                    'laba_kotor' => 0.0,
                    'debt_repayment' => 0.0,
                    'voucher_discount' => 0.0,
                ];
            }
        };

        $addPaymentByMethod = function (string $dateKey, string $method, float $amount) use (&$dailyMap) {
            if ($amount == 0) {
                return;
            }
            $method = strtolower($method);
            if ($method === 'cash') {
                $dailyMap[$dateKey]['cash'] += $amount;
            } elseif ($method === 'qris') {
                $dailyMap[$dateKey]['qris'] += $amount;
            } else {
                // transfer, debit, credit_card, dll masuk ke kolom TF
                $dailyMap[$dateKey]['tf'] += $amount;
            }
        };

        // Ambil daftar CashTransaction kategori 'shipping' (ongkir yang dibayar dari laci kasir)
        $shippingDrawerMap = CashTransaction::query()
            ->where('type', 'out')
            ->where('category', 'shipping')
            ->where('reference_type', Sale::class)
            ->whereIn('reference_id', $sales->pluck('id'))
            ->pluck('amount', 'reference_id');

        foreach ($sales as $sale) {
            $dateKey = $sale->transaction_date->format('Y-m-d');
            $initDay($dateKey);

            $grandTotal = (float) $sale->grand_total;
            $voucherDiscount = (float) $sale->voucher_discount;
            $shippingCost = (float) $sale->shipping_cost;
            // Voucher tidak mengurangi nilai penjualan & laba kotor (tetap diinformasikan terpisah)
            $productGrossTotal = max(0.0, $grandTotal + $voucherDiscount - $shippingCost);

            $saleModal = 0.0;
            foreach ($sale->details as $detail) {
                $saleModal += ((float) $detail->qty * (float) $detail->cost_price);
            }

            // Hitung potongan retur pada nota penjualan ini (memperhitungkan tukar barang)
            $returnedRevenue = 0.0;
            $returnedModal = 0.0;
            foreach ($sale->returns as $saleReturn) {
                if ($saleReturn->is_exchange && $saleReturn->exchanges->isEmpty() && (float) $saleReturn->exchange_total <= 0) {
                    continue;
                }
                $returnedRevenue += $saleReturn->net_returned_amount;
                foreach ($saleReturn->details as $retDetail) {
                    $origDetail = $sale->details->firstWhere('product_id', $retDetail->product_id);
                    $unitCost = (float) ($retDetail->cost_price > 0 ? $retDetail->cost_price : ($origDetail?->cost_price ?? 0));
                    $returnedModal += ($unitCost * (float) $retDetail->qty);
                }
                foreach ($saleReturn->exchanges as $exDetail) {
                    $returnedModal -= ((float) $exDetail->cost_price * (float) $exDetail->qty);
                }
            }

            // Opsi 1: PENJUALAN murni nilai barang bersih (tanpa ongkir, tanpa potongan voucher)
            $netProductSales = max(0.0, $productGrossTotal - $returnedRevenue);
            $netGrandTotal = max(0.0, $grandTotal - $returnedRevenue);
            $netSaleModal = max(0.0, $saleModal - $returnedModal);

            $dailyMap[$dateKey]['total_transactions'] += 1;
            $dailyMap[$dateKey]['penjualan'] += $netProductSales;
            $dailyMap[$dateKey]['modal'] += $netSaleModal;
            $dailyMap[$dateKey]['voucher_discount'] += $voucherDiscount;

            $shippingFromDrawer = (float) ($shippingDrawerMap[$sale->id] ?? 0.0);
            // Jika ada ongkir tapi tidak diambil dari laci kasir, maka yang masuk ke pembayaran toko hanya senilai produk (tagihan riil)
            $realProductTarget = max(0.0, ($grandTotal - $shippingCost) - $returnedRevenue);
            $effectiveCustomerTarget = ($shippingCost > 0 && $shippingFromDrawer <= 0)
                ? $realProductTarget
                : $netGrandTotal;

            if ($sale->payment_method === 'debt') {
                // Hitung alokasi pasca-checkout (cicilan lanjutan & potongan retur)
                $postCheckoutAllocated = 0.0;
                foreach ($sale->paymentAllocations as $alloc) {
                    $notes = (string) ($alloc->receivablePayment?->notes ?? '');
                    if (!str_starts_with($notes, 'Uang Muka (DP)')) {
                        $postCheckoutAllocated += (float) $alloc->amount;
                    }
                }

                // DP awal murni saat transaksi berlangsung
                $initialDp = max(0.0, min($grandTotal, (float) $sale->paid_amount - $postCheckoutAllocated));
                $initialCredit = max(0.0, $grandTotal - $initialDp);

                // Jika ada retur pada nota kasbon ini, potong nilai Credit terlebih dahulu, lalu kelebihannya potong DP
                $creditReducedByReturn = min($initialCredit, $returnedRevenue);
                $netInitialCredit = max(0.0, $initialCredit - $creditReducedByReturn);
                $dpReducedByReturn = max(0.0, $returnedRevenue - $creditReducedByReturn);
                $netInitialDp = max(0.0, $initialDp - $dpReducedByReturn);

                $dailyMap[$dateKey]['credit'] += $netInitialCredit;

                if ($netInitialDp > 0) {
                    $dpMethod = $sale->dp_payment_method ?? 'cash';
                    $addPaymentByMethod($dateKey, $dpMethod, $netInitialDp);
                }
            } elseif ($sale->payment_method === 'split' && $sale->payments->isNotEmpty()) {
                $totalSplitNet = (float) $sale->payments->sum('amount');
                $scaleRatio = ($totalSplitNet > 0 && $grandTotal > 0) ? ($effectiveCustomerTarget / $totalSplitNet) : 1.0;

                foreach ($sale->payments as $sp) {
                    $effectiveAmount = round((float) $sp->amount * $scaleRatio, 2);
                    $addPaymentByMethod($dateKey, $sp->payment_method ?? 'cash', $effectiveAmount);
                }
            } else {
                $addPaymentByMethod($dateKey, $sale->payment_method ?? 'cash', $effectiveCustomerTarget);
            }

            // Opsi 1: Jika ongkir diambil tunai dari laci kasir untuk kurir, kurangi kolom CASH sebesar ongkir tersebut
            if ($shippingFromDrawer > 0) {
                $dailyMap[$dateKey]['cash'] -= $shippingFromDrawer;
            }
        }

        // Tambahkan pelunasan/cicilan piutang lanjutan pada tanggal pembayaran diterima (Opsi B)
        $repaymentsByDate = [];
        foreach ($subsequentPayments as $payment) {
            $dateKey = $payment->payment_date->format('Y-m-d');
            $initDay($dateKey);

            $paidAmount = (float) $payment->total_paid;
            $method = $payment->payment_method ?? 'cash';

            $addPaymentByMethod($dateKey, $method, $paidAmount);
            $dailyMap[$dateKey]['debt_repayment'] += $paidAmount;
            $repaymentsByDate[$dateKey][] = $payment;
        }

        ksort($dailyMap);

        $records = collect();
        foreach ($dailyMap as $dateKey => $row) {
            $row['pembayaran_real_kios'] = $row['cash'] + $row['tf'] + $row['qris'];
            $row['laba_kotor'] = $row['penjualan'] - $row['modal'];
            $records->push((object) $row);
        }

        $totalPenjualan = (float) $records->sum('penjualan');
        $totalPembayaranReal = (float) $records->sum('pembayaran_real_kios');
        $totalCash = (float) $records->sum('cash');
        $totalTf = (float) $records->sum('tf');
        $totalQris = (float) $records->sum('qris');
        $totalCredit = (float) $records->sum('credit');
        $totalModal = (float) $records->sum('modal');
        $totalLabaKotor = (float) $records->sum('laba_kotor');
        $totalDebtRepayment = (float) $records->sum('debt_repayment');
        $totalVoucherDiscount = (float) $records->sum('voucher_discount');
        $totalTransactions = (int) $records->sum('total_transactions');

        return [
            'records' => $records,
            'repayments_by_date' => $repaymentsByDate,
            'summary' => [
                'total_days' => $records->count(),
                'total_transactions' => $totalTransactions,
                'total_penjualan' => $totalPenjualan,
                'total_pembayaran_real_kios' => $totalPembayaranReal,
                'total_cash' => $totalCash,
                'total_tf' => $totalTf,
                'total_qris' => $totalQris,
                'total_credit' => $totalCredit,
                'total_modal' => $totalModal,
                'total_laba_kotor' => $totalLabaKotor,
                'total_debt_repayment' => $totalDebtRepayment,
                'total_voucher_discount' => $totalVoucherDiscount,
                'gross_margin_percentage' => $totalPenjualan > 0 ? ($totalLabaKotor / $totalPenjualan) * 100 : 0,
            ],
        ];
    }

    /**
     * Detail drill-down untuk 3 kartu KPI Laporan Pendapatan Harian:
     * - sales        : daftar nota pembentuk Total Penjualan (Omset)
     * - real-payment : daftar uang riil masuk (Cash, TF, QRIS) dari penjualan + pelunasan piutang
     * - credit       : daftar nota kasbon pembentuk Total Credit (Piutang Baru)
     */
    public function getIncomeDetail(Carbon $start, Carbon $end, string $type): array
    {
        $salesQuery = Sale::with([
            'customer',
            'user',
            'details',
            'returns.details',
            'returns.exchanges',
            'paymentAllocations.receivablePayment',
            'payments',
        ])
            ->where('status', 'completed')
            ->whereBetween('transaction_date', [$start, $end])
            ->orderBy('transaction_date', 'asc');
        BranchContext::applyScope($salesQuery, 'branch_id');
        $sales = $salesQuery->get();

        $subsequentPaymentsQuery = ReceivablePayment::with(['customer', 'user', 'allocations.sale'])
            ->whereBetween('payment_date', [$start, $end])
            ->where('payment_method', '!=', 'return')
            ->where(function ($q) {
                $q->whereNull('notes')
                  ->orWhere(function ($sq) {
                      $sq->where('notes', 'not like', 'Uang Muka (DP)%')
                         ->where('notes', 'not like', 'Potongan Retur%');
                  });
            })
            ->orderBy('payment_date', 'asc');
        BranchContext::applyScope($subsequentPaymentsQuery, 'branch_id');
        $subsequentPayments = $subsequentPaymentsQuery->get();

        $shippingDrawerMap = CashTransaction::query()
            ->where('type', 'out')
            ->where('category', 'shipping')
            ->where('reference_type', Sale::class)
            ->whereIn('reference_id', $sales->pluck('id'))
            ->pluck('amount', 'reference_id');

        $salesRows = collect();
        $realPaymentRows = collect();
        $creditRows = collect();

        foreach ($sales as $sale) {
            $grandTotal = (float) $sale->grand_total;
            $voucherDiscount = (float) $sale->voucher_discount;
            $shippingCost = (float) $sale->shipping_cost;
            // Voucher tidak mengurangi nilai penjualan & laba kotor (selaras dengan Laba Rugi & Pendapatan Harian)
            $productGrossTotal = max(0.0, $grandTotal + $voucherDiscount - $shippingCost);

            $saleModal = 0.0;
            foreach ($sale->details as $detail) {
                $saleModal += ((float) $detail->qty * (float) $detail->cost_price);
            }

            $returnedRevenue = 0.0;
            $returnedModal = 0.0;
            foreach ($sale->returns as $saleReturn) {
                if ($saleReturn->is_exchange && $saleReturn->exchanges->isEmpty() && (float) $saleReturn->exchange_total <= 0) {
                    continue;
                }
                $returnedRevenue += $saleReturn->net_returned_amount;
                foreach ($saleReturn->details as $retDetail) {
                    $origDetail = $sale->details->firstWhere('product_id', $retDetail->product_id);
                    $unitCost = (float) ($retDetail->cost_price > 0 ? $retDetail->cost_price : ($origDetail?->cost_price ?? 0));
                    $returnedModal += ($unitCost * (float) $retDetail->qty);
                }
                foreach ($saleReturn->exchanges as $exDetail) {
                    $returnedModal -= ((float) $exDetail->cost_price * (float) $exDetail->qty);
                }
            }

            $netProductSales = max(0.0, $productGrossTotal - $returnedRevenue);
            $netGrandTotal = max(0.0, $grandTotal - $returnedRevenue);
            $netSaleModal = max(0.0, $saleModal - $returnedModal);
            $labaKotor = $netProductSales - $netSaleModal;

            $salesRows->push((object) [
                'sale' => $sale,
                'transaction_date' => $sale->transaction_date,
                'product_gross_total' => $productGrossTotal,
                'voucher_discount' => $voucherDiscount,
                'returned_revenue' => $returnedRevenue,
                'net_sales' => $netProductSales,
                'modal' => $netSaleModal,
                'laba_kotor' => $labaKotor,
            ]);

            $shippingFromDrawer = (float) ($shippingDrawerMap[$sale->id] ?? 0.0);
            $realProductTarget = max(0.0, ($grandTotal - $shippingCost) - $returnedRevenue);
            $effectiveCustomerTarget = ($shippingCost > 0 && $shippingFromDrawer <= 0)
                ? $realProductTarget
                : $netGrandTotal;

            $rowCash = 0.0;
            $rowTf = 0.0;
            $rowQris = 0.0;
            $addMethod = function (string $method, float $amt) use (&$rowCash, &$rowTf, &$rowQris) {
                if ($amt == 0.0) {
                    return;
                }
                $m = strtolower($method);
                if ($m === 'cash') {
                    $rowCash += $amt;
                } elseif ($m === 'qris') {
                    $rowQris += $amt;
                } else {
                    $rowTf += $amt;
                }
            };

            if ($sale->payment_method === 'debt') {
                $postCheckoutAllocated = 0.0;
                foreach ($sale->paymentAllocations as $alloc) {
                    $notes = (string) ($alloc->receivablePayment?->notes ?? '');
                    if (!str_starts_with($notes, 'Uang Muka (DP)')) {
                        $postCheckoutAllocated += (float) $alloc->amount;
                    }
                }

                $initialDp = max(0.0, min($grandTotal, (float) $sale->paid_amount - $postCheckoutAllocated));
                $initialCredit = max(0.0, $grandTotal - $initialDp);

                $creditReducedByReturn = min($initialCredit, $returnedRevenue);
                $netInitialCredit = max(0.0, $initialCredit - $creditReducedByReturn);
                $dpReducedByReturn = max(0.0, $returnedRevenue - $creditReducedByReturn);
                $netInitialDp = max(0.0, $initialDp - $dpReducedByReturn);

                if ($netInitialDp > 0) {
                    $addMethod($sale->dp_payment_method ?? 'cash', $netInitialDp);
                }

                if ($netInitialCredit > 0 || $initialCredit > 0) {
                    $creditRows->push((object) [
                        'sale' => $sale,
                        'transaction_date' => $sale->transaction_date,
                        'grand_total' => $grandTotal,
                        'returned_revenue' => $returnedRevenue,
                        'initial_dp' => $netInitialDp,
                        'dp_method' => $sale->dp_payment_method,
                        'net_credit' => $netInitialCredit,
                        'current_remaining_debt' => max(0.0, (float) $sale->grand_total - (float) $sale->paid_amount),
                    ]);
                }
            } elseif ($sale->payment_method === 'split' && $sale->payments->isNotEmpty()) {
                $totalSplitNet = (float) $sale->payments->sum('amount');
                $scaleRatio = ($totalSplitNet > 0 && $grandTotal > 0) ? ($effectiveCustomerTarget / $totalSplitNet) : 1.0;

                foreach ($sale->payments as $sp) {
                    $effectiveAmount = round((float) $sp->amount * $scaleRatio, 2);
                    $addMethod($sp->payment_method ?? 'cash', $effectiveAmount);
                }
            } else {
                $addMethod($sale->payment_method ?? 'cash', $effectiveCustomerTarget);
            }

            if ($shippingFromDrawer > 0) {
                $rowCash -= $shippingFromDrawer;
            }

            $realTotal = $rowCash + $rowTf + $rowQris;
            if ($realTotal != 0.0 || $shippingFromDrawer > 0) {
                $realPaymentRows->push((object) [
                    'source' => 'sale',
                    'timestamp' => $sale->transaction_date,
                    'reference_number' => $sale->invoice_number,
                    'sale' => $sale,
                    'payment' => null,
                    'customer' => $sale->customer,
                    'user' => $sale->user,
                    'method_label' => $sale->payment_method === 'debt'
                        ? ('DP ' . strtoupper((string) ($sale->dp_payment_method ?? 'cash')))
                        : strtoupper((string) ($sale->payment_method ?? 'cash')),
                    'cash' => $rowCash,
                    'tf' => $rowTf,
                    'qris' => $rowQris,
                    'total' => $realTotal,
                    'shipping_from_drawer' => $shippingFromDrawer,
                    'notes' => $sale->payment_method === 'debt' ? 'Uang Muka (DP) transaksi kasbon' : ($sale->notes ?? ''),
                ]);
            }
        }

        foreach ($subsequentPayments as $payment) {
            $paidAmount = (float) $payment->total_paid;
            $method = strtolower((string) ($payment->payment_method ?? 'cash'));
            $pCash = $method === 'cash' ? $paidAmount : 0.0;
            $pQris = $method === 'qris' ? $paidAmount : 0.0;
            $pTf = ($method !== 'cash' && $method !== 'qris') ? $paidAmount : 0.0;

            $realPaymentRows->push((object) [
                'source' => 'repayment',
                'timestamp' => $payment->payment_date,
                'reference_number' => $payment->payment_number,
                'sale' => null,
                'payment' => $payment,
                'customer' => $payment->customer,
                'user' => $payment->user,
                'method_label' => strtoupper($method),
                'cash' => $pCash,
                'tf' => $pTf,
                'qris' => $pQris,
                'total' => $paidAmount,
                'shipping_from_drawer' => 0.0,
                'notes' => $payment->notes ?? 'Pelunasan / cicilan piutang',
            ]);
        }

        $realPaymentRows = $realPaymentRows
            ->sortBy(fn ($r) => $r->timestamp?->timestamp ?? 0)
            ->values();

        return [
            'type' => $type,
            'sales_rows' => $salesRows,
            'real_payment_rows' => $realPaymentRows,
            'credit_rows' => $creditRows,
            'summary' => [
                'total_transactions' => $salesRows->count(),
                'total_penjualan' => (float) $salesRows->sum('net_sales'),
                'total_modal' => (float) $salesRows->sum('modal'),
                'total_laba_kotor' => (float) $salesRows->sum('laba_kotor'),
                'total_pembayaran_real_kios' => (float) $realPaymentRows->sum('total'),
                'total_cash' => (float) $realPaymentRows->sum('cash'),
                'total_tf' => (float) $realPaymentRows->sum('tf'),
                'total_qris' => (float) $realPaymentRows->sum('qris'),
                'total_debt_repayment' => (float) $realPaymentRows->where('source', 'repayment')->sum('total'),
                'repayment_count' => $realPaymentRows->where('source', 'repayment')->count(),
                'total_credit' => (float) $creditRows->sum('net_credit'),
                'total_credit_remaining_now' => (float) $creditRows->sum('current_remaining_debt'),
                'credit_count' => $creditRows->count(),
            ],
        ];
    }

    /**
     * 8. Get Profit Allocation Report (Laporan Alokasi / Pembagian Laba Kotor).
     */
    public static function defaultProfitAllocationItems(): array
    {
        return [
            ['key' => 'sdm', 'label' => 'SDM', 'name' => 'SDM 30%', 'percentage' => 30],
            ['key' => 'laba_bersih', 'label' => 'LABA BERSIH', 'name' => 'LABA BERSIH 30%', 'percentage' => 30],
            ['key' => 'manajemen_resiko', 'label' => 'MANAJEMEN RESIKO', 'name' => 'MANAJEMEN RESIKO 10%', 'percentage' => 10],
            ['key' => 'operasional_gudang', 'label' => 'OPERASIONAL GUDANG', 'name' => 'OPERASIONAL GUDANG 5%', 'percentage' => 5],
            ['key' => 'transportasi', 'label' => 'TRANSPORTASI', 'name' => 'TRANSPORTASI 5%', 'percentage' => 5],
            ['key' => 'marketing', 'label' => 'MARKETING', 'name' => 'MARKETING 8%', 'percentage' => 8],
            ['key' => 'adm', 'label' => 'ADM', 'name' => 'ADM 2%', 'percentage' => 2],
            ['key' => 'peralatan', 'label' => 'PERALATAN', 'name' => 'PERALATAN 7%', 'percentage' => 7],
            ['key' => 'pajak', 'label' => 'PAJAK', 'name' => 'PAJAK 3%', 'percentage' => 3],
        ];
    }

    public static function getProfitAllocationItems(): array
    {
        $rawConfig = \App\Models\Setting::get('profit_allocation_config');
        $decoded = is_string($rawConfig) ? json_decode($rawConfig, true) : null;

        if (!is_array($decoded) || empty($decoded)) {
            return self::defaultProfitAllocationItems();
        }

        $items = [];
        foreach ($decoded as $idx => $item) {
            $label = trim((string) ($item['label'] ?? $item['name'] ?? 'POS ' . ($idx + 1)));
            // Strip trailing percentage if user typed it in label so we don't duplicate it
            $cleanLabel = trim((string) preg_replace('/\s*\d+(?:[.,]\d+)?%\s*$/u', '', $label));
            if ($cleanLabel === '') {
                $cleanLabel = $label;
            }
            $pct = (float) ($item['percentage'] ?? 0);
            $pctFormatted = rtrim(rtrim(number_format($pct, 2, '.', ''), '0'), '.');
            $key = !empty($item['key'])
                ? (string) $item['key']
                : (\Illuminate\Support\Str::slug($cleanLabel, '_') ?: ('pos_' . ($idx + 1)));

            $items[] = [
                'key' => $key,
                'label' => $cleanLabel,
                'name' => "{$cleanLabel} {$pctFormatted}%",
                'percentage' => $pct,
            ];
        }

        return $items;
    }

    public static function profitAllocationSettingKey(Carbon $start, Carbon $end): string
    {
        return 'profit_allocation_credits_' . $start->format('Ymd') . '_' . $end->format('Ymd');
    }

    public function getProfitAllocationReport(Carbon $start, Carbon $end, ?array $overrideCredits = null): array
    {
        $profitLoss = $this->getProfitLossReport($start, $end);
        $grossProfit = (float) ($profitLoss['gross_profit'] ?? 0.0);

        $settingKey = self::profitAllocationSettingKey($start, $end);
        $rawSaved = \App\Models\Setting::get($settingKey);
        $savedCredits = is_string($rawSaved) ? (json_decode($rawSaved, true) ?: []) : [];

        if (is_array($overrideCredits) && !empty($overrideCredits)) {
            foreach ($overrideCredits as $k => $v) {
                if (is_string($v)) {
                    $v = str_replace(['Rp', 'rp', ' ', '.'], '', $v);
                    $v = str_replace(',', '.', $v);
                }
                $savedCredits[$k] = max(0.0, (float) $v);
            }
        }

        $items = self::getProfitAllocationItems();
        $allocations = collect();
        $runningDebit = 0.0;
        $totalItems = count($items);

        foreach ($items as $idx => $item) {
            $pct = (float) $item['percentage'];
            if ($idx === $totalItems - 1 && $grossProfit != 0) {
                $debit = round($grossProfit - $runningDebit);
            } else {
                $debit = round(($grossProfit * $pct) / 100);
                $runningDebit += $debit;
            }

            $key = $item['key'];
            $credit = isset($savedCredits[$key]) ? max(0.0, (float) $savedCredits[$key]) : 0.0;

            $allocations->push((object) [
                'key' => $key,
                'label' => $item['label'] ?? $item['name'],
                'name' => $item['name'],
                'percentage' => $pct,
                'debit' => $debit,
                'credit' => $credit,
                'balance' => $debit - $credit,
            ]);
        }

        $totalDebit = (float) $allocations->sum('debit');
        $totalCredit = (float) $allocations->sum('credit');
        $remainingBalance = $totalDebit - $totalCredit;

        return [
            'allocations' => $allocations,
            'summary' => [
                'total_revenue' => (float) ($profitLoss['total_revenue'] ?? 0.0),
                'total_cogs' => (float) ($profitLoss['total_cogs'] ?? 0.0),
                'total_expenses_and_shrinkage' => (float) ($profitLoss['total_expenses_and_shrinkage'] ?? 0.0),
                'gross_profit' => $grossProfit,
                'total_percentage' => (float) $allocations->sum('percentage'),
                'total_debit' => $totalDebit,
                'total_credit' => $totalCredit,
                'remaining_balance' => $remainingBalance,
            ],
        ];
    }

    /**
     * Ringkasan perbandingan performa lintas cabang (untuk Dashboard & Laporan Konsolidasi).
     */
    public function getBranchComparisonSummary(Carbon $start, Carbon $end): array
    {
        $branches = Branch::where('status', true)
            ->orderByDesc('is_headquarters')
            ->orderBy('name')
            ->get();

        $rows = collect();
        $totals = [
            'transactions' => 0,
            'net_sales' => 0.0,
            'cogs' => 0.0,
            'gross_profit' => 0.0,
            'products_count' => 0,
            'low_stock_count' => 0,
            'inventory_value' => 0.0,
        ];

        foreach ($branches as $branch) {
            $sales = Sale::with(['details', 'returns.details', 'returns.exchanges'])
                ->where('branch_id', $branch->id)
                ->where('status', 'completed')
                ->whereBetween('transaction_date', [$start, $end])
                ->get();

            $subtotal = (float) $sales->sum('subtotal');
            $discounts = (float) $sales->sum('discount_amount');
            $voucherDiscount = (float) $sales->sum('voucher_discount');
            $grossGrandTotal = (float) $sales->sum('grand_total');
            $returns = 0.0;
            $grossCogs = 0.0;
            $returnedCogs = 0.0;

            foreach ($sales as $sale) {
                foreach ($sale->details as $d) {
                    $grossCogs += ((float) $d->cost_price * (float) $d->qty);
                }
                foreach ($sale->returns as $ret) {
                    if ($ret->is_exchange && $ret->exchanges->isEmpty() && (float) $ret->exchange_total <= 0) {
                        continue;
                    }
                    $returns += $ret->net_returned_amount;
                    foreach ($ret->details as $rd) {
                        $orig = $sale->details->firstWhere('product_id', $rd->product_id);
                        $unitCost = (float) ($rd->cost_price > 0 ? $rd->cost_price : ($orig?->cost_price ?? 0));
                        $returnedCogs += ($unitCost * (float) $rd->qty);
                    }
                    foreach ($ret->exchanges as $ex) {
                        $returnedCogs -= ((float) $ex->cost_price * (float) $ex->qty);
                    }
                }
            }

            $netProductRevenue = max(0.0, $subtotal - $discounts - $returns);
            $netGrandTotal = max(0.0, $grossGrandTotal - $returns);
            $netCogs = max(0.0, $grossCogs - $returnedCogs);

            $expenses = (float) CashTransaction::where('branch_id', $branch->id)
                ->whereBetween('transaction_date', [$start, $end])
                ->where('type', 'out')
                ->whereIn('category', ['expense', 'other'])
                ->sum('amount');

            $grossProfit = $netProductRevenue - $netCogs - $expenses;

            $products = Product::where('branch_id', $branch->id)->get(['stock', 'min_stock', 'cost_price']);
            $productsCount = $products->count();
            $lowStockCount = $products->filter(fn ($p) => (float) $p->stock <= (float) $p->min_stock)->count();
            $inventoryValue = (float) $products->sum(fn ($p) => (float) $p->stock * (float) $p->cost_price);

            $txCount = $sales->count();

            $rows->push((object) [
                'branch' => $branch,
                'transactions' => $txCount,
                'net_sales' => $netGrandTotal,
                'product_revenue' => $netProductRevenue,
                'voucher_discount' => $voucherDiscount,
                'cogs' => $netCogs,
                'expenses' => $expenses,
                'gross_profit' => $grossProfit,
                'products_count' => $productsCount,
                'low_stock_count' => $lowStockCount,
                'inventory_value' => $inventoryValue,
            ]);

            $totals['transactions'] += $txCount;
            $totals['net_sales'] += $netGrandTotal;
            $totals['cogs'] += $netCogs;
            $totals['gross_profit'] += $grossProfit;
            $totals['products_count'] += $productsCount;
            $totals['low_stock_count'] += $lowStockCount;
            $totals['inventory_value'] += $inventoryValue;
        }

        return [
            'branches' => $rows,
            'totals' => $totals,
        ];
    }
}
