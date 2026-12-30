<?php

use App\Http\Controllers\ActivityLogController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\BranchController;
use App\Http\Controllers\CategoryController;
use App\Http\Controllers\CustomerController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\MemberLevelController;
use App\Http\Controllers\PayableController;
use App\Http\Controllers\PosController;
use App\Http\Controllers\ProductController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\ProfitWalletController;
use App\Http\Controllers\PurchaseController;
use App\Http\Controllers\PurchaseReceiptController;
use App\Http\Controllers\PurchaseReturnController;
use App\Http\Controllers\ReceivableController;
use App\Http\Controllers\ReportController;
use App\Http\Controllers\RoleController;
use App\Http\Controllers\SaleController;
use App\Http\Controllers\SaleReturnController;
use App\Http\Controllers\SettingController;
use App\Http\Controllers\StockController;
use App\Http\Controllers\StockOpnameController;
use App\Http\Controllers\StockTransferController;
use App\Http\Controllers\SupplierController;
use App\Http\Controllers\UnitController;
use App\Http\Controllers\UserController;
use App\Http\Controllers\VoucherController;
use App\Http\Controllers\CashShiftController;
use App\Http\Controllers\CashTransactionController;
use Illuminate\Support\Facades\Route;

// Guest Authentication Routes
Route::middleware('guest')->group(function () {
    Route::get('/login', [AuthController::class, 'showLoginForm'])->name('login');
    Route::post('/login', [AuthController::class, 'login']);
});

// Public Signed Invoice PDF (untuk link kirim invoice PDF ke WhatsApp wa.me tanpa wajib login)
Route::get('/invoice/{sale}/pdf', [SaleController::class, 'publicInvoicePdf'])
    ->middleware('signed')
    ->name('sales.public-invoice-pdf');

// Authenticated Routes
Route::middleware('auth')->group(function () {
    // Logout
    Route::post('/logout', [AuthController::class, 'logout'])->name('logout');

    // Dashboard
    Route::get('/', [DashboardController::class, 'index'])->name('dashboard');

    // Profile Management
    Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::put('/profile', [ProfileController::class, 'update'])->name('profile.update');
    Route::put('/profile/password', [ProfileController::class, 'updatePassword'])->name('profile.password');

    // POS / Terminal Kasir
    Route::prefix('pos')->name('pos.')->middleware('permission:pos.access')->group(function () {
        Route::get('/', [PosController::class, 'index'])->name('index');
        Route::get('/search-product', [PosController::class, 'searchProduct'])->name('search');
        Route::get('/vouchers/available', [VoucherController::class, 'availableForPos'])->name('vouchers.available');
        Route::post('/vouchers/validate', [VoucherController::class, 'validateForPos'])->name('vouchers.validate');
        Route::post('/checkout', [PosController::class, 'checkout'])->name('checkout');
    });

    // Kelola Voucher & Kupon Barcode
    Route::prefix('vouchers')->name('vouchers.')->middleware('permission:vouchers.manage')->group(function () {
        Route::get('/', [VoucherController::class, 'index'])->name('index');
        Route::get('/create', [VoucherController::class, 'create'])->name('create');
        Route::post('/', [VoucherController::class, 'store'])->name('store');
        Route::post('/generate-batch', [VoucherController::class, 'generateBatch'])->name('generate-batch');
        Route::get('/print', [VoucherController::class, 'printCoupons'])->name('print');
        Route::get('/{voucher}', [VoucherController::class, 'show'])->name('show');
        Route::patch('/{voucher}/toggle', [VoucherController::class, 'toggleStatus'])->name('toggle');
        Route::delete('/{voucher}', [VoucherController::class, 'destroy'])->name('destroy');
    });

    // Shift Kasir
    Route::prefix('cash-shifts')->name('cash-shifts.')->group(function () {
        Route::middleware('permission:shifts.manage,pos.access')->group(function () {
            Route::get('/current', [CashShiftController::class, 'current'])->name('current');
            Route::post('/open', [CashShiftController::class, 'openShift'])->name('open');
            Route::post('/close', [CashShiftController::class, 'closeShift'])->name('close');
        });
        Route::middleware('permission:shifts.manage,pos.access,reports.finance')->group(function () {
            Route::get('/', [CashShiftController::class, 'index'])->name('index');
            Route::get('/excel', [CashShiftController::class, 'exportExcel'])->name('excel');
            Route::post('/{cashShift}/acknowledge-overage', [CashShiftController::class, 'acknowledgeOverage'])->name('acknowledge-overage');
            Route::get('/{cashShift}/pdf', [CashShiftController::class, 'downloadPdf'])->name('pdf');
            Route::get('/{cashShift}', [CashShiftController::class, 'show'])->name('show');
        });
    });

    Route::post('/cash-transactions', [CashTransactionController::class, 'store'])
        ->middleware('permission:shifts.manage,pos.access')
        ->name('cash-transactions.store');

    // Riwayat Penjualan & Cetak Struk
    Route::prefix('sales')->name('sales.')->middleware('permission:sales.view,pos.access')->group(function () {
        Route::get('/', [SaleController::class, 'index'])->name('index');
        Route::get('/{sale}', [SaleController::class, 'show'])->name('show');
        Route::get('/{sale}/receipt', [SaleController::class, 'printReceipt'])->name('receipt');
        Route::get('/{sale}/pdf', [SaleController::class, 'downloadPdf'])->name('pdf');
    });

    // Inventori & Produk
    Route::middleware('permission:products.view,products.manage')->group(function () {
        Route::get('/products/export/excel', [ProductController::class, 'exportExcel'])->name('products.export.excel');
        Route::match(['get', 'post'], '/products/print-barcode', [ProductController::class, 'printBarcode'])->name('products.barcode');
        Route::get('/products', [ProductController::class, 'index'])->name('products.index');
    });
    Route::middleware('permission:products.manage')->group(function () {
        Route::get('/products/import/template', [ProductController::class, 'downloadImportTemplate'])->name('products.import.template');
        Route::post('/products/import', [ProductController::class, 'importExcel'])->name('products.import');
        Route::delete('/products/bulk-destroy', [ProductController::class, 'bulkDestroy'])->name('products.bulk-destroy');
        Route::resource('products', ProductController::class)->except(['index', 'show']);
        Route::resource('categories', CategoryController::class);
        Route::resource('units', UnitController::class);
    });
    Route::get('/products/{product}', [ProductController::class, 'show'])
        ->middleware('permission:products.view,products.manage')
        ->name('products.show');

    // Manajemen Stok & Histori Keluar Masuk
    Route::middleware('permission:stocks.manage,reports.inventory')->group(function () {
        Route::get('/stocks', [StockController::class, 'index'])->name('stocks.index');
        Route::get('/stocks/history', [StockController::class, 'history'])->name('stocks.history');
        Route::get('/stocks/history/pdf', [StockController::class, 'exportHistoryPdf'])->name('stocks.history.pdf');
        Route::get('/stocks/{product}/card', [StockController::class, 'stockCard'])->name('stocks.card');
    });
    Route::middleware('permission:stocks.manage')->group(function () {
        Route::get('/stocks/history/manual/create', [StockController::class, 'createManualMovement'])->name('stocks.history.manual.create');
        Route::post('/stocks/history/manual', [StockController::class, 'storeManualMovement'])->name('stocks.history.manual');
        Route::resource('stock-opnames', StockOpnameController::class);
        Route::post('/stock-opname-reasons', [StockOpnameController::class, 'storeReason'])->name('stock-opname-reasons.store');
        Route::put('/stock-opname-reasons/{stockOpnameReason}', [StockOpnameController::class, 'updateReason'])->name('stock-opname-reasons.update');
        Route::delete('/stock-opname-reasons/{stockOpnameReason}', [StockOpnameController::class, 'destroyReason'])->name('stock-opname-reasons.destroy');
    });

    // Transfer Stok Antar Cabang
    Route::prefix('stock-transfers')->name('stock-transfers.')->middleware('permission:transfers.manage,stocks.manage')->group(function () {
        Route::get('/', [StockTransferController::class, 'index'])->name('index');
        Route::get('/create', [StockTransferController::class, 'create'])->name('create');
        Route::post('/', [StockTransferController::class, 'store'])->name('store');
        Route::get('/branch-products/{branch}', [StockTransferController::class, 'branchProducts'])->name('branch-products');
        Route::get('/{stockTransfer}', [StockTransferController::class, 'show'])->name('show');
    });

    // Pembelian (PO) & Supplier
    Route::middleware('permission:purchases.manage')->group(function () {
        Route::resource('purchases', PurchaseController::class);
        Route::resource('suppliers', SupplierController::class);
    });

    // Pengambilan Barang Gudang dari Owner (Masuk Stok)
    Route::prefix('purchase-receipts')->name('purchase-receipts.')->middleware('permission:purchases.receive,purchases.manage,stocks.manage')->group(function () {
        Route::get('/', [PurchaseReceiptController::class, 'index'])->name('index');
        Route::get('/purchase/{purchase}/create', [PurchaseReceiptController::class, 'create'])->name('create');
        Route::post('/purchase/{purchase}', [PurchaseReceiptController::class, 'store'])->name('store');
        Route::get('/{purchaseReceipt}', [PurchaseReceiptController::class, 'show'])->name('show');
    });

    // Hutang Supplier (Accounts Payable)
    Route::prefix('payables')->name('payables.')->middleware('permission:payables.manage,purchases.manage')->group(function () {
        Route::get('/', [PayableController::class, 'index'])->name('index');
        Route::get('/payments/{payment}/receipt', [PayableController::class, 'printPaymentReceipt'])->name('payment.receipt');
        Route::get('/{supplier}', [PayableController::class, 'show'])->name('show');
        Route::post('/{supplier}/pay', [PayableController::class, 'storePayment'])->name('pay');
    });

    // Pelanggan, Level Member & Retur
    Route::middleware('permission:customers.manage')->group(function () {
        Route::get('/customers/export/excel', [CustomerController::class, 'exportExcel'])->name('customers.export.excel');
        Route::get('/customers/import/template', [CustomerController::class, 'downloadImportTemplate'])->name('customers.import.template');
        Route::post('/customers/import', [CustomerController::class, 'importExcel'])->name('customers.import');
    });
    Route::middleware('permission:customers.manage,pos.access')->group(function () {
        Route::resource('customers', CustomerController::class);
        Route::resource('member-levels', MemberLevelController::class)->except(['create', 'show', 'edit']);
    });

    // Pengaturan, Katalog Reward, Penukaran, Reset & Riwayat Poin Loyalitas
    Route::get('/loyalty-points', [\App\Http\Controllers\LoyaltyPointController::class, 'index'])
        ->middleware('permission:customers.manage,pos.access,settings.manage')
        ->name('loyalty-points.index');
    Route::post('/loyalty-points/redeem', [\App\Http\Controllers\LoyaltyPointController::class, 'redeem'])
        ->middleware('permission:customers.manage,pos.access,settings.manage')
        ->name('loyalty-points.redeem');
    Route::get('/loyalty-points/redemptions/{redemption}/receipt', [\App\Http\Controllers\LoyaltyPointController::class, 'redemptionReceipt'])
        ->middleware('permission:customers.manage,pos.access,settings.manage')
        ->name('loyalty-points.redemptions.receipt');
    Route::middleware('permission:settings.manage')->group(function () {
        Route::post('/loyalty-points', [\App\Http\Controllers\LoyaltyPointController::class, 'update'])->name('loyalty-points.update');
        Route::post('/loyalty-points/rewards', [\App\Http\Controllers\LoyaltyPointController::class, 'storeReward'])->name('loyalty-points.rewards.store');
        Route::put('/loyalty-points/rewards/{reward}', [\App\Http\Controllers\LoyaltyPointController::class, 'updateReward'])->name('loyalty-points.rewards.update');
        Route::delete('/loyalty-points/rewards/{reward}', [\App\Http\Controllers\LoyaltyPointController::class, 'destroyReward'])->name('loyalty-points.rewards.destroy');
        Route::post('/loyalty-points/reset-customer/{customer}', [\App\Http\Controllers\LoyaltyPointController::class, 'resetCustomer'])->name('loyalty-points.reset-customer');
        Route::post('/loyalty-points/reset-bulk', [\App\Http\Controllers\LoyaltyPointController::class, 'resetBulk'])->name('loyalty-points.reset-bulk');
    });

    // Sistem Penyewaan Alat Grill
    Route::middleware('permission:pos.access,customers.manage,settings.manage,reports.finance')->group(function () {
        Route::get('/rentals', [\App\Http\Controllers\RentalController::class, 'index'])->name('rentals.index');
        Route::get('/rentals/create', [\App\Http\Controllers\RentalController::class, 'create'])->name('rentals.create');
        Route::post('/rentals', [\App\Http\Controllers\RentalController::class, 'store'])->name('rentals.store');
        Route::get('/rentals/{rental}', [\App\Http\Controllers\RentalController::class, 'show'])->whereNumber('rental')->name('rentals.show');
        Route::get('/rentals/{rental}/receipt', [\App\Http\Controllers\RentalController::class, 'receipt'])->whereNumber('rental')->name('rentals.receipt');
        Route::post('/rentals/{rental}/return', [\App\Http\Controllers\RentalController::class, 'processReturn'])->whereNumber('rental')->name('rentals.return');
        Route::post('/rentals/{rental}/cancel', [\App\Http\Controllers\RentalController::class, 'cancel'])->whereNumber('rental')->name('rentals.cancel');
    });
    Route::middleware('permission:settings.manage,reports.finance')->group(function () {
        Route::get('/rentals/report', [\App\Http\Controllers\RentalController::class, 'report'])->name('rentals.report');
        Route::get('/rentals/report/excel', [\App\Http\Controllers\RentalController::class, 'exportReportExcel'])->name('rentals.report.excel');
        Route::get('/rentals/report/pdf', [\App\Http\Controllers\RentalController::class, 'exportReportPdf'])->name('rentals.report.pdf');
        Route::resource('rental-items', \App\Http\Controllers\RentalItemController::class)->except(['create', 'show', 'edit']);
        Route::resource('rental-packages', \App\Http\Controllers\RentalPackageController::class)->except(['show']);
    });

    // Piutang Pelanggan (Accounts Receivable)
    Route::prefix('receivables')->name('receivables.')->middleware('permission:receivables.manage')->group(function () {
        Route::get('/', [ReceivableController::class, 'index'])->name('index');
        Route::get('/payments/{payment}/receipt', [ReceivableController::class, 'printPaymentReceipt'])->name('payment.receipt');
        Route::get('/payments/{payment}/proof', [ReceivableController::class, 'showPaymentProof'])->name('payment.proof');
        Route::get('/{customer}', [ReceivableController::class, 'show'])->name('show');
        Route::post('/{customer}/pay', [ReceivableController::class, 'storePayment'])->name('pay');
    });

    Route::resource('returns/sales', SaleReturnController::class)
        ->names('returns.sales')
        ->parameters(['sales' => 'saleReturn'])
        ->middleware('permission:returns.sales');
    Route::resource('returns/purchases', PurchaseReturnController::class)
        ->names('returns.purchases')
        ->parameters(['purchases' => 'purchaseReturn'])
        ->middleware('permission:returns.purchases');

    // Laporan & Rekapitulasi
    Route::prefix('reports')->name('reports.')->group(function () {
        // Laporan Penjualan (reports.sales)
        Route::middleware('permission:reports.sales')->group(function () {
            Route::get('/sales', [ReportController::class, 'sales'])->name('sales');
            Route::get('/sales/pdf', [ReportController::class, 'exportSalesPdf'])->name('sales.pdf');
            Route::get('/sales/excel', [ReportController::class, 'exportSalesExcel'])->name('sales.excel');
            Route::get('/sales-by-product', [ReportController::class, 'salesByProduct'])->name('sales-by-product');
            Route::get('/sales-by-product/pdf', [ReportController::class, 'exportSalesByProductPdf'])->name('sales-by-product.pdf');
            Route::get('/sales-by-product/excel', [ReportController::class, 'exportSalesByProductExcel'])->name('sales-by-product.excel');
            Route::get('/sales-by-turnover', [ReportController::class, 'salesByTurnover'])->name('sales-by-turnover');
            Route::get('/sales-by-turnover/pdf', [ReportController::class, 'exportSalesByTurnoverPdf'])->name('sales-by-turnover.pdf');
            Route::get('/sales-by-turnover/excel', [ReportController::class, 'exportSalesByTurnoverExcel'])->name('sales-by-turnover.excel');
            Route::get('/sales-by-turnover/detail', [ReportController::class, 'exportSalesByTurnoverDetail'])->name('sales-by-turnover.detail.export');
            Route::get('/sales-by-customer', [ReportController::class, 'salesByCustomer'])->name('sales-by-customer');
            Route::get('/sales-by-customer/pdf', [ReportController::class, 'exportSalesByCustomerPdf'])->name('sales-by-customer.pdf');
            Route::get('/sales-by-customer/excel', [ReportController::class, 'exportSalesByCustomerExcel'])->name('sales-by-customer.excel');
            Route::get('/sales-by-customer/detail', [ReportController::class, 'exportSalesByCustomerDetail'])->name('sales-by-customer.detail.export');
            Route::get('/sales-by-cashier', [ReportController::class, 'salesByCashier'])->name('sales-by-cashier');
            Route::get('/sales-by-cashier/pdf', [ReportController::class, 'exportSalesByCashierPdf'])->name('sales-by-cashier.pdf');
            Route::get('/sales-by-cashier/excel', [ReportController::class, 'exportSalesByCashierExcel'])->name('sales-by-cashier.excel');
            Route::get('/sales-by-cashier/detail', [ReportController::class, 'exportSalesByCashierDetail'])->name('sales-by-cashier.detail.export');
        });

        // Laporan Stok & Pembelian (reports.inventory)
        Route::middleware('permission:reports.inventory')->group(function () {
            Route::get('/purchases', [ReportController::class, 'purchases'])->name('purchases');
            Route::get('/purchases/pdf', [ReportController::class, 'exportPurchasesPdf'])->name('purchases.pdf');
            Route::get('/purchases/excel', [ReportController::class, 'exportPurchasesExcel'])->name('purchases.excel');
            Route::get('/stock', [ReportController::class, 'stock'])->name('stock');
            Route::get('/stock/pdf', [ReportController::class, 'exportStockPdf'])->name('stock.pdf');
            Route::get('/stock/excel', [ReportController::class, 'exportStockExcel'])->name('stock.excel');
            Route::get('/stock-shrinkage', [ReportController::class, 'stockShrinkage'])->name('stock-shrinkage');
            Route::get('/stock-shrinkage/pdf', [ReportController::class, 'exportStockShrinkagePdf'])->name('stock-shrinkage.pdf');
            Route::get('/stock-shrinkage/excel', [ReportController::class, 'exportStockShrinkageExcel'])->name('stock-shrinkage.excel');
        });

        // Laporan Keuangan & Laba Rugi (reports.finance)
        Route::middleware('permission:reports.finance')->group(function () {
            Route::get('/profit-loss', [ReportController::class, 'profitLoss'])->name('profit-loss');
            Route::get('/profit-loss/pdf', [ReportController::class, 'exportProfitLossPdf'])->name('profit-loss.pdf');
            Route::get('/profit-loss/excel', [ReportController::class, 'exportProfitLossExcel'])->name('profit-loss.excel');
            Route::get('/finance-cash-bank', [ReportController::class, 'financeCashBank'])->name('finance-cash-bank');
            Route::get('/finance-cash-bank/pdf', [ReportController::class, 'exportFinanceCashBankPdf'])->name('finance-cash-bank.pdf');
            Route::get('/finance-cash-bank/excel', [ReportController::class, 'exportFinanceCashBankExcel'])->name('finance-cash-bank.excel');
            Route::get('/finance-cash-bank/detail', [ReportController::class, 'exportFinanceCashBankDetail'])->name('finance-cash-bank.detail.export');
            Route::get('/income', [ReportController::class, 'income'])->name('income');
            Route::get('/income/detail/{type}', [ReportController::class, 'incomeDetail'])
                ->whereIn('type', ['sales', 'real-payment', 'credit'])
                ->name('income.detail');
            Route::get('/income/repayments/export', [ReportController::class, 'exportIncomeRepaymentsDetail'])->name('income.repayments.export');
            Route::get('/income/pdf', [ReportController::class, 'exportIncomePdf'])->name('income.pdf');
            Route::get('/income/excel', [ReportController::class, 'exportIncomeExcel'])->name('income.excel');
            Route::get('/profit-allocation', [ReportController::class, 'profitAllocation'])->name('profit-allocation');
            Route::post('/profit-allocation/credits', [ReportController::class, 'saveProfitAllocationCredits'])->name('profit-allocation.save-credits');
            Route::get('/profit-allocation/pdf', [ReportController::class, 'exportProfitAllocationPdf'])->name('profit-allocation.pdf');
        });
    });

    // Dompet Alokasi Laba Kotor (Lihat: reports.finance; Input/Edit/Hapus: Owner / Super Admin)
    Route::prefix('profit-wallets')->name('profit-wallets.')->middleware('permission:reports.finance')->group(function () {
        Route::get('/', [ProfitWalletController::class, 'index'])->name('index');
        Route::get('/excel', [ProfitWalletController::class, 'exportExcel'])->name('excel');
        Route::post('/expenses', [ProfitWalletController::class, 'store'])->name('expenses.store');
        Route::put('/expenses/{expense}', [ProfitWalletController::class, 'update'])->name('expenses.update');
        Route::delete('/expenses/{expense}', [ProfitWalletController::class, 'destroy'])->name('expenses.destroy');
        Route::get('/expenses/{expense}/proof', [ProfitWalletController::class, 'showProof'])->name('expenses.proof');
    });

    // Pengaturan Toko, Cabang & Manajemen Pengguna / Role
    Route::post('/branches/switch', [BranchController::class, 'switchBranch'])->name('branches.switch');

    Route::middleware('permission:branches.manage')->group(function () {
        Route::resource('branches', BranchController::class)->except(['create', 'show', 'edit']);
    });

    Route::middleware('permission:settings.manage')->group(function () {
        Route::get('/settings', [SettingController::class, 'index'])->name('settings.index');
        Route::post('/settings', [SettingController::class, 'update'])->name('settings.update');
    });

    Route::middleware('permission:users.manage')->group(function () {
        Route::resource('users', UserController::class);
        Route::resource('roles', RoleController::class)->except(['create', 'show', 'edit']);
    });

    // Audit Trail / Log Aktivitas Pengguna
    Route::prefix('activity-logs')->name('activity-logs.')->middleware('permission:logs.view')->group(function () {
        Route::get('/', [ActivityLogController::class, 'index'])->name('index');
        Route::get('/excel', [ActivityLogController::class, 'exportExcel'])->name('excel');
        Route::delete('/clear', [ActivityLogController::class, 'clear'])->name('clear');
    });
});
