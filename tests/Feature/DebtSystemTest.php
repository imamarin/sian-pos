<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\Product;
use App\Models\Purchase;
use App\Models\Sale;
use App\Models\Supplier;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DebtSystemTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
    }

    public function test_pos_debt_checkout_requires_registered_customer(): void
    {
        $admin = User::where('username', 'admin')->first();
        $product = Product::first();

        $response = $this->actingAs($admin)->postJson(route('pos.checkout'), [
            'items' => [
                [
                    'product_id' => $product->id,
                    'qty' => 1,
                    'selling_price' => 10000,
                    'subtotal' => 10000,
                    'discount' => 0,
                ],
            ],
            'customer_id' => null,
            'paid_amount' => 0,
            'payment_method' => 'debt',
        ]);

        $response->assertStatus(422)
            ->assertJson([
                'success' => false,
            ]);
    }

    public function test_bulk_customer_receivable_payment_allocates_fifo_across_multiple_invoices(): void
    {
        $admin = User::where('username', 'admin')->first();
        $customer = Customer::first();
        $product = Product::first();
        $product->update(['stock' => 100]);

        // Invoice 1: Total 100.000, Paid 0 (Unpaid)
        $res1 = $this->actingAs($admin)->postJson(route('pos.checkout'), [
            'items' => [[
                'product_id' => $product->id,
                'qty' => 1,
                'selling_price' => 100000,
                'subtotal' => 100000,
                'discount' => 0,
            ]],
            'customer_id' => $customer->id,
            'paid_amount' => 0,
            'payment_method' => 'debt',
            'due_date' => now()->addDays(7)->toDateString(),
        ]);
        $res1->assertStatus(200);
        $sale1 = Sale::find($res1->json('sale_id'));
        $this->assertEquals('unpaid', $sale1->payment_status);
        $this->assertEquals(100000, $sale1->remaining_debt);

        // Invoice 2: Total 200.000, Paid 0 (Unpaid)
        $res2 = $this->actingAs($admin)->postJson(route('pos.checkout'), [
            'items' => [[
                'product_id' => $product->id,
                'qty' => 2,
                'selling_price' => 100000,
                'subtotal' => 200000,
                'discount' => 0,
            ]],
            'customer_id' => $customer->id,
            'paid_amount' => 0,
            'payment_method' => 'debt',
            'due_date' => now()->addDays(14)->toDateString(),
        ]);
        $res2->assertStatus(200);
        $sale2 = Sale::find($res2->json('sale_id'));
        $this->assertEquals('unpaid', $sale2->payment_status);

        // Customer pays Rp 250.000 in bulk -> Sale 1 (100k) becomes PAID, Sale 2 (200k) gets 150k (PARTIAL, remaining 50k)
        $payResponse = $this->actingAs($admin)->post(route('receivables.pay', $customer->id), [
            'amount' => '250.000',
            'payment_method' => 'cash',
            'notes' => 'Bayar sekaligus 2 nota',
        ]);

        $payResponse->assertRedirect(route('receivables.show', $customer->id));

        $sale1->refresh();
        $sale2->refresh();

        $this->assertEquals('paid', $sale1->payment_status);
        $this->assertEquals(100000, (float) $sale1->paid_amount);
        $this->assertEquals(0, $sale1->remaining_debt);

        $this->assertEquals('partial', $sale2->payment_status);
        $this->assertEquals(150000, (float) $sale2->paid_amount);
        $this->assertEquals(50000, $sale2->remaining_debt);

        // Verify pages render properly
        $this->actingAs($admin)->get(route('receivables.index'))->assertStatus(200);
        $this->actingAs($admin)->get(route('receivables.show', $customer->id))->assertStatus(200);
    }

    public function test_bulk_supplier_payable_payment_allocates_fifo_across_multiple_purchases(): void
    {
        $admin = User::where('username', 'admin')->first();
        $supplier = Supplier::first();
        $product = Product::first();

        // PO 1: Total 300.000, Paid 0
        $this->actingAs($admin)->post(route('purchases.store'), [
            'supplier_id' => $supplier->id,
            'purchase_date' => now()->subDays(5)->toDateString(),
            'items' => [[
                'product_id' => $product->id,
                'qty' => 3,
                'cost_price' => 100000,
                'discount' => 0,
            ]],
            'paid_amount' => 0,
            'payment_method' => 'credit',
            'due_date' => now()->addDays(7)->toDateString(),
        ]);

        // PO 2: Total 500.000, Paid 0
        $this->actingAs($admin)->post(route('purchases.store'), [
            'supplier_id' => $supplier->id,
            'purchase_date' => now()->subDays(2)->toDateString(),
            'items' => [[
                'product_id' => $product->id,
                'qty' => 5,
                'cost_price' => 100000,
                'discount' => 0,
            ]],
            'paid_amount' => 0,
            'payment_method' => 'credit',
            'due_date' => now()->addDays(14)->toDateString(),
        ]);

        $unpaidPOs = Purchase::where('supplier_id', $supplier->id)
            ->whereIn('payment_status', ['unpaid', 'partial'])
            ->orderBy('purchase_date', 'asc')
            ->orderBy('id', 'asc')
            ->get();

        $this->assertGreaterThanOrEqual(2, $unpaidPOs->count());
        $po1 = $unpaidPOs->first();
        $po2 = $unpaidPOs->skip(1)->first();

        $payAmount = (float) $po1->remaining_debt + 200000;

        $payResponse = $this->actingAs($admin)->post(route('payables.pay', $supplier->id), [
            'amount' => (string) $payAmount,
            'payment_method' => 'transfer',
            'notes' => 'Transfer pelunasan bertahap',
        ]);

        $payResponse->assertRedirect(route('payables.show', $supplier->id));

        $po1->refresh();
        $po2->refresh();

        $this->assertEquals('paid', $po1->payment_status);
        $this->assertEquals(0, $po1->remaining_debt);
        $this->assertEquals('partial', $po2->payment_status);

        $this->actingAs($admin)->get(route('payables.index'))->assertStatus(200);
        $this->actingAs($admin)->get(route('payables.show', $supplier->id))->assertStatus(200);
    }

    public function test_cash_shift_reconciliation_page_displays_sales_details(): void
    {
        $admin = User::where('username', 'admin')->first();
        $product = Product::first();
        $product->update(['stock' => 50]);

        $this->actingAs($admin)->post(route('cash-shifts.open'), [
            'opening_cash' => '200000',
            'notes' => 'Shift Pagi',
        ]);

        $shift = $admin->fresh()->currentOpenShift;
        $this->assertNotNull($shift);

        $saleRes = $this->actingAs($admin)->postJson(route('pos.checkout'), [
            'items' => [[
                'product_id' => $product->id,
                'qty' => 2,
                'selling_price' => 25000,
                'subtotal' => 50000,
                'discount' => 0,
            ]],
            'paid_amount' => 50000,
            'payment_method' => 'cash',
        ]);
        $saleRes->assertStatus(200);
        $invoiceNumber = $saleRes->json('invoice_number');

        $this->actingAs($admin)->post(route('cash-shifts.close'), [
            'cash_shift_id' => $shift->id,
            'closing_cash_actual' => '250000',
            'notes' => 'Closing Shift Pagi',
        ]);

        $showResponse = $this->actingAs($admin)->get(route('cash-shifts.show', $shift->id));
        $showResponse->assertStatus(200)
            ->assertSee($invoiceNumber)
            ->assertSee($product->name)
            ->assertSee('Rincian Transaksi Penjualan Selama Shift');
    }

    public function test_pos_debt_checkout_with_dp_separates_cash_and_non_cash_dp_methods(): void
    {
        $admin = User::where('username', 'admin')->first();
        $customer = Customer::first();
        $product = Product::first();
        $product->update(['stock' => 100]);

        $this->actingAs($admin)->post(route('cash-shifts.open'), [
            'opening_cash' => '100000',
            'notes' => 'Shift Test DP',
        ]);

        $shift = $admin->fresh()->currentOpenShift;
        $cashService = app(\App\Services\CashService::class);

        // 1. Debt Rp 500.000 with DP Rp 150.000 via QRIS (Non-Cash)
        $resQris = $this->actingAs($admin)->postJson(route('pos.checkout'), [
            'items' => [[
                'product_id' => $product->id,
                'qty' => 1,
                'selling_price' => 500000,
                'subtotal' => 500000,
                'discount' => 0,
            ]],
            'customer_id' => $customer->id,
            'paid_amount' => 150000,
            'payment_method' => 'debt',
            'dp_payment_method' => 'qris',
        ]);
        $resQris->assertStatus(200);
        $saleQris = Sale::find($resQris->json('sale_id'));
        $this->assertEquals('partial', $saleQris->payment_status);
        $this->assertEquals('qris', $saleQris->dp_payment_method);
        $this->assertEquals(350000, $saleQris->remaining_debt);
        $this->assertEquals(1, $saleQris->paymentAllocations()->count());

        // Expected physical cash in drawer should still be 100.000 (not 250.000), while non_cash_sales is 150.000
        $summaryAfterQris = $cashService->calculateShiftSummary($shift);
        $this->assertEquals(100000, $summaryAfterQris['expected_cash']);
        $this->assertEquals(150000, $summaryAfterQris['non_cash_sales']);

        // 2. Debt Rp 300.000 with DP Rp 100.000 via Cash (Tunai)
        $resCash = $this->actingAs($admin)->postJson(route('pos.checkout'), [
            'items' => [[
                'product_id' => $product->id,
                'qty' => 1,
                'selling_price' => 300000,
                'subtotal' => 300000,
                'discount' => 0,
            ]],
            'customer_id' => $customer->id,
            'paid_amount' => 100000,
            'payment_method' => 'debt',
            'dp_payment_method' => 'cash',
        ]);
        $resCash->assertStatus(200);
        $saleCash = Sale::find($resCash->json('sale_id'));
        $this->assertEquals('cash', $saleCash->dp_payment_method);

        // Expected physical cash in drawer should now increase by 100.000 -> 200.000
        $summaryAfterCash = $cashService->calculateShiftSummary($shift);
        $this->assertEquals(200000, $summaryAfterCash['expected_cash']);
    }

    public function test_income_report_calculates_opsi_b_correctly(): void
    {
        $admin = User::where('username', 'admin')->first();
        $customer = Customer::first();
        $product = Product::first();
        $product->update([
            'stock' => 100,
            'cost_price' => 60000,
            'selling_price' => 100000,
        ]);

        // Open shift
        $this->actingAs($admin)->post(route('cash-shifts.open'), [
            'opening_cash' => '100000',
            'notes' => 'Shift Test Income Report',
        ]);

        // 1. Direct Cash Sale: 2 pcs @ Rp 100.000 = Rp 200.000 (Modal: Rp 120.000, Laba Kotor: Rp 80.000)
        $resDirect = $this->actingAs($admin)->postJson(route('pos.checkout'), [
            'items' => [[
                'product_id' => $product->id,
                'qty' => 2,
                'selling_price' => 100000,
                'subtotal' => 200000,
                'discount' => 0,
            ]],
            'customer_id' => null,
            'paid_amount' => 200000,
            'payment_method' => 'cash',
        ]);
        $resDirect->assertStatus(200);
        $saleDirect = Sale::find($resDirect->json('sale_id'));
        $day1 = now()->subDays(2)->startOfDay()->addHours(10);
        $saleDirect->update(['transaction_date' => $day1]);

        // 2. Debt Sale on Day 1: 3 pcs @ Rp 100.000 = Rp 300.000 (Modal: Rp 180.000, Laba Kotor: Rp 120.000)
        // With DP Rp 100.000 via QRIS -> Initial Credit on Day 1 = Rp 200.000
        $resDebt = $this->actingAs($admin)->postJson(route('pos.checkout'), [
            'items' => [[
                'product_id' => $product->id,
                'qty' => 3,
                'selling_price' => 100000,
                'subtotal' => 300000,
                'discount' => 0,
            ]],
            'customer_id' => $customer->id,
            'paid_amount' => 100000,
            'payment_method' => 'debt',
            'dp_payment_method' => 'qris',
        ]);
        $resDebt->assertStatus(200);
        $saleDebt = Sale::find($resDebt->json('sale_id'));
        $saleDebt->update(['transaction_date' => $day1]);
        // Update the initial DP payment date to Day 1 as well
        $dpPayment = $saleDebt->paymentAllocations()->first()->receivablePayment;
        $dpPayment->update(['payment_date' => $day1]);

        // 3. Subsequent Debt Repayment on Day 2 via Transfer (TF): Rp 150.000
        $day2 = now()->subDay()->startOfDay()->addHours(14);
        $debtService = app(\App\Services\DebtService::class);
        $repayment = $debtService->payCustomerReceivable($customer, [
            'amount' => 150000,
            'payment_method' => 'transfer',
            'notes' => 'Cicilan via TF',
        ], $admin->id);
        $repayment->update(['payment_date' => $day2]);

        // Verify ReportService::getIncomeReport (Opsi B)
        $reportService = app(\App\Services\ReportService::class);
        $report = $reportService->getIncomeReport($day1->copy()->startOfDay(), $day2->copy()->endOfDay());

        $records = $report['records']->keyBy('date');
        $day1Key = $day1->format('Y-m-d');
        $day2Key = $day2->format('Y-m-d');

        $this->assertTrue($records->has($day1Key));
        $this->assertTrue($records->has($day2Key));

        // Day 1 assertions:
        // Penjualan = 200.000 + 300.000 = 500.000
        // Cash = 200.000, QRIS = 100.000 (DP), TF = 0 -> Pembayaran Real Kios = 300.000
        // Credit = 200.000 (remains historical even after Day 2 repayment!)
        // Modal = 120.000 + 180.000 = 300.000, Laba Kotor = 200.000
        $row1 = $records->get($day1Key);
        $this->assertEquals(500000, $row1->penjualan);
        $this->assertEquals(300000, $row1->pembayaran_real_kios);
        $this->assertEquals(200000, $row1->cash);
        $this->assertEquals(0, $row1->tf);
        $this->assertEquals(100000, $row1->qris);
        $this->assertEquals(200000, $row1->credit);
        $this->assertEquals(300000, $row1->modal);
        $this->assertEquals(200000, $row1->laba_kotor);

        // Day 2 assertions (Opsi B):
        // Penjualan = 0, TF = 150.000 (from debt repayment), Pembayaran Real Kios = 150.000
        $row2 = $records->get($day2Key);
        $this->assertEquals(0, $row2->penjualan);
        $this->assertEquals(150000, $row2->pembayaran_real_kios);
        $this->assertEquals(150000, $row2->tf);
        $this->assertEquals(150000, $row2->debt_repayment);

        // Verify HTTP endpoints for Web & PDF
        $resWeb = $this->actingAs($admin)->get(route('reports.income', [
            'period' => 'custom',
            'start_date' => $day1->format('Y-m-d'),
            'end_date' => $day2->format('Y-m-d'),
        ]));
        $resWeb->assertStatus(200);
        $resWeb->assertSee('PENDAPATAN');
        $resWeb->assertSee('PEMBAYARAN');

        $resPdf = $this->actingAs($admin)->get(route('reports.income.pdf', [
            'period' => 'custom',
            'start_date' => $day1->format('Y-m-d'),
            'end_date' => $day2->format('Y-m-d'),
        ]));
        $resPdf->assertStatus(200);
    }

    public function test_sale_return_allows_returning_single_item_with_zero_qty_for_others_and_renders_show_page(): void
    {
        $admin = User::where('username', 'admin')->first();
        $products = Product::take(2)->get();
        $p1 = $products[0];
        $p2 = $products[1];
        $p1->update(['stock' => 50, 'selling_price' => 25000]);
        $p2->update(['stock' => 50, 'selling_price' => 40000]);

        $this->actingAs($admin)->post(route('cash-shifts.open'), [
            'opening_cash' => '100000',
            'notes' => 'Shift Test Retur',
        ]);

        // Create a sale with 2 items
        $resCheckout = $this->actingAs($admin)->postJson(route('pos.checkout'), [
            'items' => [
                [
                    'product_id' => $p1->id,
                    'qty' => 2,
                    'selling_price' => 25000,
                    'subtotal' => 50000,
                    'discount' => 0,
                ],
                [
                    'product_id' => $p2->id,
                    'qty' => 3,
                    'selling_price' => 40000,
                    'subtotal' => 120000,
                    'discount' => 0,
                ],
            ],
            'customer_id' => null,
            'paid_amount' => 170000,
            'payment_method' => 'cash',
        ]);
        $resCheckout->assertStatus(200);
        $saleId = $resCheckout->json('sale_id');

        // Submit Sale Return: return 1 qty of Product 1, and 0 qty of Product 2
        $resReturn = $this->actingAs($admin)->post(route('returns.sales.store'), [
            'sale_id' => $saleId,
            'refund_method' => 'cash',
            'notes' => 'Retur sebagian item saja',
            'items' => [
                [
                    'product_id' => $p1->id,
                    'qty' => 1,
                    'reason' => 'Kemasan penyok',
                ],
                [
                    'product_id' => $p2->id,
                    'qty' => 0,
                    'reason' => null,
                ],
            ],
        ]);

        $saleReturn = \App\Models\SaleReturn::latest('id')->first();
        $this->assertNotNull($saleReturn);
        $this->assertEquals(1, $saleReturn->details()->count());
        $this->assertEquals(25000, (float) $saleReturn->total_refund);

        $resReturn->assertRedirect(route('returns.sales.show', $saleReturn->id));

        // Follow redirect to GET /returns/sales/{saleReturn} and verify no null format() error
        $resShow = $this->actingAs($admin)->get(route('returns.sales.show', $saleReturn->id));
        $resShow->assertStatus(200);
        $resShow->assertSee($saleReturn->return_number);
        $resShow->assertSee($saleReturn->return_date->format('d/m/Y H:i'));
        $resShow->assertSee($p1->name);
    }

    public function test_sale_return_on_debt_sale_reduces_customer_debt_and_adjusts_income_and_profit_loss_reports(): void
    {
        $admin = User::where('username', 'admin')->first();
        $customer = Customer::first();
        $product = Product::first();
        $product->update([
            'stock' => 100,
            'cost_price' => 60000,
            'selling_price' => 100000,
        ]);

        $this->actingAs($admin)->post(route('cash-shifts.open'), [
            'opening_cash' => '100000',
            'notes' => 'Shift Test Retur Hutang',
        ]);

        // Create Debt Sale: 5 pcs @ Rp 100.000 = Rp 500.000 (HPP: Rp 300.000, Laba Kotor: Rp 200.000)
        // DP Cash = Rp 100.000 -> Initial Remaining Debt (Credit) = Rp 400.000
        $resDebt = $this->actingAs($admin)->postJson(route('pos.checkout'), [
            'items' => [[
                'product_id' => $product->id,
                'qty' => 5,
                'selling_price' => 100000,
                'subtotal' => 500000,
                'discount' => 0,
            ]],
            'customer_id' => $customer->id,
            'paid_amount' => 100000,
            'payment_method' => 'debt',
            'dp_payment_method' => 'cash',
        ]);
        $resDebt->assertStatus(200);
        $sale = Sale::find($resDebt->json('sale_id'));
        $this->assertEquals(400000, $sale->remaining_debt);

        // Return 1 pcs (Rp 100.000 selling price, Rp 60.000 cost price)
        $resReturn = $this->actingAs($admin)->post(route('returns.sales.store'), [
            'sale_id' => $sale->id,
            'refund_method' => 'credit',
            'notes' => 'Retur 1 pcs potong hutang',
            'items' => [[
                'product_id' => $product->id,
                'qty' => 1,
                'reason' => 'Barang cacat',
            ]],
        ]);
        $resReturn->assertRedirect();

        // 1. Verify remaining debt on Sale dropped from 400.000 to 300.000
        $sale->refresh();
        $this->assertEquals(300000, $sale->remaining_debt);
        $this->assertEquals('partial', $sale->payment_status);

        // 2. Verify Income Report reflects net values after return:
        // Penjualan: 500.000 - 100.000 = 400.000
        // Cash (DP): 100.000
        // Credit: 400.000 - 100.000 = 300.000
        // Modal: 300.000 - 60.000 = 240.000
        // Laba Kotor: 400.000 - 240.000 = 160.000
        $reportService = app(\App\Services\ReportService::class);
        $incomeReport = $reportService->getIncomeReport(now()->startOfDay(), now()->endOfDay());
        $this->assertEquals(400000, $incomeReport['summary']['total_penjualan']);
        $this->assertEquals(100000, $incomeReport['summary']['total_pembayaran_real_kios']);
        $this->assertEquals(100000, $incomeReport['summary']['total_cash']);
        $this->assertEquals(300000, $incomeReport['summary']['total_credit']);
        $this->assertEquals(240000, $incomeReport['summary']['total_modal']);
        $this->assertEquals(160000, $incomeReport['summary']['total_laba_kotor']);

        // 3. Verify Profit & Loss Report reflects net revenue, net COGS, and net gross profit:
        $plReport = $reportService->getProfitLossReport(now()->startOfDay(), now()->endOfDay());
        $this->assertEquals(100000, $plReport['total_returns']);
        $this->assertEquals(400000, $plReport['total_revenue']);
        $this->assertEquals(240000, $plReport['total_cogs']);
        $this->assertEquals(160000, $plReport['gross_profit']);

        // 4. Verify all other Sales Reports (Daily Sales, By Product, By Turnover, By Customer, By Cashier) match 100%
        $salesReport = $reportService->getSalesReport(now()->startOfDay(), now()->endOfDay());
        $this->assertEquals(100000, $salesReport['summary']['total_returns']);
        $this->assertEquals(400000, $salesReport['summary']['total_grand_total']);

        $byProductReport = $reportService->getSalesByProductReport(now()->startOfDay(), now()->endOfDay());
        $this->assertEquals(4, $byProductReport['summary']['overall_qty']);
        $this->assertEquals(1, $byProductReport['summary']['overall_returned_qty']);
        $this->assertEquals(400000, $byProductReport['summary']['overall_sales']);
        $this->assertEquals(240000, $byProductReport['summary']['overall_cogs']);
        $this->assertEquals(160000, $byProductReport['summary']['overall_profit']);

        $byTurnoverReport = $reportService->getSalesByTurnoverReport(now()->startOfDay(), now()->endOfDay());
        $this->assertEquals(100000, $byTurnoverReport['summary']['total_returns']);
        $this->assertEquals(400000, $byTurnoverReport['summary']['total_grand_total']);

        $byCustomerReport = $reportService->getSalesByCustomerReport(now()->startOfDay(), now()->endOfDay());
        $this->assertEquals(100000, $byCustomerReport['summary']['total_returns']);
        $this->assertEquals(400000, $byCustomerReport['summary']['total_spent']);

        $byCashierReport = $reportService->getSalesByCashierReport(now()->startOfDay(), now()->endOfDay());
        $this->assertEquals(100000, $byCashierReport['summary']['overall_returns']);
        $this->assertEquals(400000, $byCashierReport['summary']['overall_turnover']);
    }

    public function test_product_barcode_printing_single_and_bulk(): void
    {
        $admin = User::where('username', 'admin')->first();
        $products = Product::take(2)->get();
        $p1 = $products[0];
        $p2 = $products[1];

        $p1->update([
            'sku' => 'SKU-BC-01',
            'barcode' => '8991234567890',
            'name' => 'Kopi Susu Barcode',
        ]);

        $p2->update([
            'sku' => 'SKU-BC-02',
            'barcode' => null,
            'name' => 'Teh Tarik Tanpa Barcode',
        ]);

        // 1. Test single product barcode page via GET
        $resSingle = $this->actingAs($admin)->get(route('products.barcode', ['product_id' => $p1->id]));
        $resSingle->assertStatus(200);
        $resSingle->assertSee('Kopi Susu Barcode');
        $resSingle->assertSee('8991234567890');
        $resSingle->assertSee('<svg', false);

        // 2. Test bulk product barcode configuration via POST
        $resBulk = $this->actingAs($admin)->post(route('products.barcode'), [
            'configured' => 1,
            'product_ids' => [$p1->id, $p2->id],
            'quantities' => [
                $p1->id => 6,
                $p2->id => 3,
            ],
            'paper_size' => 'thermal_2',
            'show_store_name' => 1,
            'show_product_name' => 1,
            'show_price' => 1,
            'show_code' => 1,
        ]);
        $resBulk->assertStatus(200);
        $resBulk->assertSee('Kopi Susu Barcode');
        $resBulk->assertSee('Teh Tarik Tanpa Barcode');
        $resBulk->assertSee('8991234567890');
        $resBulk->assertSee('SKU-BC-02'); // Fallback to SKU when barcode is null
        $resBulk->assertSee('9 Stiker Label');
    }

    public function test_pos_split_payment_cash_and_transfer_integrates_with_shift_and_income_report(): void
    {
        $admin = User::where('username', 'admin')->first();
        $product = Product::first();
        $product->update([
            'cost_price' => 30000,
            'selling_price' => 50000,
            'stock' => 20,
        ]);

        // Open shift with Rp 100.000
        $this->actingAs($admin)->post(route('cash-shifts.open'), [
            'opening_cash' => '100000',
            'notes' => 'Shift Test Split Payment',
        ]);

        $shift = $admin->fresh()->currentOpenShift;
        $this->assertNotNull($shift);

        // Checkout Rp 50.000 paid via Split: Rp 20.000 Cash + Rp 30.000 Transfer
        $resCheckout = $this->actingAs($admin)->postJson(route('pos.checkout'), [
            'items' => [
                [
                    'product_id' => $product->id,
                    'qty' => 1,
                    'selling_price' => 50000,
                    'subtotal' => 50000,
                    'discount' => 0,
                ],
            ],
            'customer_id' => null,
            'paid_amount' => 50000,
            'payment_method' => 'split',
            'split_payments' => [
                ['method' => 'cash', 'amount' => 20000],
                ['method' => 'transfer', 'amount' => 30000],
            ],
            'notes' => 'Bayar 20rb cash + 30rb transfer',
        ]);

        $resCheckout->assertStatus(200)
            ->assertJson(['success' => true]);

        $saleId = $resCheckout->json('sale_id');
        $sale = Sale::with('payments')->findOrFail($saleId);

        $this->assertEquals('split', $sale->payment_method);
        $this->assertEquals(50000, (float) $sale->grand_total);
        $this->assertEquals(50000, (float) $sale->paid_amount);
        $this->assertEquals(0, (float) $sale->change_amount);
        $this->assertCount(2, $sale->payments);
        $this->assertEquals(20000, (float) $sale->payments->firstWhere('payment_method', 'cash')->amount);
        $this->assertEquals(30000, (float) $sale->payments->firstWhere('payment_method', 'transfer')->amount);

        // Verify Shift Summary: only Rp 20.000 enters physical cash drawer, Rp 30.000 is non-cash
        $cashService = app(\App\Services\CashService::class);
        $shiftSummary = $cashService->calculateShiftSummary($shift);
        $this->assertEquals(20000, $shiftSummary['cash_sales']);
        $this->assertEquals(30000, $shiftSummary['non_cash_sales']);
        $this->assertEquals(50000, $shiftSummary['total_sales']);
        $this->assertEquals(120000, $shiftSummary['expected_cash']); // 100.000 opening + 20.000 cash

        // Verify Income Report (Laporan Pendapatan)
        $reportService = app(\App\Services\ReportService::class);
        $incomeReport = $reportService->getIncomeReport(now()->startOfDay(), now()->endOfDay());
        $this->assertEquals(50000, $incomeReport['summary']['total_penjualan']);
        $this->assertEquals(50000, $incomeReport['summary']['total_pembayaran_real_kios']);
        $this->assertEquals(20000, $incomeReport['summary']['total_cash']);
        $this->assertEquals(30000, $incomeReport['summary']['total_tf']);
        $this->assertEquals(0, $incomeReport['summary']['total_qris']);
        $this->assertEquals(30000, $incomeReport['summary']['total_modal']);
        $this->assertEquals(20000, $incomeReport['summary']['total_laba_kotor']);

        // Verify Receipt & Show views render cleanly
        $this->actingAs($admin)->get(route('sales.receipt', $sale->id))
            ->assertStatus(200)
            ->assertSee('Bayar (CASH):')
            ->assertSee('20.000')
            ->assertSee('Bayar (TRANSFER):')
            ->assertSee('30.000');

        $this->actingAs($admin)->get(route('sales.show', $sale->id))
            ->assertStatus(200)
            ->assertSee('Split / Campuran');
    }

    public function test_shipping_paid_from_drawer_when_customer_pays_by_transfer_balances_shift_and_income_report(): void
    {
        $admin = User::where('username', 'admin')->first();
        $product = Product::first();
        $product->update([
            'cost_price' => 60000,
            'selling_price' => 100000,
            'stock' => 20,
        ]);

        // 1. Open shift with Rp 200.000 modal awal
        $this->actingAs($admin)->post(route('cash-shifts.open'), [
            'opening_cash' => '200000',
            'notes' => 'Shift Test Ongkir Laci',
        ]);

        $shift = $admin->fresh()->currentOpenShift;
        $this->assertNotNull($shift);

        // 2. Customer buys product Rp 100.000 + Ongkir Rp 15.000 = Rp 115.000 via Transfer
        //    Ongkir Rp 15.000 dibayar tunai dari laci kasir ke kurir
        $resCheckout = $this->actingAs($admin)->postJson(route('pos.checkout'), [
            'items' => [
                [
                    'product_id' => $product->id,
                    'qty' => 1,
                    'selling_price' => 100000,
                    'subtotal' => 100000,
                    'discount' => 0,
                ],
            ],
            'customer_id' => null,
            'shipping_cost' => 15000,
            'shipping_paid_from_drawer' => true,
            'paid_amount' => 115000,
            'payment_method' => 'transfer',
        ]);

        $resCheckout->assertStatus(200)
            ->assertJson(['success' => true]);

        // 3. Verify Shift Summary:
        //    Opening Cash = 200.000
        //    Cash Sales = 0
        //    Shipping Cash Out from Drawer = 15.000
        //    Expected Physical Cash in Drawer = 185.000
        //    Non-Cash Sales (Transfer) = 115.000
        $cashService = app(\App\Services\CashService::class);
        $shiftSummary = $cashService->calculateShiftSummary($shift);
        $this->assertEquals(200000, $shiftSummary['opening_cash']);
        $this->assertEquals(0, $shiftSummary['cash_sales']);
        $this->assertEquals(115000, $shiftSummary['non_cash_sales']);
        $this->assertEquals(15000, $shiftSummary['shipping_cash_out']);
        $this->assertEquals(15000, $shiftSummary['cash_out']);
        $this->assertEquals(185000, $shiftSummary['expected_cash']);

        // 4. Verify Income Report (Laporan Pendapatan - Opsi 1):
        //    PENJUALAN = 100.000 (murni barang tanpa ongkir)
        //    TF = 115.000 (sesuai mutasi masuk rekening)
        //    CASH = -15.000 (dikurangi uang laci yang keluar untuk kurir)
        //    PEMBAYARAN REAL KIOS = 100.000 (115.000 - 15.000)
        //    MODAL = 60.000, LABA KOTOR = 40.000
        $reportService = app(\App\Services\ReportService::class);
        $incomeReport = $reportService->getIncomeReport(now()->startOfDay(), now()->endOfDay());
        $this->assertEquals(100000, $incomeReport['summary']['total_penjualan']);
        $this->assertEquals(115000, $incomeReport['summary']['total_tf']);
        $this->assertEquals(-15000, $incomeReport['summary']['total_cash']);
        $this->assertEquals(100000, $incomeReport['summary']['total_pembayaran_real_kios']);
        $this->assertEquals(60000, $incomeReport['summary']['total_modal']);
        $this->assertEquals(40000, $incomeReport['summary']['total_laba_kotor']);

        // 5. Verify Profit & Loss Report does not treat courier pass-through shipping as store expense
        $plReport = $reportService->getProfitLossReport(now()->startOfDay(), now()->endOfDay());
        $this->assertEquals(100000, $plReport['total_revenue']);
        $this->assertEquals(0, $plReport['expenses']);
        $this->assertEquals(40000, $plReport['net_profit']);
    }

    public function test_profit_loss_report_includes_stock_shrinkage_under_option_a(): void
    {
        $admin = User::where('username', 'admin')->first();
        $product = Product::first();
        $product->update([
            'cost_price' => 50000,
            'selling_price' => 80000,
            'stock' => 20,
        ]);

        // 1. Sell 2 pcs (Revenue = 160.000, COGS = 100.000, Gross Profit = 60.000)
        $this->actingAs($admin)->postJson(route('pos.checkout'), [
            'items' => [
                [
                    'product_id' => $product->id,
                    'qty' => 2,
                    'selling_price' => 80000,
                    'subtotal' => 160000,
                    'discount' => 0,
                ],
            ],
            'customer_id' => null,
            'paid_amount' => 160000,
            'payment_method' => 'cash',
        ])->assertStatus(200);

        // 2. Record Stock Shrinkage (Opname/Rusak): 1 pcs keluar -> Loss = 1 * 50.000 = 50.000
        $stockService = app(\App\Services\StockService::class);
        $stockService->recordMovement(
            product: $product->fresh(),
            type: 'opname',
            qtyIn: 0,
            qtyOut: 1,
            userId: $admin->id,
            notes: 'Barang rusak saat opname'
        );

        // 3. Verify Profit & Loss Report (Opsi A):
        //    Product Margin (Pendapatan - HPP) = 60.000
        //    Stock Shrinkage = 50.000
        //    Gross Profit (setelah dikurangi Beban & Penyusutan) = 60.000 - 50.000 = 10.000
        $reportService = app(\App\Services\ReportService::class);
        $plReport = $reportService->getProfitLossReport(now()->startOfDay(), now()->endOfDay());
        $this->assertEquals(160000, $plReport['total_revenue']);
        $this->assertEquals(100000, $plReport['total_cogs']);
        $this->assertEquals(60000, $plReport['product_gross_profit']);
        $this->assertEquals(50000, $plReport['stock_shrinkage']);
        $this->assertEquals(1, $plReport['stock_shrinkage_items']);
        $this->assertEquals(50000, $plReport['total_expenses_and_shrinkage']);
        $this->assertEquals(10000, $plReport['gross_profit']);
        $this->assertEquals(10000, $plReport['net_profit']);

        // 4. Verify web & PDF views render Total Penyusutan before Laba Kotor & Allocation below Laba Kotor
        $this->actingAs($admin)->get(route('reports.profit-loss', ['period' => 'today']))
            ->assertStatus(200)
            ->assertSee('3. BEBAN OPERASIONAL & PENYUSUTAN', false)
            ->assertSee('Total Penyusutan & Kerugian Stok', false)
            ->assertSee('LABA KOTOR (GROSS PROFIT)', false)
            ->assertSee('4. ALOKASI PEMBAGIAN LABA KOTOR (100%)', false);

        $this->actingAs($admin)->get(route('reports.profit-loss.pdf', ['period' => 'today', 'stream' => 1]))
            ->assertStatus(200)
            ->assertHeader('content-type', 'application/pdf');
    }

    public function test_profit_allocation_report_calculates_debits_and_saves_custom_credits(): void
    {
        $admin = User::where('username', 'admin')->first();
        $product = Product::first();
        $product->update([
            'cost_price' => 1000000,
            'selling_price' => 9144120,
            'stock' => 10,
        ]);

        // 1. Sell 1 pcs so pure Gross Profit = Rp 8,144,120 (matching the user's screenshot example)
        $this->actingAs($admin)->postJson(route('pos.checkout'), [
            'items' => [
                [
                    'product_id' => $product->id,
                    'qty' => 1,
                    'selling_price' => 9144120,
                    'subtotal' => 9144120,
                    'discount' => 0,
                ],
            ],
            'customer_id' => null,
            'paid_amount' => 9144120,
            'payment_method' => 'cash',
        ])->assertStatus(200);

        $startDate = now()->format('Y-m-d');
        $endDate = now()->format('Y-m-d');

        // 2. Save custom KREDIT for Operasional Gudang = Rp 435.500
        $this->actingAs($admin)->post(route('reports.profit-allocation.save-credits'), [
            'period' => 'custom',
            'start_date' => $startDate,
            'end_date' => $endDate,
            'credits' => [
                'operasional_gudang' => '435.500',
            ],
        ])->assertRedirect();

        // 3. Verify ReportService calculations match the user's screenshot to the exact Rupiah
        $reportService = app(\App\Services\ReportService::class);
        $data = $reportService->getProfitAllocationReport(now()->startOfDay(), now()->endOfDay());

        $this->assertEquals(8144120, $data['summary']['gross_profit']);
        $this->assertEquals(8144120, $data['summary']['total_debit']);
        $this->assertEquals(435500, $data['summary']['total_credit']);
        $this->assertEquals(7708620, $data['summary']['remaining_balance']);

        $rowsByKey = collect($data['allocations'])->keyBy('key');
        $this->assertEquals(2443236, $rowsByKey['sdm']->debit);
        $this->assertEquals(2443236, $rowsByKey['laba_bersih']->debit);
        $this->assertEquals(814412, $rowsByKey['manajemen_resiko']->debit);
        $this->assertEquals(407206, $rowsByKey['operasional_gudang']->debit);
        $this->assertEquals(435500, $rowsByKey['operasional_gudang']->credit);
        $this->assertEquals(407206, $rowsByKey['transportasi']->debit);
        $this->assertEquals(651530, $rowsByKey['marketing']->debit);
        $this->assertEquals(162882, $rowsByKey['adm']->debit);
        $this->assertEquals(570088, $rowsByKey['peralatan']->debit);
        $this->assertEquals(244324, $rowsByKey['pajak']->debit);

        // 4. Verify web view & PDF export return 200 OK
        $this->actingAs($admin)->get(route('reports.profit-allocation', [
            'period' => 'custom',
            'start_date' => $startDate,
            'end_date' => $endDate,
        ]))
            ->assertStatus(200)
            ->assertSee('Laporan Alokasi Laba Kotor')
            ->assertSee('8.144.120')
            ->assertSee('7.708.620');

        $this->actingAs($admin)->get(route('reports.profit-allocation.pdf', [
            'period' => 'custom',
            'start_date' => $startDate,
            'end_date' => $endDate,
            'stream' => 1,
        ]))->assertStatus(200);
    }

    public function test_custom_profit_allocation_percentage_settings_are_validated_and_applied(): void
    {
        $admin = User::where('username', 'admin')->first();

        // 1. Attempt to save percentages not summing to 100% -> must fail validation
        $this->actingAs($admin)->post(route('settings.update'), [
            'store_name' => 'Kasir POS',
            'tax_percentage' => '0',
            'invoice_prefix' => 'INV',
            'purchase_prefix' => 'PO',
            'allocation_items' => [
                ['key' => 'sdm', 'label' => 'SDM', 'percentage' => 40],
                ['key' => 'laba_bersih', 'label' => 'LABA BERSIH', 'percentage' => 40],
            ],
        ])->assertSessionHasErrors('allocation_items');

        // 2. Save valid percentages summing to 100%
        $this->actingAs($admin)->post(route('settings.update'), [
            'store_name' => 'Kasir POS',
            'tax_percentage' => '0',
            'invoice_prefix' => 'INV',
            'purchase_prefix' => 'PO',
            'allocation_items' => [
                ['key' => 'sdm', 'label' => 'SDM', 'percentage' => 50],
                ['key' => 'laba_bersih', 'label' => 'LABA BERSIH', 'percentage' => 30],
                ['key' => 'operasional_gudang', 'label' => 'OPERASIONAL GUDANG', 'percentage' => 20],
            ],
        ])->assertSessionHasNoErrors();

        $items = \App\Services\ReportService::getProfitAllocationItems();
        $this->assertCount(3, $items);
        $this->assertEquals('SDM 50%', $items[0]['name']);
        $this->assertEquals(50, $items[0]['percentage']);
        $this->assertEquals('OPERASIONAL GUDANG 20%', $items[2]['name']);
        $this->assertEquals(20, $items[2]['percentage']);
    }

    public function test_member_levels_reseller_and_dapur_validation_and_pricing(): void
    {
        $admin = User::where('username', 'admin')->first();

        // 1. Reject platinum when creating customer
        $this->actingAs($admin)->post(route('customers.store'), [
            'name' => 'Pelanggan Platinum Lama',
            'member_level' => 'platinum',
        ])->assertSessionHasErrors('member_level');

        // 2. Allow reseller and dapur when creating customer
        $this->actingAs($admin)->post(route('customers.store'), [
            'name' => 'Mitra Reseller',
            'member_level' => 'reseller',
        ])->assertSessionHasNoErrors();

        $this->actingAs($admin)->post(route('customers.store'), [
            'name' => 'Mitra Dapur',
            'member_level' => 'dapur',
        ])->assertSessionHasNoErrors();

        $reseller = Customer::where('name', 'Mitra Reseller')->first();
        $dapur = Customer::where('name', 'Mitra Dapur')->first();
        $this->assertEquals('reseller', $reseller->member_level);
        $this->assertEquals('dapur', $dapur->member_level);

        // 3. Verify Product::getPriceForLevel maps reseller -> price_silver and dapur -> price_gold
        $product = Product::first();
        $product->update([
            'selling_price' => 20000,
            'price_silver' => 18000,
            'price_gold' => 16500,
            'price_platinum' => 15000,
        ]);

        $this->assertEquals(20000.0, $product->getPriceForLevel('regular'));
        $this->assertEquals(18000.0, $product->getPriceForLevel('reseller'));
        $this->assertEquals(16500.0, $product->getPriceForLevel('dapur'));
        // Platinum should no longer resolve to price_platinum, fallback to selling_price
        $this->assertEquals(20000.0, $product->getPriceForLevel('platinum'));
    }

    public function test_stock_opname_displays_difference_percentage_column(): void
    {
        $admin = User::where('username', 'admin')->first();
        $products = Product::take(2)->get();

        $p1 = $products[0];
        $p2 = $products[1];

        $p1->update(['stock' => 100, 'cost_price' => 10000]);
        $p2->update(['stock' => 50, 'cost_price' => 20000]);

        // Submit stock opname:
        // p1: system 100 -> physical 95 => diff -5 (-5%)
        // p2: system 50  -> physical 55 => diff +5 (+10%)
        $this->actingAs($admin)->post(route('stock-opnames.store'), [
            'opname_date' => now()->format('Y-m-d'),
            'notes' => 'Test persentase opname',
            'items' => [
                ['product_id' => $p1->id, 'physical_stock' => 95, 'notes' => 'Kurang 5'],
                ['product_id' => $p2->id, 'physical_stock' => 55, 'notes' => 'Lebih 5'],
            ],
        ])->assertRedirect(route('stock-opnames.index'));

        $opname = \App\Models\StockOpname::latest('id')->first();
        $this->assertNotNull($opname);

        $det1 = $opname->details()->where('product_id', $p1->id)->first();
        $det2 = $opname->details()->where('product_id', $p2->id)->first();

        $this->assertEquals(-5.0, $det1->difference_percentage);
        $this->assertEquals('-5%', $det1->formatted_difference_percentage);

        $this->assertEquals(10.0, $det2->difference_percentage);
        $this->assertEquals('+10%', $det2->formatted_difference_percentage);

        $this->actingAs($admin)->get(route('stock-opnames.show', $opname->id))
            ->assertStatus(200)
            ->assertSee('% Selisih')
            ->assertSee('-5%')
            ->assertSee('+10%');

        $this->actingAs($admin)->get(route('stock-opnames.index'))
            ->assertStatus(200)
            ->assertSee('% Selisih');
    }

    public function test_sale_return_damaged_item_does_not_restock_and_records_shrinkage(): void
    {
        $admin = User::where('username', 'admin')->first();
        $product = Product::first();
        $product->update([
            'stock' => 20,
            'cost_price' => 12000,
            'selling_price' => 20000,
        ]);

        // 1. Checkout 2 units of product (stock becomes 18)
        $this->actingAs($admin)->postJson(route('pos.checkout'), [
            'payment_method' => 'cash',
            'paid_amount' => 40000,
            'items' => [
                ['product_id' => $product->id, 'qty' => 2],
            ],
        ])->assertStatus(200);

        $this->assertEquals(18, $product->fresh()->stock);
        $sale = Sale::latest('id')->first();

        // 2. Return 1 unit as DAMAGED ('damaged') with cash refund
        $returnService = app(\App\Services\ReturnService::class);
        $saleReturn = $returnService->processSaleReturn([
            'sale_id' => $sale->id,
            'refund_method' => 'cash',
            'items' => [
                [
                    'product_id' => $product->id,
                    'qty' => 1,
                    'item_condition' => 'damaged',
                    'reason' => 'Kemasan pecah',
                ],
            ],
        ], $admin->id);

        // Sellable stock MUST remain 18 (not increased to 19!)
        $this->assertEquals(18, $product->fresh()->stock);
        $this->assertEquals('damaged', $saleReturn->details->first()->item_condition);

        // Damaged return must appear in Stock Shrinkage Report & Profit Loss Report
        $reportService = app(\App\Services\ReportService::class);
        $shrinkage = $reportService->getStockShrinkageReport(now()->startOfDay(), now()->endOfDay());
        $this->assertEquals(1, $shrinkage['summary']['total_items']);
        $this->assertEquals(12000.0, $shrinkage['summary']['total_loss']);

        $pl = $reportService->getProfitLossReport(now()->startOfDay(), now()->endOfDay());
        // 1 net unit sold: revenue 20.000, COGS 12.000, plus 12.000 shrinkage from 1 damaged return => gross_profit = -4.000
        $this->assertEquals(20000.0, $pl['total_product_revenue']);
        $this->assertEquals(12000.0, $pl['total_cogs']);
        $this->assertEquals(12000.0, $pl['stock_shrinkage']);
        $this->assertEquals(-4000.0, $pl['gross_profit']);
    }

    public function test_sale_return_flexible_exchange_option_b_with_same_and_different_products(): void
    {
        $admin = User::where('username', 'admin')->first();
        $products = Product::take(2)->get();
        $prodA = $products[0];
        $prodB = $products[1];

        $prodA->update(['stock' => 10, 'cost_price' => 7000, 'selling_price' => 10000]);
        $prodB->update(['stock' => 10, 'cost_price' => 10000, 'selling_price' => 15000]);

        // 1. Customer buys 2 units of prodA (total Rp 20.000, prodA stock becomes 8)
        $this->actingAs($admin)->postJson(route('pos.checkout'), [
            'payment_method' => 'cash',
            'paid_amount' => 20000,
            'items' => [
                ['product_id' => $prodA->id, 'qty' => 2],
            ],
        ])->assertStatus(200);

        $this->assertEquals(8, $prodA->fresh()->stock);
        $sale = Sale::latest('id')->first();

        $returnService = app(\App\Services\ReturnService::class);

        // 2. Scenario A: Customer returns 1 DAMAGED prodA (Rp 10.000) and exchanges for 1 new prodA (Rp 10.000)
        $ret1 = $returnService->processSaleReturn([
            'sale_id' => $sale->id,
            'refund_method' => 'exchange',
            'items' => [
                ['product_id' => $prodA->id, 'qty' => 1, 'item_condition' => 'damaged', 'reason' => 'Bocor'],
            ],
            'exchange_items' => [
                ['product_id' => $prodA->id, 'qty' => 1, 'unit_price' => 10000],
            ],
        ], $admin->id);

        // Damaged item didn't add stock (+0), replacement item took 1 from stock (-1) => prodA stock is now 7
        $this->assertEquals(7, $prodA->fresh()->stock);
        $this->assertEquals(10000.0, (float) $ret1->total_refund);
        $this->assertEquals(10000.0, (float) $ret1->exchange_total);
        $this->assertEquals(0.0, (float) $ret1->exchange_balance);

        // 3. Scenario B: Customer returns remaining 1 GOOD prodA (Rp 10.000) and exchanges for 1 prodB (Rp 15.000)
        $ret2 = $returnService->processSaleReturn([
            'sale_id' => $sale->id,
            'refund_method' => 'exchange',
            'items' => [
                ['product_id' => $prodA->id, 'qty' => 1, 'item_condition' => 'good', 'reason' => 'Tukar ke Produk B'],
            ],
            'exchange_items' => [
                ['product_id' => $prodB->id, 'qty' => 1, 'unit_price' => 15000],
            ],
        ], $admin->id);

        // Good prodA returned to stock (7 + 1 = 8), prodB deducted by 1 (10 - 1 = 9)
        $this->assertEquals(8, $prodA->fresh()->stock);
        $this->assertEquals(9, $prodB->fresh()->stock);
        $this->assertEquals(10000.0, (float) $ret2->total_refund);
        $this->assertEquals(15000.0, (float) $ret2->exchange_total);
        // Customer paid additional Rp 5.000
        $this->assertEquals(5000.0, (float) $ret2->exchange_balance);

        // Verify cash in transaction recorded for the +Rp 5.000 difference
        $cashIn = \App\Models\CashTransaction::where('reference_type', \App\Models\SaleReturn::class)
            ->where('reference_id', $ret2->id)
            ->where('type', 'in')
            ->first();
        $this->assertNotNull($cashIn);
        $this->assertEquals(5000.0, (float) $cashIn->amount);
    }

    public function test_dynamic_role_and_permission_management_controls_route_and_menu_access(): void
    {
        $admin = User::where('username', 'admin')->first();
        \App\Models\Permission::ensureCatalogSeeded();

        $posPerm = \App\Models\Permission::where('slug', 'pos.access')->firstOrFail();
        $salesReportPerm = \App\Models\Permission::where('slug', 'reports.sales')->firstOrFail();
        $financeReportPerm = \App\Models\Permission::where('slug', 'reports.finance')->firstOrFail();

        // 1. Admin creates a new custom Role "Supervisor" with only pos.access & reports.sales
        $this->actingAs($admin)->post(route('roles.store'), [
            'name' => 'Supervisor Toko',
            'description' => 'Pengawas operasional kasir & penjualan',
            'permissions' => [$posPerm->id, $salesReportPerm->id],
        ])->assertRedirect(route('roles.index'));

        $supervisorRole = \App\Models\Role::where('slug', 'supervisor-toko')->first();
        $this->assertNotNull($supervisorRole);
        $this->assertTrue($supervisorRole->hasPermission('pos.access'));
        $this->assertTrue($supervisorRole->hasPermission('reports.sales'));
        $this->assertFalse($supervisorRole->hasPermission('reports.finance'));

        // 2. Create user with Supervisor role
        $supervisorUser = User::create([
            'role_id' => $supervisorRole->id,
            'name' => 'Budi Supervisor',
            'username' => 'supervisor1',
            'password' => bcrypt('password'),
            'status' => true,
        ]);

        // 3. Supervisor can access POS and Sales Report, but is forbidden (403) from Profit Loss Report & Settings
        $this->actingAs($supervisorUser)->get(route('reports.sales'))->assertStatus(200);
        $this->actingAs($supervisorUser)->get(route('reports.profit-loss'))->assertStatus(403);
        $this->actingAs($supervisorUser)->get(route('settings.index'))->assertStatus(403);

        // 4. Admin updates Supervisor role to add reports.finance permission
        $this->actingAs($admin)->put(route('roles.update', $supervisorRole->id), [
            'name' => 'Supervisor Toko',
            'description' => 'Diperbarui dengan akses laporan keuangan',
            'permissions' => [$posPerm->id, $salesReportPerm->id, $financeReportPerm->id],
        ])->assertRedirect(route('roles.index'));

        $supervisorUser->refresh()->load('role.permissions');
        $this->actingAs($supervisorUser)->get(route('reports.profit-loss'))->assertStatus(200);

        // 5. Cannot delete role while still assigned to a user
        $this->actingAs($admin)->delete(route('roles.destroy', $supervisorRole->id));
        $this->assertNotNull(\App\Models\Role::find($supervisorRole->id));

        // 6. After reassigning user, custom role can be deleted
        $supervisorUser->delete();
        $this->actingAs($admin)->delete(route('roles.destroy', $supervisorRole->id))
            ->assertRedirect(route('roles.index'));
        $this->assertNull(\App\Models\Role::find($supervisorRole->id));
    }

    public function test_dynamic_member_levels_crud_per_level_customer_codes_and_product_pricing(): void
    {
        $admin = User::where('username', 'admin')->first();

        // 1. Seeded customers have REG-001, DPR-001, RSL-001; new customers get sequential per-level code
        $this->actingAs($admin)->post(route('customers.store'), [
            'name' => 'Reseller Kedua',
            'member_level' => 'reseller',
        ])->assertSessionHasNoErrors();

        $reseller2 = Customer::where('name', 'Reseller Kedua')->firstOrFail();
        $this->assertEquals('RSL-002', $reseller2->code);

        // 2. Create a new dynamic Member Level "Agen" with prefix "AGN"
        $this->actingAs($admin)->post(route('member-levels.store'), [
            'name' => 'Agen',
            'code_prefix' => 'AGN',
            'badge_color' => 'success',
            'description' => 'Mitra agen partai besar',
            'can_have_special_price' => '1',
        ])->assertRedirect(route('member-levels.index'));

        $agenLevel = \App\Models\MemberLevel::where('slug', 'agen')->first();
        $this->assertNotNull($agenLevel);
        $this->assertEquals('AGN', $agenLevel->code_prefix);

        // 3. Create new customer in "agen" level -> gets AGN-001
        $this->actingAs($admin)->post(route('customers.store'), [
            'name' => 'Agen Pertama',
            'member_level' => 'agen',
        ])->assertSessionHasNoErrors();

        $agen1 = Customer::where('name', 'Agen Pertama')->firstOrFail();
        $this->assertEquals('AGN-001', $agen1->code);

        // 4. Move Reseller Kedua (RSL-002) to "agen" level -> automatically gets AGN-002
        $this->actingAs($admin)->put(route('customers.update', $reseller2->id), [
            'name' => 'Reseller Jadi Agen',
            'member_level' => 'agen',
            'status' => '1',
        ])->assertSessionHasNoErrors();

        $this->assertEquals('AGN-002', $reseller2->fresh()->code);

        // 5. Product dynamic member price for "agen" is applied in getPriceForLevel and POS checkout
        $product = Product::first();
        $product->update([
            'selling_price' => 20000,
            'member_prices' => [
                'reseller' => 18000,
                'dapur' => 16500,
                'agen' => 14000,
            ],
        ]);

        $this->assertEquals(14000.0, $product->fresh()->getPriceForLevel('agen'));

        $this->actingAs($admin)->postJson(route('pos.checkout'), [
            'customer_id' => $agen1->id,
            'payment_method' => 'cash',
            'paid_amount' => 14000,
            'items' => [
                ['product_id' => $product->id, 'qty' => 1],
            ],
        ])->assertStatus(200);

        $sale = Sale::latest('id')->first();
        $this->assertEquals(14000.0, (float) $sale->grand_total);

        // 6. Changing code_prefix of "Agen" from AGN to GRS automatically updates customer codes to GRS-001, GRS-002
        $this->actingAs($admin)->put(route('member-levels.update', $agenLevel->id), [
            'name' => 'Agen Grosir',
            'code_prefix' => 'GRS',
            'badge_color' => 'success',
            'can_have_special_price' => '1',
        ])->assertRedirect(route('member-levels.index'));

        $this->assertEquals('GRS-001', $agen1->fresh()->code);
        $this->assertEquals('GRS-002', $reseller2->fresh()->code);
    }

    public function test_owner_purchase_and_partial_warehouse_pickup_workflow(): void
    {
        $admin = User::where('username', 'admin')->first();
        $gudang = User::where('username', 'gudang')->first();
        $supplier = Supplier::first();
        $products = Product::take(2)->get();

        $prodA = $products[0];
        $prodB = $products[1];
        $prodA->update(['stock' => 10, 'cost_price' => 5000]);
        $prodB->update(['stock' => 20, 'cost_price' => 8000]);

        // 1. Owner creates PO: 100 units prodA (@6000) & 50 units prodB (@9000)
        $this->actingAs($admin)->post(route('purchases.store'), [
            'supplier_id' => $supplier->id,
            'purchase_date' => now()->toDateString(),
            'payment_method' => 'transfer',
            'paid_amount' => 1050000,
            'items' => [
                ['product_id' => $prodA->id, 'qty' => 100, 'cost_price' => 6000, 'discount' => 0],
                ['product_id' => $prodB->id, 'qty' => 50, 'cost_price' => 9000, 'discount' => 0],
            ],
        ])->assertSessionHasNoErrors();

        $po = Purchase::with('details')->latest('id')->firstOrFail();
        $this->assertEquals('pending', $po->receive_status);

        // Store stock MUST NOT change yet before warehouse pickup
        $this->assertEquals(10, $prodA->fresh()->stock);
        $this->assertEquals(20, $prodB->fresh()->stock);
        $this->assertEquals(5000.0, (float) $prodA->fresh()->cost_price);

        $detA = $po->details->firstWhere('product_id', $prodA->id);
        $detB = $po->details->firstWhere('product_id', $prodB->id);

        // Warehouse views queue & owner_stock tabs
        $this->actingAs($gudang)->get(route('purchase-receipts.index', ['tab' => 'queue']))
            ->assertStatus(200)
            ->assertSee($po->purchase_number);
        $this->actingAs($gudang)->get(route('purchase-receipts.index', ['tab' => 'owner_stock']))
            ->assertStatus(200)
            ->assertSee($prodA->name);

        // 2. Tim Gudang picks up partial qty: 30 units prodA, 0 units prodB
        $this->actingAs($gudang)->post(route('purchase-receipts.store', $po->id), [
            'receipt_date' => now()->format('Y-m-d\TH:i'),
            'notes' => 'Pengambilan tahap 1 untuk etalase',
            'items' => [
                ['purchase_detail_id' => $detA->id, 'qty_received' => 30, 'notes' => 'Ambil 30 dulu'],
                ['purchase_detail_id' => $detB->id, 'qty_received' => 0],
            ],
        ])->assertSessionHasNoErrors();

        $po->refresh();
        $detA->refresh();
        $detB->refresh();

        $this->assertEquals('partial', $po->receive_status);
        $this->assertEquals(30, $detA->received_qty);
        $this->assertEquals(70, $detA->remaining_qty);
        $this->assertEquals(0, $detB->received_qty);
        $this->assertEquals(40, $prodA->fresh()->stock); // 10 + 30
        $this->assertEquals(20, $prodB->fresh()->stock); // unchanged
        $this->assertEquals(6000.0, (float) $prodA->fresh()->cost_price);

        $receipt1 = \App\Models\PurchaseReceipt::latest('id')->firstOrFail();
        $this->actingAs($gudang)->get(route('purchase-receipts.show', $receipt1->id))
            ->assertStatus(200)
            ->assertSee($receipt1->receipt_number);

        // 3. Reject over-pickup (trying to take 75 prodA when only 70 remain at Owner)
        $this->actingAs($gudang)->post(route('purchase-receipts.store', $po->id), [
            'receipt_date' => now()->format('Y-m-d\TH:i'),
            'items' => [
                ['purchase_detail_id' => $detA->id, 'qty_received' => 75],
            ],
        ])->assertSessionHas('error');
        $this->assertEquals(40, $prodA->fresh()->stock);

        // 4. Tim Gudang picks up all remaining items: 70 prodA + 50 prodB
        $this->actingAs($gudang)->post(route('purchase-receipts.store', $po->id), [
            'receipt_date' => now()->format('Y-m-d\TH:i'),
            'notes' => 'Pengambilan sisa tahap 2',
            'items' => [
                ['purchase_detail_id' => $detA->id, 'qty_received' => 70],
                ['purchase_detail_id' => $detB->id, 'qty_received' => 50],
            ],
        ])->assertSessionHasNoErrors();

        $po->refresh();
        $this->assertEquals('received', $po->receive_status);
        $this->assertEquals(0, $po->total_remaining_qty);
        $this->assertEquals(110, $prodA->fresh()->stock); // 10 + 100
        $this->assertEquals(70, $prodB->fresh()->stock);  // 20 + 50
        $this->assertEquals(9000.0, (float) $prodB->fresh()->cost_price);
        $this->assertEquals(2, $po->receipts()->count());
    }

    public function test_stock_in_out_history_manual_movements_filters_and_pdf_export(): void
    {
        $gudang = User::where('username', 'gudang')->first();
        $product = Product::first();
        $product->update(['stock' => 25, 'cost_price' => 10000]);

        // 1. Record manual stock IN (+10)
        $this->actingAs($gudang)->post(route('stocks.history.manual'), [
            'product_id' => $product->id,
            'direction' => 'in',
            'qty' => 10,
            'reason_category' => 'Bonus dari Supplier',
            'notes' => 'Bonus promo bulan ini',
        ])->assertRedirect(route('stocks.history'));

        $this->assertEquals(35, $product->fresh()->stock);

        // 2. Record manual stock OUT (-4)
        $this->actingAs($gudang)->post(route('stocks.history.manual'), [
            'product_id' => $product->id,
            'direction' => 'out',
            'qty' => 4,
            'reason_category' => 'Barang Rusak / Pecah',
            'notes' => 'Jatuh saat penataan rak',
        ])->assertRedirect(route('stocks.history'));

        $this->assertEquals(31, $product->fresh()->stock);

        // 3. Reject manual stock OUT exceeding current stock (31)
        $this->actingAs($gudang)->post(route('stocks.history.manual'), [
            'product_id' => $product->id,
            'direction' => 'out',
            'qty' => 999,
            'reason_category' => 'Hilang / Selisih Gudang',
            'notes' => 'Test melebihi stok',
        ])->assertSessionHas('error');

        $this->assertEquals(31, $product->fresh()->stock);

        // 4. Verify history page & filters render properly
        $this->actingAs($gudang)->get(route('stocks.history', [
            'period' => 'today',
            'direction' => 'out',
            'search' => 'penataan rak',
        ]))
            ->assertStatus(200)
            ->assertSee('Histori Keluar Masuk Barang')
            ->assertSee('Jatuh saat penataan rak');

        // 5. Verify PDF export returns 200 OK
        $this->actingAs($gudang)->get(route('stocks.history.pdf', [
            'period' => 'today',
            'stream' => 1,
        ]))->assertStatus(200);
    }

    public function test_all_report_excel_xlsx_exports_generate_valid_open_xml_workbooks(): void
    {
        $admin = User::where('username', 'admin')->first();
        $product = Product::first();
        $product->update(['stock' => 50, 'cost_price' => 10000, 'selling_price' => 15000]);

        // Create sample sale so reports contain data
        $this->actingAs($admin)->postJson(route('pos.checkout'), [
            'payment_method' => 'cash',
            'paid_amount' => 30000,
            'items' => [
                ['product_id' => $product->id, 'qty' => 2],
            ],
        ])->assertStatus(200);

        $reportRoutes = [
            'reports.sales.excel' => 1,
            'reports.sales-by-product.excel' => 1,
            'reports.sales-by-turnover.excel' => 1,
            'reports.sales-by-customer.excel' => 1,
            'reports.sales-by-cashier.excel' => 1,
            'reports.income.excel' => 2,
            'reports.finance-cash-bank.excel' => 2,
            'reports.profit-loss.excel' => 2,
            'reports.stock.excel' => 1,
            'reports.stock-shrinkage.excel' => 1,
            'reports.purchases.excel' => 1,
        ];

        foreach ($reportRoutes as $routeName => $expectedSheets) {
            $response = $this->actingAs($admin)->get(route($routeName, ['period' => 'this_month']));
            $response->assertStatus(200);
            $this->assertStringContainsString(
                'spreadsheetml.sheet',
                (string) $response->headers->get('Content-Type'),
                "Route {$routeName} should return .xlsx MIME type"
            );

            $file = $response->getFile();
            $this->assertNotNull($file, "Route {$routeName} should return a BinaryFileResponse");

            $zip = new \ZipArchive();
            $opened = $zip->open($file->getPathname());
            $this->assertTrue($opened === true, "Route {$routeName} produced invalid zip/xlsx");
            $this->assertNotFalse($zip->locateName('[Content_Types].xml'));
            $this->assertNotFalse($zip->locateName('xl/workbook.xml'));
            $this->assertNotFalse($zip->locateName('xl/styles.xml'));
            for ($s = 1; $s <= $expectedSheets; $s++) {
                $this->assertNotFalse($zip->locateName("xl/worksheets/sheet{$s}.xml"), "Missing sheet{$s}.xml on {$routeName}");
            }
            $zip->close();
        }
    }

    public function test_clickable_relation_links_filter_products_by_category_and_unit(): void
    {
        $admin = User::where('username', 'admin')->first();
        $product = Product::with(['category', 'unit'])->firstOrFail();

        // 1. Categories & Units pages contain clickable links to filtered products.index
        $this->actingAs($admin)->get(route('categories.index'))
            ->assertStatus(200)
            ->assertSee(route('products.index', ['category_id' => $product->category_id]), false);

        $this->actingAs($admin)->get(route('units.index'))
            ->assertStatus(200)
            ->assertSee(route('products.index', ['unit_id' => $product->unit_id]), false);

        // 2. Filtering products by category_id and unit_id returns matching products
        $this->actingAs($admin)->get(route('products.index', ['category_id' => $product->category_id]))
            ->assertStatus(200)
            ->assertSee($product->name);

        $this->actingAs($admin)->get(route('products.index', ['unit_id' => $product->unit_id]))
            ->assertStatus(200)
            ->assertSee($product->name);
    }

    public function test_multi_branch_crud_switcher_and_product_isolation(): void
    {
        $admin = User::where('username', 'admin')->firstOrFail();
        $branch1 = \App\Models\Branch::where('is_headquarters', true)->firstOrFail();
        $branch1Product = Product::where('branch_id', $branch1->id)->firstOrFail();

        // 1. Admin creates Branch 2 via CRUD endpoint
        $this->actingAs($admin)->post(route('branches.store'), [
            'code' => 'CBG-02',
            'name' => 'Cabang Bandung',
            'address' => 'Jl. Asia Afrika No. 10',
            'phone' => '022-123456',
            'status' => 1,
        ])->assertRedirect(route('branches.index'));

        $branch2 = \App\Models\Branch::where('code', 'CBG-02')->firstOrFail();
        $this->assertEquals('Cabang Bandung', $branch2->name);

        // 2. Create a staff user locked to Branch 2
        $kasirRole = \App\Models\Role::where('slug', 'kasir')->firstOrFail();
        $kasirBandung = User::create([
            'name' => 'Kasir Bandung',
            'username' => 'kasir_bdg',
            'email' => 'kasir.bdg@example.com',
            'password' => bcrypt('password'),
            'role_id' => $kasirRole->id,
            'branch_id' => $branch2->id,
            'status' => true,
        ]);

        // 3. Branch 2 can create a product with the EXACT same SKU as Branch 1 (Opsi 2: 100% independent products)
        $this->actingAs($admin)->post(route('branches.switch'), ['branch_id' => $branch2->id])->assertRedirect();

        $this->actingAs($admin)->post(route('products.store'), [
            'category_id' => $branch1Product->category_id,
            'unit_id' => $branch1Product->unit_id,
            'sku' => $branch1Product->sku,
            'barcode' => 'BDG-BARCODE-001',
            'name' => 'Produk Khusus Bandung',
            'cost_price' => 12000,
            'selling_price' => 18000,
            'stock' => 25,
            'min_stock' => 5,
            'status' => 1,
        ])->assertRedirect(route('products.index'));

        $branch2Product = Product::where('branch_id', $branch2->id)->where('sku', $branch1Product->sku)->firstOrFail();
        $this->assertEquals(25, (float) $branch2Product->stock);
        $this->assertNotEquals($branch1Product->id, $branch2Product->id);

        // 4. Branch 2 Kasir only sees Branch 2 product, NOT Branch 1 product, and cannot switch branches
        $this->actingAs($kasirBandung)->get(route('pos.index'))
            ->assertStatus(200)
            ->assertSee('Produk Khusus Bandung')
            ->assertDontSee($branch1Product->name);

        $this->actingAs($kasirBandung)->post(route('branches.switch'), ['branch_id' => $branch1->id])
            ->assertStatus(403);

        // 5. Customers are shared across branches (Global)
        $customer = Customer::firstOrFail();
        $this->actingAs($kasirBandung)->get(route('pos.index'))
            ->assertSee($customer->name);
    }

    public function test_multi_branch_owner_po_pickup_clones_product_into_branch(): void
    {
        $admin = User::where('username', 'admin')->firstOrFail();
        $branch1 = \App\Models\Branch::where('is_headquarters', true)->firstOrFail();
        $branch2 = \App\Models\Branch::create([
            'code' => 'CBG-02',
            'name' => 'Cabang Surabaya',
            'status' => true,
        ]);

        $supplier = Supplier::firstOrFail();
        $branch1Product = Product::where('branch_id', $branch1->id)->firstOrFail();
        $initialBranch1Stock = (float) $branch1Product->stock;

        // 1. Owner purchases 50 units centrally from supplier
        $this->actingAs($admin)->post(route('purchases.store'), [
            'supplier_id' => $supplier->id,
            'purchase_date' => now()->toDateString(),
            'payment_method' => 'cash',
            'paid_amount' => 500000,
            'items' => [[
                'product_id' => $branch1Product->id,
                'qty' => 50,
                'cost_price' => 10000,
                'discount' => 0,
            ]],
        ])->assertRedirect();

        $purchase = Purchase::latest('id')->firstOrFail();
        $detail = $purchase->details()->firstOrFail();
        $this->assertEquals(0, (int) $detail->received_qty);
        $this->assertEquals($initialBranch1Stock, (float) $branch1Product->fresh()->stock);

        // 2. Branch 2 Warehouse picks up 15 units from Owner's PO
        $this->actingAs($admin)->post(route('purchase-receipts.store', $purchase->id), [
            'branch_id' => $branch2->id,
            'receipt_date' => now()->toDateString(),
            'notes' => 'Pengambilan batch pertama untuk Surabaya',
            'items' => [[
                'purchase_detail_id' => $detail->id,
                'qty_received' => 15,
            ]],
        ])->assertRedirect();

        // Branch 1 stock unchanged; Branch 2 auto-cloned product gets +15 stock
        $this->assertEquals($initialBranch1Stock, (float) $branch1Product->fresh()->stock);
        $branch2Cloned = Product::where('branch_id', $branch2->id)
            ->where('sku', $branch1Product->sku)
            ->firstOrFail();
        $this->assertEquals(15, (float) $branch2Cloned->stock);
        $this->assertEquals(15, (int) $detail->fresh()->received_qty);
        $this->assertEquals('partial', $purchase->fresh()->receive_status);
    }

    public function test_inter_branch_stock_transfer_updates_stocks_and_excludes_shrinkage(): void
    {
        $admin = User::where('username', 'admin')->firstOrFail();
        $branch1 = \App\Models\Branch::where('is_headquarters', true)->firstOrFail();
        $branch2 = \App\Models\Branch::create([
            'code' => 'CBG-02',
            'name' => 'Cabang Semarang',
            'status' => true,
        ]);

        $branch1Product = Product::where('branch_id', $branch1->id)->firstOrFail();
        $branch1Product->update(['stock' => 40, 'cost_price' => 15000]);

        // Transfer 10 qty from Branch 1 to Branch 2
        $this->actingAs($admin)->post(route('stock-transfers.store'), [
            'from_branch_id' => $branch1->id,
            'to_branch_id' => $branch2->id,
            'transfer_date' => now()->toDateString(),
            'notes' => 'Mutasi stok pembukaan cabang',
            'items' => [[
                'product_id' => $branch1Product->id,
                'qty' => 10,
            ]],
        ])->assertRedirect();

        $transfer = \App\Models\StockTransfer::latest('id')->firstOrFail();
        $this->assertEquals($branch1->id, $transfer->from_branch_id);
        $this->assertEquals($branch2->id, $transfer->to_branch_id);

        // Verify stocks updated on both branches
        $this->assertEquals(30, (float) $branch1Product->fresh()->stock);
        $destProduct = Product::where('branch_id', $branch2->id)
            ->where('sku', $branch1Product->sku)
            ->firstOrFail();
        $this->assertEquals(10, (float) $destProduct->stock);

        // Verify UI pages render (including create form & AJAX branch products endpoint)
        $this->actingAs($admin)->get(route('stock-transfers.create'))->assertStatus(200)->assertSee('Buat Transfer Stok Antar Cabang');
        $this->actingAs($admin)->getJson(route('stock-transfers.branch-products', $branch1->id))->assertStatus(200)->assertJsonPath('success', true);
        $this->actingAs($admin)->get(route('stock-transfers.index'))->assertStatus(200)->assertSee($transfer->transfer_number);
        $this->actingAs($admin)->get(route('stock-transfers.show', $transfer->id))->assertStatus(200)->assertSee($branch1Product->name);

        // CRITICAL: Verify transfer-out movement is NOT miscounted as Stock Shrinkage
        $reportService = app(\App\Services\ReportService::class);
        $shrinkage = $reportService->getStockShrinkageReport(now()->startOfDay(), now()->endOfDay());
        $this->assertEquals(0, $shrinkage['summary']['total_events']);
        $this->assertEquals(0.0, (float) $shrinkage['summary']['total_loss']);
    }

    public function test_multi_branch_consolidated_reports_and_branch_comparison(): void
    {
        $admin = User::where('username', 'admin')->firstOrFail();
        $branch1 = \App\Models\Branch::where('is_headquarters', true)->firstOrFail();
        $branch2 = \App\Models\Branch::create([
            'code' => 'CBG-02',
            'name' => 'Cabang Yogyakarta',
            'status' => true,
        ]);

        $branch1Product = Product::where('branch_id', $branch1->id)->firstOrFail();
        $branch1Product->update(['stock' => 50, 'cost_price' => 50000, 'selling_price' => 100000]);

        $branch2Product = Product::create([
            'branch_id' => $branch2->id,
            'category_id' => $branch1Product->category_id,
            'unit_id' => $branch1Product->unit_id,
            'sku' => 'YOG-001',
            'name' => 'Kopi Jogja Spesial',
            'cost_price' => 100000,
            'selling_price' => 250000,
            'stock' => 30,
            'min_stock' => 5,
            'status' => true,
        ]);

        // 1. Sale Rp 100.000 in Branch 1
        $this->actingAs($admin)->post(route('branches.switch'), ['branch_id' => $branch1->id])->assertRedirect();
        $this->actingAs($admin)->postJson(route('pos.checkout'), [
            'items' => [[
                'product_id' => $branch1Product->id,
                'qty' => 1,
                'selling_price' => 100000,
                'subtotal' => 100000,
                'discount' => 0,
            ]],
            'paid_amount' => 100000,
            'payment_method' => 'cash',
        ])->assertStatus(200);

        // 2. Sale Rp 250.000 in Branch 2
        $this->actingAs($admin)->post(route('branches.switch'), ['branch_id' => $branch2->id])->assertRedirect();
        $this->actingAs($admin)->postJson(route('pos.checkout'), [
            'items' => [[
                'product_id' => $branch2Product->id,
                'qty' => 1,
                'selling_price' => 250000,
                'subtotal' => 250000,
                'discount' => 0,
            ]],
            'paid_amount' => 250000,
            'payment_method' => 'transfer',
        ])->assertStatus(200);

        $reportService = app(\App\Services\ReportService::class);
        $start = now()->startOfDay();
        $end = now()->endOfDay();

        // While active branch is Branch 2 -> report ONLY includes Branch 2 (Rp 250.000)
        $branch2Report = $reportService->getSalesReport($start, $end);
        $this->assertEquals(1, $branch2Report['summary']['total_transactions']);
        $this->assertEquals(250000.0, (float) $branch2Report['summary']['total_grand_total']);

        // Switch to ALL BRANCHES (Consolidated) -> report aggregates Branch 1 + Branch 2 (Rp 350.000)
        $this->actingAs($admin)->post(route('branches.switch'), ['branch_id' => 'all'])->assertRedirect();
        $consolidatedReport = $reportService->getSalesReport($start, $end);
        $this->assertEquals(2, $consolidatedReport['summary']['total_transactions']);
        $this->assertEquals(350000.0, (float) $consolidatedReport['summary']['total_grand_total']);

        // Branch comparison summary accurately breaks down both branches
        $comparison = $reportService->getBranchComparisonSummary($start, $end);
        $this->assertCount(2, $comparison['branches']);
        $this->assertEquals(350000.0, (float) $comparison['totals']['net_sales']);

        // Dashboard renders consolidated mode with Branch Comparison table
        $this->actingAs($admin)->get(route('dashboard'))
            ->assertStatus(200)
            ->assertSee('Konsolidasi: Semua Cabang')
            ->assertSee('Ringkasan Performa Antar Cabang')
            ->assertSee('Cabang Yogyakarta');
    }

    public function test_stock_opname_reason_dropdown_add_delete_and_storage(): void
    {
        $admin = User::where('username', 'admin')->firstOrFail();
        $product = Product::firstOrFail();
        $product->update(['stock' => 20]);

        // 1. Create form renders default opname reasons & add-new option
        $this->actingAs($admin)->get(route('stock-opnames.create'))
            ->assertStatus(200)
            ->assertSee('Barang Rusak / Cacat')
            ->assertSee('+ Tambah Pilihan Baru...');

        // 2. Add new custom reason via AJAX endpoint
        $createRes = $this->actingAs($admin)->postJson(route('stock-opname-reasons.store'), [
            'name' => 'Kemasan Bocor Saat Pengiriman',
        ]);
        $createRes->assertStatus(201)
            ->assertJsonPath('success', true)
            ->assertJsonPath('created', true)
            ->assertJsonPath('data.name', 'Kemasan Bocor Saat Pengiriman');

        $reasonId = $createRes->json('data.id');

        // 3. Duplicate (case-insensitive) reuses existing reason without error
        $dupRes = $this->actingAs($admin)->postJson(route('stock-opname-reasons.store'), [
            'name' => 'kemasan bocor saat pengiriman',
        ]);
        $dupRes->assertStatus(200)
            ->assertJsonPath('success', true)
            ->assertJsonPath('created', false)
            ->assertJsonPath('data.id', $reasonId);

        // 4. Submit stock opname with selected custom reason -> saved to detail & stock movement notes
        $this->actingAs($admin)->post(route('stock-opnames.store'), [
            'opname_date' => now()->toDateString(),
            'notes' => 'Opname Mingguan',
            'items' => [[
                'product_id' => $product->id,
                'physical_stock' => 18,
                'notes' => 'Kemasan Bocor Saat Pengiriman',
            ]],
        ])->assertRedirect(route('stock-opnames.index'));

        $detail = \App\Models\StockOpnameDetail::latest('id')->firstOrFail();
        $this->assertEquals('Kemasan Bocor Saat Pengiriman', $detail->notes);

        $movement = \App\Models\StockMovement::where('type', 'opname')->latest('id')->firstOrFail();
        $this->assertStringContainsString('Kemasan Bocor Saat Pengiriman', (string) $movement->notes);

        // 5. Submit stock opname with empty reason (optional) still succeeds
        $this->actingAs($admin)->post(route('stock-opnames.store'), [
            'opname_date' => now()->toDateString(),
            'items' => [[
                'product_id' => $product->id,
                'physical_stock' => 17,
                'notes' => '',
            ]],
        ])->assertRedirect(route('stock-opnames.index'));

        // 6. Delete custom reason via AJAX endpoint
        $this->actingAs($admin)->deleteJson(route('stock-opname-reasons.destroy', $reasonId))
            ->assertStatus(200)
            ->assertJsonPath('success', true);

        $this->assertDatabaseMissing('stock_opname_reasons', ['id' => $reasonId]);
    }

    public function test_stock_opname_reason_product_counts_and_clickable_history_filter(): void
    {
        $admin = User::where('username', 'admin')->firstOrFail();
        $products = Product::take(2)->get();
        $this->assertCount(2, $products);

        $prodA = $products[0];
        $prodB = $products[1];
        $prodA->update(['stock' => 20]);
        $prodB->update(['stock' => 15]);

        // Opname with 2 distinct products under "Barang Rusak / Cacat" and 1 under "Kadaluarsa (Expired)"
        $this->actingAs($admin)->post(route('stock-opnames.store'), [
            'opname_date' => now()->toDateString(),
            'notes' => 'Opname Audit Gudang',
            'items' => [
                [
                    'product_id' => $prodA->id,
                    'physical_stock' => 18,
                    'notes' => 'Barang Rusak / Cacat',
                ],
                [
                    'product_id' => $prodB->id,
                    'physical_stock' => 12,
                    'notes' => 'Kadaluarsa (Expired)',
                ],
            ],
        ])->assertRedirect(route('stock-opnames.index'));

        // Second opname also flagging prodB as "Barang Rusak / Cacat" -> now 2 distinct products under Barang Rusak / Cacat
        $this->actingAs($admin)->post(route('stock-opnames.store'), [
            'opname_date' => now()->toDateString(),
            'notes' => 'Opname Lanjutan',
            'items' => [
                [
                    'product_id' => $prodB->id,
                    'physical_stock' => 11,
                    'notes' => 'Barang Rusak / Cacat',
                ],
            ],
        ])->assertRedirect(route('stock-opnames.index'));

        // 1. Index shows Rekap Jumlah Produk per Alasan with clickable links & accurate counts
        $indexRes = $this->actingAs($admin)->get(route('stock-opnames.index'));
        $indexRes->assertStatus(200)
            ->assertSee('Rekap Jumlah Produk per Alasan Opname')
            ->assertSee('2 Produk')
            ->assertSee('1 Produk')
            ->assertSee(route('stock-opnames.index', ['reason' => 'Barang Rusak / Cacat']), false)
            ->assertSee(route('stock-opnames.index', ['reason' => 'Kadaluarsa (Expired)']), false);

        // 2. Clicking "1 Produk" on "Kadaluarsa (Expired)" shows ONLY prodB's opname history under that reason
        $filteredRes = $this->actingAs($admin)->get(route('stock-opnames.index', ['reason' => 'Kadaluarsa (Expired)']));
        $filteredRes->assertStatus(200)
            ->assertSee('Riwayat Stok Opname Produk')
            ->assertSee('Kadaluarsa (Expired)')
            ->assertSee($prodB->name)
            ->assertDontSee($prodA->name);

        // 3. Edit reason name -> automatically syncs stock_opname_details & stock_movements
        $damagedReason = \App\Models\StockOpnameReason::where('name', 'Barang Rusak / Cacat')->firstOrFail();
        $this->actingAs($admin)->put(route('stock-opname-reasons.update', $damagedReason->id), [
            'name' => 'Barang Rusak Parah',
        ])->assertRedirect(route('stock-opnames.index', ['tab' => 'reasons']));

        $this->assertDatabaseHas('stock_opname_reasons', ['id' => $damagedReason->id, 'name' => 'Barang Rusak Parah']);
        $this->assertEquals(2, \App\Models\StockOpnameDetail::where('notes', 'Barang Rusak Parah')->count());
        $this->assertEquals(0, \App\Models\StockOpnameDetail::where('notes', 'Barang Rusak / Cacat')->count());
        $this->assertGreaterThanOrEqual(2, \App\Models\StockMovement::where('type', 'opname')->where('notes', 'like', '% - Barang Rusak Parah')->count());

        // 4. Duplicate rename via AJAX returns 422
        $expiredReason = \App\Models\StockOpnameReason::where('name', 'Kadaluarsa (Expired)')->firstOrFail();
        $this->actingAs($admin)->putJson(route('stock-opname-reasons.update', $expiredReason->id), [
            'name' => 'barang rusak parah',
        ])->assertStatus(422)->assertJsonPath('success', false);

        // 5. Delete via HTML form redirects back to reasons tab
        $this->actingAs($admin)->delete(route('stock-opname-reasons.destroy', $expiredReason->id))
            ->assertRedirect(route('stock-opnames.index', ['tab' => 'reasons']));
        $this->assertDatabaseMissing('stock_opname_reasons', ['id' => $expiredReason->id]);
    }

    public function test_voucher_product_specific_percentage_combines_with_manual_discount_for_non_member(): void
    {
        $admin = User::where('username', 'admin')->firstOrFail();
        $products = Product::take(2)->get();
        $prodA = $products[0];
        $prodB = $products[1];
        $prodA->update(['stock' => 30, 'selling_price' => 30000, 'cost_price' => 15000]);
        $prodB->update(['stock' => 30, 'selling_price' => 20000, 'cost_price' => 10000]);

        // 1. Create product-specific 20% voucher usable by non-members
        $this->actingAs($admin)->post(route('vouchers.store'), [
            'code' => 'KOPI20',
            'name' => 'Promo Kopi 20%',
            'type' => 'percentage',
            'value' => 20,
            'max_discount' => 15000,
            'min_purchase' => 0,
            'scope_type' => 'product',
            'product_ids' => [$prodA->id],
            'usage_limit' => 10,
            'member_only' => 0,
        ])->assertRedirect();

        $voucher = \App\Models\Voucher::where('code', 'KOPI20')->firstOrFail();

        // 1b. POS page renders Voucher popup trigger, Full Screen button & available vouchers endpoint lists KOPI20
        $this->actingAs($admin)->get(route('pos.index'))
            ->assertStatus(200)
            ->assertSee('Pilih / Scan Voucher')
            ->assertSee('voucherModal')
            ->assertSee('btnTogglePosFullscreen')
            ->assertDontSee('Atur Diskon Produk');

        $this->actingAs($admin)->getJson(route('pos.vouchers.available'))
            ->assertStatus(200)
            ->assertJsonPath('success', true)
            ->assertJsonFragment(['code' => 'KOPI20']);

        // 2. Validate via POS endpoint (2 x prodA = 60.000 eligible -> 20% = 12.000; prodB 20.000 NOT discounted)
        $valRes = $this->actingAs($admin)->postJson(route('pos.vouchers.validate'), [
            'code' => 'kopi20',
            'customer_id' => null,
            'manual_discount' => 5000,
            'items' => [
                ['product_id' => $prodA->id, 'qty' => 2, 'selling_price' => 30000, 'subtotal' => 60000, 'discount' => 0],
                ['product_id' => $prodB->id, 'qty' => 1, 'selling_price' => 20000, 'subtotal' => 20000, 'discount' => 0],
            ],
        ]);
        $valRes->assertStatus(200)
            ->assertJsonPath('success', true)
            ->assertJsonPath('discount_amount', 12000);

        // 3. Checkout combining manual discount Rp 5.000 + voucher Rp 12.000 for non-member
        $checkoutRes = $this->actingAs($admin)->postJson(route('pos.checkout'), [
            'items' => [
                ['product_id' => $prodA->id, 'qty' => 2, 'selling_price' => 30000, 'subtotal' => 60000, 'discount' => 0],
                ['product_id' => $prodB->id, 'qty' => 1, 'selling_price' => 20000, 'subtotal' => 20000, 'discount' => 0],
            ],
            'customer_id' => null,
            'discount_type' => 'fixed',
            'discount_value' => 5000,
            'voucher_code' => 'KOPI20',
            'tax_percentage' => 0,
            'paid_amount' => 63000,
            'payment_method' => 'cash',
        ]);
        $checkoutRes->assertStatus(200)->assertJsonPath('success', true);

        $sale = Sale::findOrFail($checkoutRes->json('sale_id'));
        $this->assertEquals(80000.0, (float) $sale->subtotal);
        $this->assertEquals(5000.0, (float) $sale->discount_amount);
        $this->assertEquals(12000.0, (float) $sale->voucher_discount);
        $this->assertEquals('KOPI20', $sale->voucher_code);
        $this->assertEquals(63000.0, (float) $sale->grand_total);
        $this->assertEquals(1, (int) $voucher->fresh()->used_count);
        $this->assertDatabaseHas('voucher_usages', ['voucher_id' => $voucher->id, 'sale_id' => $sale->id]);

        // 4. Receipt & Sale Show display voucher deduction; P&L does NOT deduct voucher and reports it separately
        $this->actingAs($admin)->get(route('sales.receipt', $sale->id))
            ->assertStatus(200)
            ->assertSee('Voucher (KOPI20)')
            ->assertSee('-12.000');

        // Sale subtotal=80.000, manual discount=5.000, voucher=12.000, grand_total=63.000
        // Opsi 1: P&L total_revenue excludes voucher -> 80.000 - 5.000 = 75.000 (not 63.000)
        $this->assertEquals(75000.0, (float) $sale->product_net_sales);

        $pl = app(\App\Services\ReportService::class)->getProfitLossReport(now()->startOfDay(), now()->endOfDay());
        $this->assertEquals(75000.0, (float) $pl['total_revenue']);
        $this->assertEquals(5000.0, (float) $pl['total_discounts']);
        $this->assertEquals(12000.0, (float) $pl['voucher_discount']);
        $this->assertEquals(1, (int) $pl['voucher_usage_count']);

        // Other reports exclude voucher from discount/product sales while keeping actual billing/cash separate
        $salesReport = app(\App\Services\ReportService::class)->getSalesReport(now()->startOfDay(), now()->endOfDay());
        $this->assertEquals(5000.0, (float) $salesReport['summary']['total_discount']);
        $this->assertEquals(12000.0, (float) $salesReport['summary']['total_voucher_discount']);
        $this->assertEquals(75000.0, (float) $salesReport['summary']['total_product_sales']);
        $this->assertEquals(63000.0, (float) $salesReport['summary']['total_grand_total']);

        $incomeReport = app(\App\Services\ReportService::class)->getIncomeReport(now()->startOfDay(), now()->endOfDay());
        $this->assertEquals(75000.0, (float) $incomeReport['summary']['total_penjualan']);
        $this->assertEquals(63000.0, (float) $incomeReport['summary']['total_pembayaran_real_kios']);
        $this->assertEquals(12000.0, (float) $incomeReport['summary']['total_voucher_discount']);

        // Profit & Loss Web, PDF, Excel show VOUCHER TERPAKAI separately below LABA KOTOR
        $this->actingAs($admin)->get(route('reports.profit-loss', ['period' => 'today']))
            ->assertStatus(200)
            ->assertSeeInOrder(['LABA KOTOR (GROSS PROFIT)', 'VOUCHER TERPAKAI', '1 Voucher', 'Rp 12.000']);

        $this->actingAs($admin)->get(route('reports.profit-loss.pdf', ['period' => 'today']))
            ->assertStatus(200)
            ->assertHeader('content-type', 'application/pdf');

        $plExcelRes = $this->actingAs($admin)->get(route('reports.profit-loss.excel', ['period' => 'today']));
        $plExcelRes->assertStatus(200);
        $zip = new \ZipArchive();
        $this->assertTrue($zip->open($plExcelRes->getFile()->getPathname()) === true);
        $sheet1Xml = (string) $zip->getFromName('xl/worksheets/sheet1.xml');
        $zip->close();
        $this->assertStringContainsString('Voucher Terpakai', $sheet1Xml);
        $this->assertStringContainsString('12000', $sheet1Xml);

        // Voucher usages tab filters by date range from the clickable link
        $this->actingAs($admin)->get(route('vouchers.index', [
            'tab' => 'usages',
            'start_date' => now()->format('Y-m-d'),
            'end_date' => now()->format('Y-m-d'),
        ]))
            ->assertStatus(200)
            ->assertSee('KOPI20')
            ->assertSee('Periode:');

        // Marketing wallet is NOT auto-deducted by voucher usage
        $this->assertEquals(0, \App\Models\ProfitAllocationExpense::count());
    }

    public function test_voucher_free_item_suggestion_redeem_and_single_use_lock(): void
    {
        $admin = User::where('username', 'admin')->firstOrFail();
        $prod = Product::firstOrFail();
        $prod->update(['stock' => 10, 'selling_price' => 25000, 'cost_price' => 12000]);

        $this->actingAs($admin)->post(route('vouchers.store'), [
            'code' => 'GRATIS1',
            'name' => 'Tukar Gratis 1 Produk',
            'type' => 'free_item',
            'max_qty' => 1,
            'scope_type' => 'product',
            'product_ids' => [$prod->id],
            'usage_limit' => 1,
        ])->assertRedirect();

        // 1. Validating when free product not yet in cart suggests adding it automatically
        $suggestRes = $this->actingAs($admin)->postJson(route('pos.vouchers.validate'), [
            'code' => 'GRATIS1',
            'items' => [],
        ]);
        $suggestRes->assertStatus(200)
            ->assertJsonPath('success', true)
            ->assertJsonPath('needs_product_add', true)
            ->assertJsonPath('suggested_product.id', $prod->id);

        // 2. Redeem free product at checkout -> Rp 0 grand total, stock -1
        $checkoutRes = $this->actingAs($admin)->postJson(route('pos.checkout'), [
            'items' => [
                ['product_id' => $prod->id, 'qty' => 1, 'selling_price' => 25000, 'subtotal' => 25000, 'discount' => 0],
            ],
            'voucher_code' => 'GRATIS1',
            'tax_percentage' => 0,
            'paid_amount' => 0,
            'payment_method' => 'cash',
        ]);
        $checkoutRes->assertStatus(200)->assertJsonPath('success', true);

        $sale = Sale::findOrFail($checkoutRes->json('sale_id'));
        $this->assertEquals(0.0, (float) $sale->grand_total);
        $this->assertEquals(25000.0, (float) $sale->voucher_discount);
        $this->assertEquals(9, (int) $prod->fresh()->stock);

        // 3. Re-using the single-use voucher is rejected
        $reuseRes = $this->actingAs($admin)->postJson(route('pos.vouchers.validate'), [
            'code' => 'GRATIS1',
            'items' => [
                ['product_id' => $prod->id, 'qty' => 1, 'selling_price' => 25000, 'subtotal' => 25000, 'discount' => 0],
            ],
        ]);
        $reuseRes->assertStatus(422)->assertJsonPath('success', false);
    }

    public function test_voucher_batch_generation_and_barcode_coupon_printing(): void
    {
        $admin = User::where('username', 'admin')->firstOrFail();

        $res = $this->actingAs($admin)->post(route('vouchers.generate-batch'), [
            'prefix' => 'EVENT',
            'quantity' => 5,
            'name' => 'Kupon Event Pembukaan',
            'type' => 'fixed',
            'value' => 25000,
            'scope_type' => 'all',
            'usage_limit' => 1,
        ]);
        $res->assertRedirect();

        $batchVouchers = \App\Models\Voucher::where('name', 'Kupon Event Pembukaan')->get();
        $this->assertCount(5, $batchVouchers);
        $batchCode = $batchVouchers->first()->batch_code;
        $this->assertNotNull($batchCode);

        // Verify UI pages & barcode print view render cleanly
        $this->actingAs($admin)->get(route('vouchers.index'))->assertStatus(200)->assertSee($batchCode);
        $this->actingAs($admin)->get(route('vouchers.create', ['mode' => 'batch']))->assertStatus(200)->assertSee('Generate Banyak Kode Voucher Unik');
        $this->actingAs($admin)->get(route('vouchers.show', $batchVouchers->first()->id))->assertStatus(200)->assertSee('<svg', false);
        $printRes = $this->actingAs($admin)->get(route('vouchers.print', ['batch' => $batchCode]));
        $printRes->assertStatus(200)->assertSee('<svg', false);
        foreach ($batchVouchers as $bv) {
            $printRes->assertSee($bv->code);
        }
    }

    public function test_activity_logs_capture_all_modules_export_excel_and_clear(): void
    {
        $admin = User::where('username', 'admin')->firstOrFail();
        $kasir = User::where('username', 'kasir')->firstOrFail();
        $product = Product::firstOrFail();
        $oldPrice = (float) $product->selling_price;
        $newPrice = $oldPrice + 5000;

        // Clear any logs created during seeder setup
        \App\Models\ActivityLog::query()->delete();

        // 1. Editing product selling_price records automatic diff log (old_values vs new_values)
        $this->actingAs($admin)->put(route('products.update', $product->id), [
            'category_id' => $product->category_id,
            'unit_id' => $product->unit_id,
            'sku' => $product->sku,
            'barcode' => $product->barcode,
            'name' => $product->name,
            'cost_price' => (float) $product->cost_price,
            'selling_price' => $newPrice,
            'min_stock' => (float) $product->min_stock,
            'status' => 1,
        ])->assertRedirect(route('products.index'));

        $prodLog = \App\Models\ActivityLog::where('module', 'product')
            ->where('action', 'updated')
            ->latest('id')
            ->firstOrFail();
        $this->assertEquals($oldPrice, (float) ($prodLog->old_values['selling_price'] ?? 0));
        $this->assertEquals($newPrice, (float) ($prodLog->new_values['selling_price'] ?? 0));
        $this->assertStringContainsString('Harga Jual', $prodLog->description);

        // 2. POS checkout records explicit sale checkout log
        $product->update(['stock' => 20]);
        $this->actingAs($admin)->postJson(route('pos.checkout'), [
            'items' => [[
                'product_id' => $product->id,
                'qty' => 1,
                'selling_price' => $newPrice,
                'subtotal' => $newPrice,
                'discount' => 0,
            ]],
            'tax_percentage' => 0,
            'paid_amount' => $newPrice,
            'payment_method' => 'cash',
        ])->assertStatus(200);

        $this->assertDatabaseHas('activity_logs', [
            'module' => 'sale',
            'action' => 'checkout',
        ]);

        // 3. Index & filtered views render 200 for Admin; Kasir is denied (403)
        $this->actingAs($admin)->get(route('activity-logs.index'))
            ->assertStatus(200)
            ->assertSee($prodLog->description);

        $this->actingAs($admin)->get(route('activity-logs.index', ['module' => 'product']))
            ->assertStatus(200)
            ->assertSee('Harga Jual');

        $this->actingAs($kasir)->get(route('activity-logs.index'))
            ->assertStatus(403);

        // 4. Export Excel (.xlsx) returns valid OpenXML workbook
        $excelRes = $this->actingAs($admin)->get(route('activity-logs.excel'));
        $excelRes->assertStatus(200);
        $this->assertStringContainsString('spreadsheetml.sheet', (string) $excelRes->headers->get('Content-Type'));
        $zip = new \ZipArchive();
        $this->assertTrue($zip->open($excelRes->getFile()->getPathname()) === true);
        $this->assertNotFalse($zip->locateName('xl/worksheets/sheet1.xml'));
        $zip->close();

        // 5. Clear logs purges existing entries and records 1 audit entry for the clear action
        $this->actingAs($admin)->delete(route('activity-logs.clear'), ['retention' => 'all'])
            ->assertRedirect(route('activity-logs.index'));

        $this->assertEquals(1, \App\Models\ActivityLog::count());
        $this->assertDatabaseHas('activity_logs', [
            'module' => 'setting',
            'action' => 'cleared',
        ]);
    }

    public function test_admin_assigned_to_specific_branch_cannot_switch_branches(): void
    {
        $branch1 = \App\Models\Branch::where('is_headquarters', true)->firstOrFail();
        $branch2 = \App\Models\Branch::create([
            'code' => 'CBG-02',
            'name' => 'Cabang Medan',
            'status' => true,
        ]);

        $adminRole = \App\Models\Role::where('slug', 'admin')->firstOrFail();

        $adminLocked = User::create([
            'name' => 'Admin Cabang Medan',
            'username' => 'admin_medan',
            'email' => 'admin.medan@example.com',
            'password' => bcrypt('password'),
            'role_id' => $adminRole->id,
            'branch_id' => $branch2->id,
            'status' => true,
        ]);

        $adminAll = User::create([
            'name' => 'Admin Lintas Cabang',
            'username' => 'admin_all',
            'email' => 'admin.all@example.com',
            'password' => bcrypt('password'),
            'role_id' => $adminRole->id,
            'branch_id' => null,
            'status' => true,
        ]);

        // 1. Branch-locked Admin cannot switch branch
        $this->assertFalse(\App\Support\BranchContext::canSwitchBranch($adminLocked));
        $this->assertEquals($branch2->id, \App\Support\BranchContext::currentBranchId($adminLocked));

        $this->actingAs($adminLocked)->post(route('branches.switch'), ['branch_id' => $branch1->id])
            ->assertStatus(403);

        $this->actingAs($adminLocked)->get(route('dashboard'))
            ->assertStatus(200)
            ->assertSee('Cabang Medan')
            ->assertDontSee('Pilih Cabang Aktif');

        // 2. All-Branches Admin (branch_id = null) CAN switch branch
        $this->assertTrue(\App\Support\BranchContext::canSwitchBranch($adminAll));
        $this->actingAs($adminAll)->post(route('branches.switch'), ['branch_id' => $branch2->id])
            ->assertRedirect();
        $this->actingAs($adminAll)->get(route('dashboard'))
            ->assertStatus(200)
            ->assertSee('Pilih Cabang Aktif');
    }

    public function test_bulk_delete_products_selected_and_select_all_matching(): void
    {
        $admin = User::where('username', 'admin')->firstOrFail();
        $kasir = User::where('username', 'kasir')->firstOrFail();

        // 1. Products index renders Select All & Bulk Delete UI cleanly
        $this->actingAs($admin)->get(route('products.index'))
            ->assertStatus(200)
            ->assertSee('btnDeleteSelectedProducts')
            ->assertSee('selectAllProducts');

        $products = Product::take(3)->get();
        $this->assertCount(3, $products);

        // 2. Kasir (without products.manage) cannot bulk delete
        $this->actingAs($kasir)->delete(route('products.bulk-destroy'), [
            'product_ids' => [$products[0]->id],
        ])->assertStatus(403);

        // 3. Bulk delete 2 selected products
        $this->actingAs($admin)->delete(route('products.bulk-destroy'), [
            'product_ids' => [$products[0]->id, $products[1]->id],
        ])->assertRedirect(route('products.index'));

        $this->assertSoftDeleted('products', ['id' => $products[0]->id]);
        $this->assertSoftDeleted('products', ['id' => $products[1]->id]);
        $this->assertNotSoftDeleted('products', ['id' => $products[2]->id]);
        $this->assertDatabaseHas('activity_logs', [
            'module' => 'product',
            'action' => 'deleted',
            'description' => 'Menghapus 2 produk secara massal',
        ]);

        // 4. Select-all matching specific category only deletes products in that category
        $targetCategoryId = $products[2]->category_id;
        $otherCategory = \App\Models\Category::where('id', '!=', $targetCategoryId)->first();
        $otherCatProductCountBefore = $otherCategory
            ? Product::where('category_id', $otherCategory->id)->count()
            : 0;

        $this->actingAs($admin)->delete(route('products.bulk-destroy'), [
            'select_all_matching' => 1,
            'category_id' => $targetCategoryId,
        ])->assertRedirect(route('products.index'));

        $this->assertEquals(0, Product::where('category_id', $targetCategoryId)->count());
        if ($otherCategory) {
            $this->assertEquals($otherCatProductCountBefore, Product::where('category_id', $otherCategory->id)->count());
        }
    }

    public function test_sales_by_customer_report_filters_by_member_level_on_web_pdf_and_excel(): void
    {
        $admin = User::where('username', 'admin')->firstOrFail();
        $product = Product::firstOrFail();
        $product->update(['stock' => 50, 'selling_price' => 50000, 'cost_price' => 25000]);

        $resellerCust = Customer::create([
            'code' => 'RSL-901',
            'name' => 'Toko Reseller Jaya',
            'member_level' => 'reseller',
            'status' => true,
        ]);

        $dapurCust = Customer::create([
            'code' => 'DPR-902',
            'name' => 'Katering Dapur Nikmat',
            'member_level' => 'dapur',
            'status' => true,
        ]);

        // 1. Sale for Reseller (Rp 50.000)
        $this->actingAs($admin)->postJson(route('pos.checkout'), [
            'items' => [['product_id' => $product->id, 'qty' => 1, 'selling_price' => 50000, 'subtotal' => 50000, 'discount' => 0]],
            'customer_id' => $resellerCust->id,
            'tax_percentage' => 0,
            'paid_amount' => 50000,
            'payment_method' => 'cash',
        ])->assertStatus(200);

        // 2. Sale for Dapur (Rp 100.000)
        $this->actingAs($admin)->postJson(route('pos.checkout'), [
            'items' => [['product_id' => $product->id, 'qty' => 2, 'selling_price' => 50000, 'subtotal' => 100000, 'discount' => 0]],
            'customer_id' => $dapurCust->id,
            'tax_percentage' => 0,
            'paid_amount' => 100000,
            'payment_method' => 'cash',
        ])->assertStatus(200);

        // 3. Sale for General / Non-Member (Rp 50.000)
        $this->actingAs($admin)->postJson(route('pos.checkout'), [
            'items' => [['product_id' => $product->id, 'qty' => 1, 'selling_price' => 50000, 'subtotal' => 50000, 'discount' => 0]],
            'customer_id' => null,
            'tax_percentage' => 0,
            'paid_amount' => 50000,
            'payment_method' => 'cash',
        ])->assertStatus(200);

        // Verify ReportService filters accurately by member_level
        $reportService = app(\App\Services\ReportService::class);
        $start = now()->startOfDay();
        $end = now()->endOfDay();

        $resellerReport = $reportService->getSalesByCustomerReport($start, $end, null, 'total_desc', null, 'reseller');
        $this->assertCount(1, $resellerReport['customers']);
        $this->assertEquals($resellerCust->id, $resellerReport['customers']->first()->customer_id);
        $this->assertEquals(50000.0, (float) $resellerReport['summary']['total_spent']);

        $dapurReport = $reportService->getSalesByCustomerReport($start, $end, null, 'total_desc', null, 'dapur');
        $this->assertCount(1, $dapurReport['customers']);
        $this->assertEquals($dapurCust->id, $dapurReport['customers']->first()->customer_id);
        $this->assertEquals(100000.0, (float) $dapurReport['summary']['total_spent']);

        $umumReport = $reportService->getSalesByCustomerReport($start, $end, null, 'total_desc', null, 'umum');
        $this->assertCount(1, $umumReport['customers']);
        $this->assertNull($umumReport['customers']->first()->customer_id);

        // Unified searchable dropdown renders Level Member options & active filter badge
        $this->actingAs($admin)->get(route('reports.sales-by-customer', ['period' => 'today', 'member_level' => 'reseller']))
            ->assertStatus(200)
            ->assertSee('Customer / Level Member (Searchable)')
            ->assertSee('Filter Level Member')
            ->assertSee('Level: Reseller')
            ->assertSee('Toko Reseller Jaya');

        // PDF & Excel exports work with member_level filter
        $this->actingAs($admin)->get(route('reports.sales-by-customer.pdf', ['period' => 'today', 'member_level' => 'reseller']))
            ->assertStatus(200);
        $this->actingAs($admin)->get(route('reports.sales-by-customer.excel', ['period' => 'today', 'member_level' => 'reseller']))
            ->assertStatus(200);
    }

    public function test_qris_overpayment_calculates_and_saves_change_amount(): void
    {
        $admin = User::where('username', 'admin')->firstOrFail();
        $product = Product::firstOrFail();
        $product->update(['stock' => 20, 'selling_price' => 45000, 'cost_price' => 20000]);

        $res = $this->actingAs($admin)->postJson(route('pos.checkout'), [
            'items' => [[
                'product_id' => $product->id,
                'qty' => 1,
                'selling_price' => 45000,
                'subtotal' => 45000,
                'discount' => 0,
            ]],
            'tax_percentage' => 0,
            'paid_amount' => 50000,
            'payment_method' => 'qris',
        ]);

        $res->assertStatus(200)
            ->assertJsonPath('success', true)
            ->assertJsonPath('change_amount', 5000);

        $sale = Sale::findOrFail($res->json('sale_id'));
        $this->assertEquals(5000.0, (float) $sale->change_amount);

        $this->actingAs($admin)->get(route('sales.receipt', $sale->id))
            ->assertStatus(200)
            ->assertSee('Kembalian:')
            ->assertSee('5.000');
    }

    public function test_cash_shift_closing_and_reconciliation_display_paid_and_change_amounts(): void
    {
        $admin = User::where('username', 'admin')->firstOrFail();
        $product = Product::firstOrFail();
        $product->update(['stock' => 50, 'selling_price' => 25000, 'cost_price' => 10000]);

        $this->actingAs($admin)->post(route('cash-shifts.open'), [
            'opening_cash' => '100000',
            'notes' => 'Shift Uji Kembalian',
        ]);

        $shift = $admin->fresh()->currentOpenShift;
        $this->assertNotNull($shift);

        // 1. Cash sale: Rp 50.000 paid with Rp 100.000 -> change Rp 50.000
        $this->actingAs($admin)->postJson(route('pos.checkout'), [
            'items' => [[
                'product_id' => $product->id,
                'qty' => 2,
                'selling_price' => 25000,
                'subtotal' => 50000,
                'discount' => 0,
            ]],
            'tax_percentage' => 0,
            'paid_amount' => 100000,
            'payment_method' => 'cash',
        ])->assertStatus(200);

        // 2. QRIS sale: Rp 25.000 paid with Rp 30.000 -> change Rp 5.000
        $this->actingAs($admin)->postJson(route('pos.checkout'), [
            'items' => [[
                'product_id' => $product->id,
                'qty' => 1,
                'selling_price' => 25000,
                'subtotal' => 25000,
                'discount' => 0,
            ]],
            'tax_percentage' => 0,
            'paid_amount' => 30000,
            'payment_method' => 'qris',
        ])->assertStatus(200);

        $summary = app(\App\Services\CashService::class)->calculateShiftSummary($shift);
        $this->assertEquals(130000.0, $summary['total_paid_amount']);
        $this->assertEquals(55000.0, $summary['total_change_amount']);
        $this->assertEquals(50000.0, $summary['cash_change_amount']);
        $this->assertEquals(5000.0, $summary['non_cash_change_amount']);
        $this->assertEquals(5000.0, $summary['cash_out']);
        $this->assertEquals(5000.0, $summary['change_cash_out']);
        // Opening 100.000 + Cash Sales 50.000 - QRIS Cash Change 5.000 = 145.000
        $this->assertEquals(145000.0, $summary['expected_cash']);

        // Active shift closing screen shows paid & change info inside Riwayat Arus Kas Selama Shift (Keterangan column), not as top summary cards
        $this->actingAs($admin)->get(route('cash-shifts.current'))
            ->assertStatus(200)
            ->assertDontSee('Total Uang Dibayar Pelanggan')
            ->assertSee('Kembalian Non-Tunai/QRIS: Rp 5.000')
            ->assertSee('Rp 145.000')
            ->assertSee('Riwayat Arus Kas Selama Shift')
            ->assertSee('Kembalian Tunai dari Pembayaran QRIS')
            ->assertSee('Uang Dibayar: Rp 100.000')
            ->assertSee('Kembalian: Rp 50.000')
            ->assertSee('Uang Dibayar: Rp 30.000')
            ->assertSee('Kembalian: Rp 5.000')
            ->assertSee('Total Uang Dibayar: Rp 130.000')
            ->assertSee('Total Uang Kembalian: Rp 55.000');

        // Close shift with Rp 145.000 (matching expected cash after Rp 5.000 QRIS change taken from drawer)
        $this->actingAs($admin)->post(route('cash-shifts.close'), [
            'cash_shift_id' => $shift->id,
            'closing_cash_actual' => '145000',
            'notes' => 'Closing selesai',
        ]);

        $this->assertEquals(0.0, (float) $shift->fresh()->difference);

        $this->actingAs($admin)->get(route('cash-shifts.show', $shift->id))
            ->assertStatus(200)
            ->assertSee('Download PDF')
            ->assertSee(route('cash-shifts.pdf', $shift->id))
            ->assertSee('Termasuk Kembalian Tunai Pembayaran Non-Tunai/QRIS dari Laci: Rp 5.000')
            ->assertSee('Total Uang Dibayar')
            ->assertSee('Rp 130.000')
            ->assertSee('Total Kembalian')
            ->assertSee('Rp 55.000')
            ->assertSee('Uang Dibayar')
            ->assertSee('Kembalian')
            ->assertSee('Rp 100.000')
            ->assertSee('Rp 50.000')
            ->assertSee('Rp 30.000')
            ->assertSee('Rp 5.000');

        $pdfResponse = $this->actingAs($admin)->get(route('cash-shifts.pdf', $shift->id));
        $pdfResponse->assertStatus(200)
            ->assertHeader('content-type', 'application/pdf');
        $this->assertStringContainsString('Rekonsiliasi-Shift-' . $shift->id, (string) $pdfResponse->headers->get('content-disposition'));
    }

    public function test_receivable_payment_supports_image_and_pdf_proof_upload(): void
    {
        \Illuminate\Support\Facades\Storage::fake('public');

        $admin = User::where('username', 'admin')->firstOrFail();
        $customer = Customer::firstOrFail();
        $product = Product::firstOrFail();
        $product->update(['stock' => 50, 'selling_price' => 100000, 'cost_price' => 50000]);

        // Create a debt sale of Rp 200.000
        $this->actingAs($admin)->postJson(route('pos.checkout'), [
            'items' => [[
                'product_id' => $product->id,
                'qty' => 2,
                'selling_price' => 100000,
                'subtotal' => 200000,
                'discount' => 0,
            ]],
            'customer_id' => $customer->id,
            'tax_percentage' => 0,
            'paid_amount' => 0,
            'payment_method' => 'debt',
        ])->assertStatus(200);

        // 1. Invalid file type is rejected
        $invalidFile = \Illuminate\Http\UploadedFile::fake()->create('malicious.txt', 10, 'text/plain');
        $this->actingAs($admin)->post(route('receivables.pay', $customer->id), [
            'amount' => '50000',
            'payment_method' => 'transfer',
            'payment_proof' => $invalidFile,
        ])->assertSessionHasErrors('payment_proof');

        // 2. Upload image proof (PNG) for first installment Rp 80.000
        $imgFile = \Illuminate\Http\UploadedFile::fake()->image('bukti-bca.png', 400, 400);
        $this->actingAs($admin)->post(route('receivables.pay', $customer->id), [
            'amount' => '80.000',
            'payment_method' => 'transfer',
            'notes' => 'Cicilan 1 via BCA',
            'payment_proof' => $imgFile,
        ])->assertRedirect(route('receivables.show', $customer->id));

        $imgPayment = \App\Models\ReceivablePayment::latest('id')->firstOrFail();
        $this->assertNotNull($imgPayment->payment_proof);
        $this->assertEquals('bukti-bca.png', $imgPayment->payment_proof_name);
        $this->assertTrue($imgPayment->isPaymentProofImage());
        $this->assertFalse($imgPayment->isPaymentProofPdf());
        \Illuminate\Support\Facades\Storage::disk('public')->assertExists($imgPayment->payment_proof);

        // Inline view & download endpoints work for image
        $this->actingAs($admin)->get(route('receivables.payment.proof', $imgPayment->id))
            ->assertStatus(200);
        $this->actingAs($admin)->get(route('receivables.payment.proof', ['payment' => $imgPayment->id, 'download' => 1]))
            ->assertStatus(200);

        // 3. Upload PDF proof for remaining Rp 120.000
        $pdfFile = \Illuminate\Http\UploadedFile::fake()->create('mutasi-pelunasan.pdf', 150, 'application/pdf');
        $this->actingAs($admin)->post(route('receivables.pay', $customer->id), [
            'amount' => '120000',
            'payment_method' => 'transfer',
            'notes' => 'Pelunasan akhir',
            'payment_proof' => $pdfFile,
        ])->assertRedirect(route('receivables.show', $customer->id));

        $pdfPayment = \App\Models\ReceivablePayment::latest('id')->firstOrFail();
        $this->assertNotNull($pdfPayment->payment_proof);
        $this->assertEquals('mutasi-pelunasan.pdf', $pdfPayment->payment_proof_name);
        $this->assertTrue($pdfPayment->isPaymentProofPdf());
        \Illuminate\Support\Facades\Storage::disk('public')->assertExists($pdfPayment->payment_proof);

        $this->actingAs($admin)->get(route('receivables.payment.proof', $pdfPayment->id))
            ->assertStatus(200);

        // Receivables show page renders proof buttons for both image and PDF
        $this->actingAs($admin)->get(route('receivables.show', $customer->id))
            ->assertStatus(200)
            ->assertSee(route('receivables.payment.proof', ['payment' => $imgPayment->id], false))
            ->assertSee(route('receivables.payment.proof', ['payment' => $pdfPayment->id], false));
    }

    public function test_stock_opname_accepts_and_persists_decimal_physical_stock(): void
    {
        $admin = User::where('username', 'admin')->firstOrFail();
        $product = Product::firstOrFail();
        $product->update(['stock' => 10.5]);

        // Form pre-populates all products directly without "Tambah Baris Produk" button and supports decimals
        $allProducts = Product::where('branch_id', $product->branch_id)->orderBy('name')->get();
        $createRes = $this->actingAs($admin)->get(route('stock-opnames.create'))
            ->assertStatus(200)
            ->assertDontSee('Tambah Baris Produk')
            ->assertSee('step="any"', false)
            ->assertSee('id="opnameProductSearch"', false);
        foreach ($allProducts as $p) {
            $createRes->assertSee($p->name)
                ->assertSee('value="' . $p->id . '"', false);
        }

        // Submit decimal physical_stock (dot format)
        $this->actingAs($admin)->post(route('stock-opnames.store'), [
            'opname_date' => now()->toDateString(),
            'notes' => 'Opname stok desimal',
            'items' => [[
                'product_id' => $product->id,
                'physical_stock' => '8.25',
                'notes' => 'Susut timbangan',
            ]],
        ])->assertRedirect(route('stock-opnames.index'))
          ->assertSessionHasNoErrors();

        $this->assertEquals(8.25, (float) $product->fresh()->stock);

        $opname = \App\Models\StockOpname::latest('id')->firstOrFail();
        $detail = $opname->details()->firstOrFail();
        $this->assertEquals(10.5, (float) $detail->system_stock);
        $this->assertEquals(8.25, (float) $detail->physical_stock);
        $this->assertEquals(-2.25, (float) $detail->difference);

        // Submit decimal physical_stock with comma separator ("9,75")
        $this->actingAs($admin)->post(route('stock-opnames.store'), [
            'opname_date' => now()->toDateString(),
            'notes' => 'Opname koma desimal',
            'items' => [[
                'product_id' => $product->id,
                'physical_stock' => '9,75',
                'notes' => '',
            ]],
        ])->assertRedirect(route('stock-opnames.index'))
          ->assertSessionHasNoErrors();

        $this->assertEquals(9.75, (float) $product->fresh()->stock);

        // Detail & index pages display formatted decimals cleanly
        $this->actingAs($admin)->get(route('stock-opnames.show', $opname->id))
            ->assertStatus(200)
            ->assertSee('10,5')
            ->assertSee('8,25')
            ->assertSee('-2,25');

        $this->actingAs($admin)->get(route('stock-opnames.index'))
            ->assertStatus(200)
            ->assertSee('-2,25');
    }

    public function test_manual_stock_movement_uses_dedicated_multi_row_page_and_saves_atomically(): void
    {
        $gudang = User::where('username', 'gudang')->firstOrFail();
        $products = Product::take(2)->get();
        $this->assertGreaterThanOrEqual(2, $products->count());

        $prodA = $products[0];
        $prodB = $products[1];
        $prodA->update(['stock' => 20]);
        $prodB->update(['stock' => 10]);

        // 1. Histori Keluar Masuk links to dedicated page and no longer uses modal
        $this->actingAs($gudang)->get(route('stocks.history'))
            ->assertStatus(200)
            ->assertSee(route('stocks.history.manual.create'))
            ->assertDontSee('id="manualMovementModal"', false);

        // 2. Dedicated multi-row create page loads cleanly
        $this->actingAs($gudang)->get(route('stocks.history.manual.create'))
            ->assertStatus(200)
            ->assertSee('Catat Barang Masuk / Keluar Manual')
            ->assertSee('Tambah Baris Produk');

        // 3. Submit multiple rows (mix of in & out with decimal quantities)
        $this->actingAs($gudang)->post(route('stocks.history.manual'), [
            'general_notes' => 'Audit gudang sore',
            'items' => [
                [
                    'product_id' => $prodA->id,
                    'direction' => 'out',
                    'qty' => '2,5',
                    'reason_category' => 'Barang Rusak / Pecah',
                    'notes' => 'Kemasan sobek',
                ],
                [
                    'product_id' => $prodB->id,
                    'direction' => 'in',
                    'qty' => '3.75',
                    'reason_category' => 'Bonus dari Supplier',
                    'notes' => '',
                ],
            ],
        ])->assertRedirect(route('stocks.history'))
          ->assertSessionHasNoErrors();

        $this->assertEquals(17.5, (float) $prodA->fresh()->stock);
        $this->assertEquals(13.75, (float) $prodB->fresh()->stock);

        $this->assertDatabaseHas('stock_movements', [
            'product_id' => $prodA->id,
            'type' => 'adjustment',
            'qty_out' => 2.5,
            'notes' => '[Barang Keluar Manual - Barang Rusak / Pecah] Kemasan sobek',
        ]);
        $this->assertDatabaseHas('stock_movements', [
            'product_id' => $prodB->id,
            'type' => 'adjustment',
            'qty_in' => 3.75,
            'notes' => '[Barang Masuk Manual - Bonus dari Supplier] Audit gudang sore',
        ]);

        // 4. Atomic rollback when a subsequent row has insufficient stock
        $this->actingAs($gudang)->from(route('stocks.history.manual.create'))
            ->post(route('stocks.history.manual'), [
                'items' => [
                    [
                        'product_id' => $prodA->id,
                        'direction' => 'in',
                        'qty' => '5',
                        'reason_category' => 'Koreksi Input Stok',
                        'notes' => 'Harus rollback',
                    ],
                    [
                        'product_id' => $prodB->id,
                        'direction' => 'out',
                        'qty' => '999',
                        'reason_category' => 'Hilang / Selisih Gudang',
                        'notes' => 'Melebihi stok',
                    ],
                ],
            ])->assertRedirect(route('stocks.history.manual.create'))
              ->assertSessionHas('error');

        // Stock A must remain 17.5 (not 22.5) due to transaction rollback
        $this->assertEquals(17.5, (float) $prodA->fresh()->stock);
        $this->assertEquals(13.75, (float) $prodB->fresh()->stock);
    }

    public function test_income_report_clickable_repayment_badge_provides_daily_repayment_list(): void
    {
        $admin = User::where('username', 'admin')->firstOrFail();
        $customer = Customer::firstOrFail();
        $product = Product::firstOrFail();
        $product->update(['stock' => 50, 'selling_price' => 100000, 'cost_price' => 50000]);

        $day1 = now()->subDays(2)->startOfDay()->addHours(10);
        $day2 = now()->subDay()->startOfDay()->addHours(14);
        $day2Key = $day2->format('Y-m-d');

        // 1. Debt sale on Day 1 (Rp 200.000, no DP)
        $res = $this->actingAs($admin)->postJson(route('pos.checkout'), [
            'items' => [[
                'product_id' => $product->id,
                'qty' => 2,
                'selling_price' => 100000,
                'subtotal' => 200000,
                'discount' => 0,
            ]],
            'customer_id' => $customer->id,
            'tax_percentage' => 0,
            'paid_amount' => 0,
            'payment_method' => 'debt',
        ])->assertStatus(200);

        $sale = Sale::findOrFail($res->json('sale_id'));
        $sale->update(['transaction_date' => $day1]);

        // 2. Two repayments on Day 2 (Rp 75.000 Cash + Rp 50.000 Transfer = Rp 125.000)
        $this->actingAs($admin)->post(route('receivables.pay', $customer->id), [
            'amount' => '75000',
            'payment_method' => 'cash',
            'payment_date' => $day2->format('Y-m-d H:i:s'),
            'notes' => 'Cicilan tunai hari kedua',
        ])->assertRedirect(route('receivables.show', $customer->id));

        $pmt1 = \App\Models\ReceivablePayment::latest('id')->firstOrFail();

        $this->actingAs($admin)->post(route('receivables.pay', $customer->id), [
            'amount' => '50000',
            'payment_method' => 'transfer',
            'payment_date' => $day2->copy()->addMinutes(30)->format('Y-m-d H:i:s'),
            'notes' => 'Cicilan transfer hari kedua',
        ])->assertRedirect(route('receivables.show', $customer->id));

        $pmt2 = \App\Models\ReceivablePayment::latest('id')->firstOrFail();

        // Verify ReportService groups repayments by date
        $report = app(\App\Services\ReportService::class)->getIncomeReport($day1->copy()->startOfDay(), now()->endOfDay());
        $this->assertArrayHasKey($day2Key, $report['repayments_by_date']);
        $this->assertCount(2, $report['repayments_by_date'][$day2Key]);

        // Verify income report view renders clickable trigger + modal + both repayment numbers for that date
        $this->actingAs($admin)->get(route('reports.income', [
            'period' => 'custom',
            'start_date' => $day1->format('Y-m-d'),
            'end_date' => now()->format('Y-m-d'),
        ]))
            ->assertStatus(200)
            ->assertSee('openDailyRepaymentsModal(this)', false)
            ->assertSee('data-date="' . $day2Key . '"', false)
            ->assertSee('+Pelunasan Rp125.000')
            ->assertSee('id="dailyRepaymentsModal"', false)
            ->assertSee($pmt1->payment_number)
            ->assertSee($pmt2->payment_number)
            ->assertSee('Cicilan tunai hari kedua')
            ->assertSee('Cicilan transfer hari kedua');
    }

    public function test_income_report_kpi_cards_link_to_matching_detail_pages(): void
    {
        $admin = User::where('username', 'admin')->firstOrFail();
        $customer = Customer::firstOrFail();
        $product = Product::firstOrFail();
        $product->update(['stock' => 50, 'selling_price' => 100000, 'cost_price' => 60000]);

        // 1. Cash sale Rp 100.000
        $cashRes = $this->actingAs($admin)->postJson(route('pos.checkout'), [
            'items' => [[
                'product_id' => $product->id,
                'qty' => 1,
                'selling_price' => 100000,
                'subtotal' => 100000,
                'discount' => 0,
            ]],
            'tax_percentage' => 0,
            'paid_amount' => 100000,
            'payment_method' => 'cash',
        ])->assertStatus(200);
        $cashInvoice = $cashRes->json('invoice_number');

        // 2. Debt sale Rp 200.000 with DP Rp 50.000 via QRIS (Credit = Rp 150.000)
        $debtRes = $this->actingAs($admin)->postJson(route('pos.checkout'), [
            'items' => [[
                'product_id' => $product->id,
                'qty' => 2,
                'selling_price' => 100000,
                'subtotal' => 200000,
                'discount' => 0,
            ]],
            'customer_id' => $customer->id,
            'tax_percentage' => 0,
            'paid_amount' => 50000,
            'payment_method' => 'debt',
            'dp_payment_method' => 'qris',
        ])->assertStatus(200);
        $debtInvoice = $debtRes->json('invoice_number');

        // 3. Subsequent repayment Rp 40.000 via Transfer
        $this->actingAs($admin)->post(route('receivables.pay', $customer->id), [
            'amount' => '40000',
            'payment_method' => 'transfer',
            'notes' => 'Pelunasan parsial hari ini',
        ])->assertRedirect(route('receivables.show', $customer->id));
        $repayment = \App\Models\ReceivablePayment::latest('id')->firstOrFail();

        $params = [
            'period' => 'today',
            'start_date' => now()->format('Y-m-d'),
            'end_date' => now()->format('Y-m-d'),
        ];

        // Main income page renders clickable links for all 3 KPI cards
        $this->actingAs($admin)->get(route('reports.income', $params))
            ->assertStatus(200)
            ->assertSee(route('reports.income.detail', array_merge(['type' => 'sales'], $params)))
            ->assertSee(route('reports.income.detail', array_merge(['type' => 'real-payment'], $params)))
            ->assertSee(route('reports.income.detail', array_merge(['type' => 'credit'], $params)));

        // Totals from getIncomeDetail must match getIncomeReport exactly
        $reportService = app(\App\Services\ReportService::class);
        $incomeReport = $reportService->getIncomeReport(now()->startOfDay(), now()->endOfDay());
        $detail = $reportService->getIncomeDetail(now()->startOfDay(), now()->endOfDay(), 'sales');

        $this->assertEquals($incomeReport['summary']['total_penjualan'], $detail['summary']['total_penjualan']);
        $this->assertEquals($incomeReport['summary']['total_pembayaran_real_kios'], $detail['summary']['total_pembayaran_real_kios']);
        $this->assertEquals($incomeReport['summary']['total_credit'], $detail['summary']['total_credit']);

        // 1) Detail Total Penjualan
        $this->actingAs($admin)->get(route('reports.income.detail', array_merge(['type' => 'sales'], $params)))
            ->assertStatus(200)
            ->assertSee('Detail Total Penjualan (Omset)')
            ->assertSee($cashInvoice)
            ->assertSee($debtInvoice)
            ->assertSee('Rp300.000');

        // 2) Detail Pembayaran Real Kios (100k cash + 50k DP QRIS + 40k TF repayment = 190k)
        $this->actingAs($admin)->get(route('reports.income.detail', array_merge(['type' => 'real-payment'], $params)))
            ->assertStatus(200)
            ->assertSee('Detail Pembayaran Real Kios')
            ->assertSee($cashInvoice)
            ->assertSee($debtInvoice)
            ->assertSee($repayment->payment_number)
            ->assertSee('Pelunasan Piutang')
            ->assertSee('Rp190.000');

        // 3) Detail Total Credit (Piutang Baru = 150k, remaining now = 110k)
        $this->actingAs($admin)->get(route('reports.income.detail', array_merge(['type' => 'credit'], $params)))
            ->assertStatus(200)
            ->assertSee('Detail Total Credit (Piutang Baru)')
            ->assertSee($debtInvoice)
            ->assertDontSee($cashInvoice)
            ->assertSee('Rp150.000')
            ->assertSee('Rp110.000');

        // 4) Excel export has separate "Pelunasan Piutang" column on Sheet 1 & repayment detail on Sheet 2
        $excelResponse = $this->actingAs($admin)->get(route('reports.income.excel', $params));
        $excelResponse->assertStatus(200);
        $zip = new \ZipArchive();
        $this->assertTrue($zip->open($excelResponse->getFile()->getPathname()) === true);
        $sheet1Xml = (string) $zip->getFromName('xl/worksheets/sheet1.xml');
        $sheet2Xml = (string) $zip->getFromName('xl/worksheets/sheet2.xml');
        $zip->close();

        $this->assertStringContainsString('Pembayaran Real Kios', $sheet1Xml);
        $this->assertStringContainsString('Pelunasan Piutang', $sheet1Xml);
        $this->assertStringContainsString('190000', $sheet1Xml);
        $this->assertStringContainsString('40000', $sheet1Xml);
        $this->assertStringContainsString($repayment->payment_number, $sheet2Xml);
        $this->assertStringContainsString('Pelunasan parsial hari ini', $sheet2Xml);
    }

    public function test_voucher_create_unifies_member_only_into_member_level_dropdown(): void
    {
        $admin = User::where('username', 'admin')->firstOrFail();

        // Checkbox chkMemberOnly is removed; option __member_only__ is inside Level Member dropdown
        $this->actingAs($admin)->get(route('vouchers.create'))
            ->assertStatus(200)
            ->assertDontSee('id="chkMemberOnly"', false)
            ->assertSee('value="__member_only__"', false)
            ->assertSee('Wajib Member Terdaftar (Tidak untuk Umum)');

        // Single voucher created with member_level = __member_only__ sets member_only=true & member_level=null
        $this->actingAs($admin)->post(route('vouchers.store'), [
            'code' => 'MEMONLY10',
            'name' => 'Promo Khusus Member Terdaftar',
            'type' => 'fixed',
            'value' => 10000,
            'scope_type' => 'all',
            'min_purchase' => 0,
            'member_level' => '__member_only__',
        ])->assertSessionHasNoErrors();

        $vSingle = \App\Models\Voucher::where('code', 'MEMONLY10')->firstOrFail();
        $this->assertTrue($vSingle->member_only);
        $this->assertNull($vSingle->member_level);

        // Batch vouchers created with member_level = __member_only__ also set member_only=true & member_level=null
        $this->actingAs($admin)->post(route('vouchers.generate-batch'), [
            'prefix' => 'MBR',
            'quantity' => 2,
            'name' => 'Batch Member Only',
            'type' => 'fixed',
            'value' => 5000,
            'scope_type' => 'all',
            'min_purchase' => 0,
            'member_level' => '__member_only__',
        ])->assertSessionHasNoErrors();

        $batchVouchers = \App\Models\Voucher::where('name', 'Batch Member Only')->get();
        $this->assertCount(2, $batchVouchers);
        foreach ($batchVouchers as $bv) {
            $this->assertTrue($bv->member_only);
            $this->assertNull($bv->member_level);
        }
    }

    public function test_profit_allocation_wallet_live_balance_blocking_isolation_and_owner_superadmin_permissions(): void
    {
        \Illuminate\Support\Facades\Storage::fake('public');

        $superAdmin = User::where('username', 'admin')->firstOrFail();
        $owner = User::where('username', 'owner')->firstOrFail();

        // Create a non-owner Admin user with reports.finance permission
        $adminRole = \App\Models\Role::where('slug', 'admin')->firstOrFail();
        $regularAdmin = User::create([
            'name' => 'Admin Biasa',
            'username' => 'admin_wallet_test',
            'email' => 'admin_wallet_test@example.com',
            'password' => bcrypt('password'),
            'role_id' => $adminRole->id,
            'status' => true,
        ]);

        // Generate Rp 1.000.000 gross profit (Selling 1.500.000 - COGS 500.000)
        $product = Product::firstOrFail();
        $product->update(['stock' => 20, 'selling_price' => 150000, 'cost_price' => 50000]);

        $this->actingAs($superAdmin)->postJson(route('pos.checkout'), [
            'items' => [[
                'product_id' => $product->id,
                'qty' => 10,
                'selling_price' => 150000,
                'subtotal' => 1500000,
                'discount' => 0,
            ]],
            'tax_percentage' => 0,
            'paid_amount' => 1500000,
            'payment_method' => 'transfer',
        ])->assertStatus(200);

        $walletService = app(\App\Services\ProfitWalletService::class);
        $initial = $walletService->getWalletsSummary();
        $this->assertEquals(1000000.0, $initial['summary']['gross_profit']);
        $sdmWallet = $initial['wallets']->firstWhere('key', 'sdm'); // 30% = Rp 300.000
        $this->assertEquals(300000.0, (float) $sdmWallet->allocated);
        $this->assertEquals(300000.0, (float) $sdmWallet->balance);

        // 1. Regular admin can view (read-only), but CANNOT create expense (403)
        $this->actingAs($regularAdmin)->get(route('profit-wallets.index'))
            ->assertStatus(200)
            ->assertSee('Dompet Alokasi Laba Kotor')
            ->assertSee('Lihat Saja')
            ->assertDontSee('id="walletExpenseModal"', false);

        $this->actingAs($regularAdmin)->post(route('profit-wallets.expenses.store'), [
            'allocation_key' => 'sdm',
            'amount' => '50000',
            'payment_method' => 'transfer',
            'description' => 'Harus ditolak 403',
        ])->assertStatus(403);

        // 2. Owner attempting to spend MORE than SDM balance (350k > 300k) is BLOCKED
        $this->actingAs($owner)->from(route('profit-wallets.index'))
            ->post(route('profit-wallets.expenses.store'), [
                'allocation_key' => 'sdm',
                'amount' => '350.000',
                'payment_method' => 'transfer',
                'description' => 'Melebihi saldo SDM',
            ])->assertRedirect(route('profit-wallets.index'))
              ->assertSessionHas('error');

        $this->assertEquals(0, \App\Models\ProfitAllocationExpense::count());

        // 3. Owner records valid Rp 120.000 expense from SDM with proof image
        $proofFile = \Illuminate\Http\UploadedFile::fake()->image('slip-gaji.png', 300, 300);
        $cashTxCountBefore = \App\Models\CashTransaction::count();

        $this->actingAs($owner)->post(route('profit-wallets.expenses.store'), [
            'allocation_key' => 'sdm',
            'amount' => '120.000',
            'payment_method' => 'transfer',
            'description' => 'Bonus tim bulan ini',
            'proof' => $proofFile,
        ])->assertRedirect(route('profit-wallets.index'))
          ->assertSessionHasNoErrors();

        $expense = \App\Models\ProfitAllocationExpense::latest('id')->firstOrFail();
        $this->assertEquals(120000.0, (float) $expense->amount);
        \Illuminate\Support\Facades\Storage::disk('public')->assertExists($expense->proof_path);

        // Verify proof endpoint works
        $this->actingAs($owner)->get(route('profit-wallets.expenses.proof', $expense->id))
            ->assertStatus(200);

        // 4. Isolation check: Profit & Loss gross_profit and CashTransaction count MUST remain unchanged
        $plAfter = app(\App\Services\ReportService::class)->getProfitLossReport(now()->startOfDay(), now()->endOfDay());
        $this->assertEquals(1000000.0, (float) $plAfter['gross_profit']);
        $this->assertEquals($cashTxCountBefore, \App\Models\CashTransaction::count());

        // Wallet balance updated to 300k - 120k = 180k
        $afterSpend = $walletService->getWalletsSummary();
        $this->assertEquals(180000.0, (float) $afterSpend['wallets']->firstWhere('key', 'sdm')->balance);

        // 5. Super Admin can edit expense within balance (120k -> 250k <= 300k) and export Excel
        $this->actingAs($superAdmin)->put(route('profit-wallets.expenses.update', $expense->id), [
            'allocation_key' => 'sdm',
            'amount' => '250000',
            'payment_method' => 'transfer',
            'description' => 'Bonus tim direvisi',
        ])->assertRedirect(route('profit-wallets.index'))
          ->assertSessionHasNoErrors();

        $this->assertEquals(50000.0, (float) $walletService->getWalletsSummary()['wallets']->firstWhere('key', 'sdm')->balance);

        $excelRes = $this->actingAs($owner)->get(route('profit-wallets.excel'));
        $excelRes->assertStatus(200);

        // 6. Regular admin cannot delete (403); Owner can delete & balance restores to 300k
        $this->actingAs($regularAdmin)->delete(route('profit-wallets.expenses.destroy', $expense->id))
            ->assertStatus(403);

        $this->actingAs($owner)->delete(route('profit-wallets.expenses.destroy', $expense->id))
            ->assertRedirect(route('profit-wallets.index'));

        $this->assertEquals(300000.0, (float) $walletService->getWalletsSummary()['wallets']->firstWhere('key', 'sdm')->balance);
    }

    public function test_cash_shift_overage_is_recorded_notified_on_dashboard_and_acknowledged(): void
    {
        $owner = User::where('username', 'owner')->firstOrFail();
        $kasir = User::where('username', 'kasir')->firstOrFail();

        // 1. Kasir opens shift with Rp 100.000
        $this->actingAs($kasir)->post(route('cash-shifts.open'), [
            'opening_cash' => '100000',
            'notes' => 'Shift Pagi Kasir',
        ]);
        $shift = $kasir->fresh()->currentOpenShift;
        $this->assertNotNull($shift);

        // Current shift screen has optional overage info section
        $this->actingAs($kasir)->get(route('cash-shifts.current'))
            ->assertStatus(200)
            ->assertSee('id="overageInfoSection"', false)
            ->assertSee('Penyebab Uang Lebih (Opsional)');

        // 2. Kasir closes shift with Rp 115.000 (+Rp 15.000 overage) with optional reason & note
        $this->actingAs($kasir)->post(route('cash-shifts.close'), [
            'cash_shift_id' => $shift->id,
            'closing_cash_actual' => '115.000',
            'notes' => 'Closing sore',
            'overage_reason' => 'Kembalian Tidak Diambil Pelanggan',
            'overage_notes' => 'Pelanggan buru-buru tidak ambil kembalian 15rb',
        ])->assertRedirect(route('cash-shifts.show', $shift->id));

        $shift->refresh();
        $this->assertEquals(15000.0, (float) $shift->difference);
        $this->assertEquals('Kembalian Tidak Diambil Pelanggan', $shift->overage_reason);
        $this->assertEquals('Pelanggan buru-buru tidak ambil kembalian 15rb', $shift->overage_notes);
        $this->assertNull($shift->overage_acknowledged_at);

        // 3. Dashboard notifies Owner, but NOT Kasir
        $this->actingAs($owner)->get(route('dashboard'))
            ->assertStatus(200)
            ->assertSee('Informasi Uang Lebih Tutup Shift Kasir')
            ->assertSee('+Rp 15.000')
            ->assertSee('Kembalian Tidak Diambil Pelanggan');

        $this->actingAs($kasir)->get(route('dashboard'))
            ->assertStatus(200)
            ->assertDontSee('Informasi Uang Lebih Tutup Shift Kasir');

        // 4. Shift list filter & audit detail + PDF display overage info
        $this->actingAs($owner)->get(route('cash-shifts.index', ['filter' => 'unacknowledged']))
            ->assertStatus(200)
            ->assertSee('+Rp 15.000')
            ->assertSee('Belum Diketahui');

        $this->actingAs($owner)->get(route('cash-shifts.show', $shift->id))
            ->assertStatus(200)
            ->assertSee('Informasi Kelebihan Uang Shift (+Rp 15.000)')
            ->assertSee('Tandai Sudah Diketahui');

        $this->actingAs($owner)->get(route('cash-shifts.pdf', $shift->id))
            ->assertStatus(200)
            ->assertHeader('content-type', 'application/pdf');

        // 5. Kasir cannot acknowledge (403); Owner acknowledges -> Dashboard alert clears
        $this->actingAs($kasir)->post(route('cash-shifts.acknowledge-overage', $shift->id))
            ->assertStatus(403);

        $this->actingAs($owner)->post(route('cash-shifts.acknowledge-overage', $shift->id))
            ->assertRedirect();

        $shift->refresh();
        $this->assertNotNull($shift->overage_acknowledged_at);
        $this->assertEquals($owner->id, $shift->overage_acknowledged_by);

        $this->actingAs($owner)->get(route('dashboard'))
            ->assertStatus(200)
            ->assertDontSee('Informasi Uang Lebih Tutup Shift Kasir');

        // 6. Overage reason/notes are strictly optional when closing a second shift with overage
        $this->actingAs($kasir)->post(route('cash-shifts.open'), ['opening_cash' => '50000']);
        $shift2 = $kasir->fresh()->currentOpenShift;
        $this->actingAs($kasir)->post(route('cash-shifts.close'), [
            'cash_shift_id' => $shift2->id,
            'closing_cash_actual' => '55000',
        ])->assertRedirect(route('cash-shifts.show', $shift2->id))
          ->assertSessionHasNoErrors();

        $shift2->refresh();
        $this->assertEquals(5000.0, (float) $shift2->difference);
        $this->assertNull($shift2->overage_reason);

        // 7. Create an older overage shift from 2 months ago (different cashier) to test period/date range & cashier filters + Excel export
        $admin = User::where('username', 'admin')->firstOrFail();
        $twoMonthsAgo = now()->subMonths(2)->startOfDay()->addHours(15);
        \App\Models\CashShift::create([
            'branch_id' => $shift->branch_id,
            'user_id' => $admin->id,
            'opening_cash' => 100000,
            'closing_cash_system' => 100000,
            'closing_cash_actual' => 125000,
            'difference' => 25000,
            'opened_at' => $twoMonthsAgo->copy()->subHours(6),
            'closed_at' => $twoMonthsAgo,
            'status' => 'closed',
            'overage_reason' => 'Pembulatan / Tip Pelanggan',
            'overage_notes' => 'Uang lebih dua bulan lalu',
        ]);

        // Default period (this_month) includes shift (+15k) & shift2 (+5k) = +20k, excludes 2 months ago (+25k)
        $this->actingAs($owner)->get(route('cash-shifts.index', ['filter' => 'overage']))
            ->assertStatus(200)
            ->assertSee('+Rp 20.000')
            ->assertSee('Kembalian Tidak Diambil Pelanggan')
            ->assertDontSee('Uang lebih dua bulan lalu');

        // Custom date range covering 2 months ago shows ONLY the old shift (+25k)
        $this->actingAs($owner)->get(route('cash-shifts.index', [
            'period' => 'custom',
            'start_date' => $twoMonthsAgo->format('Y-m-d'),
            'end_date' => $twoMonthsAgo->format('Y-m-d'),
            'filter' => 'overage',
        ]))
            ->assertStatus(200)
            ->assertSee('+Rp 25.000')
            ->assertSee('Pembulatan / Tip Pelanggan')
            ->assertDontSee('Kembalian Tidak Diambil Pelanggan');

        // Cashier filter (period=all, user_id=admin) shows only admin's overage shift
        $this->actingAs($owner)->get(route('cash-shifts.index', [
            'period' => 'all',
            'user_id' => $admin->id,
            'filter' => 'overage',
        ]))
            ->assertStatus(200)
            ->assertSee('+Rp 25.000')
            ->assertDontSee('Kembalian Tidak Diambil Pelanggan');

        // Export Excel (.xlsx) respects active filters and contains overage details
        $excelRes = $this->actingAs($owner)->get(route('cash-shifts.excel', [
            'period' => 'this_month',
            'filter' => 'overage',
        ]));
        $excelRes->assertStatus(200);
        $this->assertStringContainsString('spreadsheetml.sheet', (string) $excelRes->headers->get('Content-Type'));
        $zip = new \ZipArchive();
        $this->assertTrue($zip->open($excelRes->getFile()->getPathname()) === true);
        $sheetXml = (string) $zip->getFromName('xl/worksheets/sheet1.xml');
        $zip->close();
        $this->assertStringContainsString('Kembalian Tidak Diambil Pelanggan', $sheetXml);
        $this->assertStringNotContainsString('Uang lebih dua bulan lalu', $sheetXml);

        // 8. Profit & Loss report (Web, PDF, Excel) displays Uang Lebih Shift Kasir right below LABA KOTOR
        $plToday = app(\App\Services\ReportService::class)->getProfitLossReport(now()->startOfMonth(), now()->endOfMonth());
        $this->assertEquals(20000.0, (float) $plToday['cash_overage']);
        $this->assertEquals(2, (int) $plToday['cash_overage_shifts_count']);

        $this->actingAs($owner)->get(route('reports.profit-loss', ['period' => 'this_month']))
            ->assertStatus(200)
            ->assertSeeInOrder(['LABA KOTOR (GROSS PROFIT)', 'UANG LEBIH SHIFT KASIR', '2 Shift', '+ Rp 20.000']);

        $this->actingAs($owner)->get(route('reports.profit-loss.pdf', ['period' => 'this_month']))
            ->assertStatus(200)
            ->assertHeader('content-type', 'application/pdf');

        $plExcelRes = $this->actingAs($owner)->get(route('reports.profit-loss.excel', ['period' => 'this_month']));
        $plExcelRes->assertStatus(200);
        $plZip = new \ZipArchive();
        $this->assertTrue($plZip->open($plExcelRes->getFile()->getPathname()) === true);
        $plSheet1 = (string) $plZip->getFromName('xl/worksheets/sheet1.xml');
        $plZip->close();
        $this->assertStringContainsString('Uang Lebih Shift Kasir', $plSheet1);
        $this->assertStringContainsString('20000', $plSheet1);
    }

    public function test_sales_history_whatsapp_pdf_invoice_button_and_signed_public_pdf_link(): void
    {
        $admin = User::where('username', 'admin')->firstOrFail();
        $customer = Customer::firstOrFail();
        $customer->update(['phone' => '0812-3456-7890']);

        $product = Product::firstOrFail();
        $product->update(['stock' => 20, 'selling_price' => 50000, 'cost_price' => 25000]);

        $res = $this->actingAs($admin)->postJson(route('pos.checkout'), [
            'items' => [[
                'product_id' => $product->id,
                'qty' => 2,
                'selling_price' => 50000,
                'subtotal' => 100000,
                'discount' => 0,
            ]],
            'customer_id' => $customer->id,
            'tax_percentage' => 0,
            'paid_amount' => 100000,
            'payment_method' => 'cash',
        ])->assertStatus(200);

        $sale = Sale::with(['customer', 'branch', 'returns'])->findOrFail($res->json('sale_id'));
        $waData = \App\Http\Controllers\SaleController::buildWhatsappInvoicePayload($sale);

        $this->assertEquals('6281234567890', $waData['phone']);
        $this->assertStringStartsWith('https://wa.me/6281234567890?text=', $waData['wa_url']);
        $this->assertStringContainsString($sale->invoice_number, $waData['message']);
        $this->assertStringContainsString($waData['pdf_url'], $waData['message']);

        // Sales history & detail pages render the WhatsApp action button & modal
        $this->actingAs($admin)->get(route('sales.index'))
            ->assertStatus(200)
            ->assertSee('openWhatsappInvoiceModal(this)', false)
            ->assertSee('id="waInvoiceModal"', false)
            ->assertSee('data-phone="6281234567890"', false);

        $this->actingAs($admin)->get(route('sales.show', $sale->id))
            ->assertStatus(200)
            ->assertSee('Kirim WA')
            ->assertSee('id="waInvoiceModal"', false);

        // Guest (customer tapping link in WhatsApp) can open the signed PDF without logging in
        auth()->logout();
        $this->get($waData['pdf_url'])
            ->assertStatus(200)
            ->assertHeader('content-type', 'application/pdf');

        // Unsigned / tampered URL is blocked (403)
        $this->get(route('sales.public-invoice-pdf', ['sale' => $sale->id]))
            ->assertStatus(403);

        // POS checkout JSON returns wa_phone, wa_url, and wa_message with item breakdown & signed PDF link
        $this->assertEquals('6281234567890', $res->json('wa_phone'));
        $this->assertStringStartsWith('https://wa.me/6281234567890?text=', (string) $res->json('wa_url'));
        $this->assertStringContainsString($sale->invoice_number, (string) $res->json('wa_message'));
        $this->assertStringContainsString($product->name, (string) $res->json('wa_message'));
        $this->assertStringContainsString('Invoice PDF:', (string) $res->json('wa_message'));

        // POS page modal renders the WhatsApp send button & phone input
        $this->actingAs($admin)->get(route('pos.index'))
            ->assertStatus(200)
            ->assertSee('id="btnSendReceiptWa"', false)
            ->assertSee('id="successWaPhoneInput"', false)
            ->assertSee('Kirim Struk ke WhatsApp (wa.me)');
    }

    public function test_dashboard_kpi_cards_link_to_detail_pages_respecting_permissions(): void
    {
        $admin = User::where('username', 'admin')->firstOrFail();
        $kasir = User::where('username', 'kasir')->firstOrFail();

        $params = [
            'period' => 'today',
            'start_date' => now()->format('Y-m-d'),
            'end_date' => now()->format('Y-m-d'),
        ];

        // Super Admin sees clickable links for all 8 KPI cards matching the active period
        $this->actingAs($admin)->get(route('dashboard', ['period' => 'today']))
            ->assertStatus(200)
            ->assertSee(route('reports.sales', $params))
            ->assertSee(route('reports.profit-loss', $params))
            ->assertSee(route('reports.purchases', $params))
            ->assertSee(route('stocks.index'))
            ->assertSee(route('customers.index'))
            ->assertSee(route('suppliers.index'))
            ->assertSee(route('reports.finance-cash-bank', $params))
            ->assertSee(route('reports.sales-by-product', $params));

        // Kasir only gets links for modules they are permitted to access
        $this->actingAs($kasir)->get(route('dashboard', ['period' => 'today']))
            ->assertStatus(200)
            ->assertSee(route('sales.index', ['start_date' => $params['start_date'], 'end_date' => $params['end_date']]))
            ->assertSee(route('customers.index'))
            ->assertDontSee(route('reports.profit-loss', $params))
            ->assertDontSee(route('reports.finance-cash-bank', $params))
            ->assertDontSee(route('suppliers.index'));
    }

    public function test_sales_by_turnover_date_click_modal_displays_customer_items_and_amounts(): void
    {
        $admin = User::where('username', 'admin')->firstOrFail();
        $product = Product::firstOrFail();
        $product->update(['stock' => 50, 'selling_price' => 45000, 'cost_price' => 25000]);

        $customer = Customer::create([
            'code' => 'CUST-OMSET-01',
            'name' => 'Budi Omset Detail',
            'phone' => '081299998888',
            'member_level' => 'gold',
            'status' => true,
        ]);

        // Checkout with registered customer
        $res1 = $this->actingAs($admin)->postJson(route('pos.checkout'), [
            'customer_id' => $customer->id,
            'items' => [[
                'product_id' => $product->id,
                'qty' => 2,
                'selling_price' => 45000,
                'subtotal' => 90000,
                'discount' => 0,
            ]],
            'tax_percentage' => 0,
            'paid_amount' => 100000,
            'payment_method' => 'cash',
        ])->assertStatus(200);

        $sale1 = Sale::findOrFail($res1->json('sale_id'));
        $dateKey = $sale1->transaction_date->format('Y-m-d');

        // Checkout walk-in (Pelanggan Umum) on the same date
        $res2 = $this->actingAs($admin)->postJson(route('pos.checkout'), [
            'items' => [[
                'product_id' => $product->id,
                'qty' => 1,
                'selling_price' => 45000,
                'subtotal' => 45000,
                'discount' => 0,
            ]],
            'tax_percentage' => 0,
            'paid_amount' => 45000,
            'payment_method' => 'qris',
        ])->assertStatus(200);

        $sale2 = Sale::findOrFail($res2->json('sale_id'));

        // Verify ReportService returns sales_by_date keyed by date
        $reportData = app(\App\Services\ReportService::class)->getSalesByTurnoverReport(
            now()->startOfDay(),
            now()->endOfDay()
        );
        $this->assertArrayHasKey('sales_by_date', $reportData);
        $this->assertTrue($reportData['sales_by_date']->has($dateKey));
        $this->assertCount(2, $reportData['sales_by_date'][$dateKey]);

        // Verify page renders clickable date button, modal, and JSON payload with customer, items, and nominal
        $response = $this->actingAs($admin)->get(route('reports.sales-by-turnover', [
            'period' => 'today',
            'start_date' => $dateKey,
            'end_date' => $dateKey,
        ]));

        $response->assertStatus(200)
            ->assertSee('openDailyTurnoverModal(this)', false)
            ->assertSee('id="dailyTurnoverModal"', false)
            ->assertSee('data-date="' . $dateKey . '"', false)
            ->assertSee('Budi Omset Detail')
            ->assertSee('Pelanggan Umum')
            ->assertSee($product->name)
            ->assertSee($sale1->invoice_number)
            ->assertSee($sale2->invoice_number)
            ->assertSee('90000')
            ->assertSee('45000');
    }

    public function test_sales_by_customer_name_click_modal_displays_sale_details(): void
    {
        $admin = User::where('username', 'admin')->firstOrFail();
        $product = Product::firstOrFail();
        $product->update(['stock' => 50, 'selling_price' => 30000, 'cost_price' => 15000]);

        $customer = Customer::create([
            'code' => 'CUST-DETAIL-01',
            'name' => 'Siti Detail Belanja',
            'phone' => '081377776666',
            'member_level' => 'reseller',
            'status' => true,
        ]);

        // 2 sales for registered customer + 1 walk-in sale
        $res1 = $this->actingAs($admin)->postJson(route('pos.checkout'), [
            'customer_id' => $customer->id,
            'items' => [[
                'product_id' => $product->id,
                'qty' => 2,
                'selling_price' => 30000,
                'subtotal' => 60000,
                'discount' => 0,
            ]],
            'tax_percentage' => 0,
            'paid_amount' => 60000,
            'payment_method' => 'cash',
        ])->assertStatus(200);

        $res2 = $this->actingAs($admin)->postJson(route('pos.checkout'), [
            'items' => [[
                'product_id' => $product->id,
                'qty' => 1,
                'selling_price' => 30000,
                'subtotal' => 30000,
                'discount' => 0,
            ]],
            'tax_percentage' => 0,
            'paid_amount' => 30000,
            'payment_method' => 'transfer',
        ])->assertStatus(200);

        $sale1 = Sale::findOrFail($res1->json('sale_id'));
        $sale2 = Sale::findOrFail($res2->json('sale_id'));
        $today = now()->format('Y-m-d');

        // Verify ReportService includes sales_by_customer keyed by customer_id and 'umum'
        $reportData = app(\App\Services\ReportService::class)->getSalesByCustomerReport(
            now()->startOfDay(),
            now()->endOfDay()
        );
        $this->assertArrayHasKey('sales_by_customer', $reportData);
        $this->assertTrue($reportData['sales_by_customer']->has((string) $customer->id));
        $this->assertTrue($reportData['sales_by_customer']->has('umum'));
        $this->assertCount(1, $reportData['sales_by_customer'][(string) $customer->id]);
        $this->assertCount(1, $reportData['sales_by_customer']['umum']);

        // Verify view renders clickable customer buttons, modal, and JSON payload with invoice/items/amounts
        $response = $this->actingAs($admin)->get(route('reports.sales-by-customer', [
            'period' => 'today',
            'start_date' => $today,
            'end_date' => $today,
        ]));

        $response->assertStatus(200)
            ->assertSee('openCustomerSalesModal(this)', false)
            ->assertSee('id="customerSalesModal"', false)
            ->assertSee('data-customer-key="' . $customer->id . '"', false)
            ->assertSee('data-customer-key="umum"', false)
            ->assertSee('Siti Detail Belanja')
            ->assertSee('Pelanggan Umum (Non-Member)')
            ->assertSee($sale1->invoice_number)
            ->assertSee($sale2->invoice_number)
            ->assertSee($product->name)
            ->assertSee('60000')
            ->assertSee('30000');
    }

    public function test_sales_by_cashier_name_click_modal_displays_sale_details(): void
    {
        $admin = User::where('username', 'admin')->firstOrFail();
        $kasir = User::where('username', 'kasir')->firstOrFail();
        $product = Product::firstOrFail();
        $product->update(['stock' => 50, 'selling_price' => 25000, 'cost_price' => 12000]);

        $customer = Customer::create([
            'code' => 'CUST-KASIR-01',
            'name' => 'Andi Pembeli Kasir',
            'phone' => '081455554444',
            'member_level' => 'regular',
            'status' => true,
        ]);

        // Sale handled by kasir
        $resKasir = $this->actingAs($kasir)->postJson(route('pos.checkout'), [
            'customer_id' => $customer->id,
            'items' => [[
                'product_id' => $product->id,
                'qty' => 2,
                'selling_price' => 25000,
                'subtotal' => 50000,
                'discount' => 0,
            ]],
            'tax_percentage' => 0,
            'paid_amount' => 50000,
            'payment_method' => 'cash',
        ])->assertStatus(200);

        // Sale handled by admin
        $resAdmin = $this->actingAs($admin)->postJson(route('pos.checkout'), [
            'items' => [[
                'product_id' => $product->id,
                'qty' => 1,
                'selling_price' => 25000,
                'subtotal' => 25000,
                'discount' => 0,
            ]],
            'tax_percentage' => 0,
            'paid_amount' => 25000,
            'payment_method' => 'qris',
        ])->assertStatus(200);

        $saleKasir = Sale::findOrFail($resKasir->json('sale_id'));
        $saleAdmin = Sale::findOrFail($resAdmin->json('sale_id'));
        $today = now()->format('Y-m-d');

        // Verify ReportService includes sales_by_cashier keyed by user_id
        $reportData = app(\App\Services\ReportService::class)->getSalesByCashierReport(
            now()->startOfDay(),
            now()->endOfDay()
        );
        $this->assertArrayHasKey('sales_by_cashier', $reportData);
        $this->assertTrue($reportData['sales_by_cashier']->has((string) $kasir->id));
        $this->assertTrue($reportData['sales_by_cashier']->has((string) $admin->id));
        $this->assertCount(1, $reportData['sales_by_cashier'][(string) $kasir->id]);
        $this->assertCount(1, $reportData['sales_by_cashier'][(string) $admin->id]);

        // Verify view renders clickable cashier buttons, modal, and JSON payload with customer/items/amounts
        $response = $this->actingAs($admin)->get(route('reports.sales-by-cashier', [
            'period' => 'today',
            'start_date' => $today,
            'end_date' => $today,
        ]));

        $response->assertStatus(200)
            ->assertSee('openCashierSalesModal(this)', false)
            ->assertSee('id="cashierSalesModal"', false)
            ->assertSee('data-cashier-id="' . $kasir->id . '"', false)
            ->assertSee('data-cashier-id="' . $admin->id . '"', false)
            ->assertSee($kasir->name)
            ->assertSee('Andi Pembeli Kasir')
            ->assertSee('Pelanggan Umum')
            ->assertSee($saleKasir->invoice_number)
            ->assertSee($saleAdmin->invoice_number)
            ->assertSee($product->name)
            ->assertSee('50000')
            ->assertSee('25000');
    }

    public function test_finance_cash_bank_payment_method_click_modal_displays_transaction_details(): void
    {
        $admin = User::where('username', 'admin')->firstOrFail();
        $product = Product::firstOrFail();
        $product->update(['stock' => 50, 'selling_price' => 40000, 'cost_price' => 20000]);

        $customer = Customer::create([
            'code' => 'CUST-FIN-01',
            'name' => 'Rina Pembayar Split',
            'phone' => '081511112222',
            'member_level' => 'regular',
            'status' => true,
        ]);

        // 1. Single cash sale (40k)
        $resCash = $this->actingAs($admin)->postJson(route('pos.checkout'), [
            'items' => [[
                'product_id' => $product->id,
                'qty' => 1,
                'selling_price' => 40000,
                'subtotal' => 40000,
                'discount' => 0,
            ]],
            'tax_percentage' => 0,
            'paid_amount' => 40000,
            'payment_method' => 'cash',
        ])->assertStatus(200);

        // 2. Split sale (25k cash + 55k qris = 80k)
        $resSplit = $this->actingAs($admin)->postJson(route('pos.checkout'), [
            'customer_id' => $customer->id,
            'items' => [[
                'product_id' => $product->id,
                'qty' => 2,
                'selling_price' => 40000,
                'subtotal' => 80000,
                'discount' => 0,
            ]],
            'tax_percentage' => 0,
            'paid_amount' => 80000,
            'payment_method' => 'split',
            'split_payments' => [
                ['method' => 'cash', 'amount' => 25000],
                ['method' => 'qris', 'amount' => 55000],
            ],
        ])->assertStatus(200);

        $saleCash = Sale::findOrFail($resCash->json('sale_id'));
        $saleSplit = Sale::findOrFail($resSplit->json('sale_id'));
        $today = now()->format('Y-m-d');

        // Verify ReportService returns transactions_by_method matching split breakdown
        $reportData = app(\App\Services\ReportService::class)->getCashAndBankFinanceReport(
            now()->startOfDay(),
            now()->endOfDay()
        );
        $this->assertArrayHasKey('transactions_by_method', $reportData);
        $this->assertCount(2, $reportData['transactions_by_method']['cash']);
        $this->assertCount(1, $reportData['transactions_by_method']['qris']);
        $this->assertEquals(65000.0, collect($reportData['transactions_by_method']['cash'])->sum('amount'));
        $this->assertEquals(55000.0, collect($reportData['transactions_by_method']['qris'])->sum('amount'));

        // Verify view renders clickable method button, modal, and JSON payload
        $response = $this->actingAs($admin)->get(route('reports.finance-cash-bank', [
            'period' => 'today',
            'start_date' => $today,
            'end_date' => $today,
        ]));

        $response->assertStatus(200)
            ->assertSee('openPaymentMethodModal(this)', false)
            ->assertSee('id="paymentMethodModal"', false)
            ->assertSee('data-method="cash"', false)
            ->assertSee('data-method="qris"', false)
            ->assertSee($saleCash->invoice_number)
            ->assertSee($saleSplit->invoice_number)
            ->assertSee('Rina Pembayar Split')
            ->assertSee('Pelanggan Umum')
            ->assertSee($product->name)
            ->assertSee('25000')
            ->assertSee('55000');
    }

    public function test_product_excel_template_download_and_import_xlsx_and_csv(): void
    {
        $admin = User::where('username', 'admin')->firstOrFail();
        $kasir = User::where('username', 'kasir')->firstOrFail();

        // 1. Permission check: kasir cannot download template or import products
        $this->actingAs($kasir)->get(route('products.import.template'))->assertStatus(403);
        $this->actingAs($kasir)->post(route('products.import'), [])->assertStatus(403);

        // 2. Products index displays Import Excel button & modal for admin
        $this->actingAs($admin)->get(route('products.index'))
            ->assertStatus(200)
            ->assertSee('Import Excel')
            ->assertSee('id="importProductsModal"', false)
            ->assertSee(route('products.import.template'));

        // 3. Download template .xlsx & verify it is a valid 2-sheet OpenXML workbook
        $tplResponse = $this->actingAs($admin)->get(route('products.import.template'));
        $tplResponse->assertStatus(200);
        $tplZip = new \ZipArchive();
        $this->assertTrue($tplZip->open($tplResponse->getFile()->getPathname()) === true);
        $sheet1Xml = (string) $tplZip->getFromName('xl/worksheets/sheet1.xml');
        $sheet2Xml = (string) $tplZip->getFromName('xl/worksheets/sheet2.xml');
        $tplZip->close();
        $this->assertStringContainsString('Nama Produk', $sheet1Xml);
        $this->assertStringContainsString('Harga Jual', $sheet1Xml);
        $this->assertStringContainsString('PETUNJUK PENGISIAN', $sheet2Xml);

        // 4. Build an .xlsx file to import (1 explicit SKU, 1 auto-SKU, 1 invalid row)
        $tmpXlsx = tempnam(sys_get_temp_dir(), 'imp_test_') . '.xlsx';
        $excelExporter = app(\App\Services\ExcelExportService::class);
        $excelExporter->buildXlsxFile($tmpXlsx, [[
            'name' => 'Produk Import',
            'title' => 'DATA PRODUK',
            'subtitle' => 'Uji Import',
            'headers' => ['SKU', 'Barcode', 'Nama Produk', 'Kategori', 'Satuan', 'Harga Beli (HPP)', 'Harga Jual', 'Stok', 'Stok Minimal', 'Tipe Diskon', 'Nilai Diskon', 'Status', 'Harga Reseller'],
            'rows' => [
                ['IMP-001', '8990001112223', 'Ikan Salmon Import', 'Kategori Baru Test', 'KilogramTest', 80000, 120000, 15, 3, 'nominal', 5000, 'Aktif', 110000],
                ['', '', 'Udang Kupas Auto SKU', 'Kategori Baru Test', 'KilogramTest', 50000, 75000, 8.5, 2, 'persen', 10, 'Aktif', ''],
                ['IMP-BAD', '', '', 'Kategori Baru Test', 'KilogramTest', 10000, 20000, 5, 1, 'nominal', 0, 'Aktif', ''],
            ],
        ]]);

        $uploadedXlsx = new \Illuminate\Http\UploadedFile(
            $tmpXlsx,
            'produk-import.xlsx',
            'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            null,
            true
        );

        $impRes = $this->actingAs($admin)->post(route('products.import'), [
            'file' => $uploadedXlsx,
            'duplicate_mode' => 'skip',
            'auto_create_master' => '1',
        ]);
        $impRes->assertRedirect(route('products.index'));
        $result = session('import_result');
        $this->assertNotNull($result);
        $this->assertEquals(2, $result['created']);
        $this->assertEquals(1, $result['failed']);
        $this->assertEquals(1, $result['created_categories']);
        $this->assertEquals(1, $result['created_units']);

        $salmon = Product::where('sku', 'IMP-001')->firstOrFail();
        $this->assertEquals('Ikan Salmon Import', $salmon->name);
        $this->assertEquals('8990001112223', $salmon->barcode);
        $this->assertEquals(80000.0, (float) $salmon->cost_price);
        $this->assertEquals(120000.0, (float) $salmon->selling_price);
        $this->assertEquals(15.0, (float) $salmon->stock);
        $this->assertEquals(5000.0, (float) $salmon->discount_value);
        $this->assertEquals('fixed', $salmon->discount_type);
        $this->assertEquals(110000.0, (float) ($salmon->member_prices['reseller'] ?? 0));
        $this->assertDatabaseHas('stock_movements', [
            'product_id' => $salmon->id,
            'type' => 'initial',
            'qty_in' => 15,
        ]);

        $autoProduct = Product::where('name', 'Udang Kupas Auto SKU')->firstOrFail();
        $this->assertStringStartsWith('PRD-', $autoProduct->sku);
        $this->assertEquals(8.5, (float) $autoProduct->stock);
        $this->assertEquals('percentage', $autoProduct->discount_type);
        $this->assertEquals(10.0, (float) $autoProduct->discount_value);

        // 5. Re-import same SKU in skip mode => skipped
        $uploadedSkip = new \Illuminate\Http\UploadedFile(
            $tmpXlsx,
            'produk-skip.xlsx',
            'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            null,
            true
        );
        $this->actingAs($admin)->post(route('products.import'), [
            'file' => $uploadedSkip,
            'duplicate_mode' => 'skip',
            'auto_create_master' => '1',
        ])->assertRedirect(route('products.index'));
        $this->assertEquals(1, session('import_result')['skipped']);

        // 6. Import CSV (UTF-8 BOM + semicolon) in update mode WITH stock adjustment
        $tmpCsv = tempnam(sys_get_temp_dir(), 'imp_csv_') . '.csv';
        $csvContent = "\xEF\xBB\xBFSKU;Nama Produk;Kategori;Satuan;Harga Beli (HPP);Harga Jual;Stok;Status\n"
            . "IMP-001;Ikan Salmon Premium;Kategori Baru Test;KilogramTest;Rp 85.000;Rp 135.000;20;Aktif\n";
        file_put_contents($tmpCsv, $csvContent);

        $uploadedCsv = new \Illuminate\Http\UploadedFile($tmpCsv, 'produk-update.csv', 'text/csv', null, true);
        $this->actingAs($admin)->post(route('products.import'), [
            'file' => $uploadedCsv,
            'duplicate_mode' => 'update',
            'auto_create_master' => '1',
            'update_stock_on_existing' => '1',
        ])->assertRedirect(route('products.index'));

        $this->assertEquals(1, session('import_result')['updated']);
        $salmon->refresh();
        $this->assertEquals('Ikan Salmon Premium', $salmon->name);
        $this->assertEquals(85000.0, (float) $salmon->cost_price);
        $this->assertEquals(135000.0, (float) $salmon->selling_price);
        $this->assertEquals(20.0, (float) $salmon->stock);
        $this->assertDatabaseHas('stock_movements', [
            'product_id' => $salmon->id,
            'type' => 'adjustment',
            'qty_in' => 5,
            'stock_after' => 20,
        ]);

        @unlink($tmpXlsx);
        @unlink($tmpCsv);
    }

    public function test_product_excel_import_skips_numbers_export_summary_sheet(): void
    {
        $admin = User::where('username', 'admin')->firstOrFail();

        // Simulate an Apple Numbers-exported .xlsx where sheet 1 is "Export Summary"
        // and sheet 2 is "Template Produk"
        $tmpXlsx = tempnam(sys_get_temp_dir(), 'imp_numbers_') . '.xlsx';
        $excelExporter = app(\App\Services\ExcelExportService::class);
        $excelExporter->buildXlsxFile($tmpXlsx, [
            [
                'name' => 'Export Summary',
                'headers' => ['Numbers Sheet Name', 'Numbers Table Name', 'Excel Worksheet Name'],
                'rows' => [
                    ['Template Produk', 'Table 1', 'Template Produk'],
                    ['Petunjuk & Referensi', 'Table 1', 'Petunjuk & Referensi'],
                ],
            ],
            [
                'name' => 'Template Produk',
                'title' => 'TEMPLATE IMPORT DATA PRODUK',
                'subtitle' => 'Hapus atau ubah 2 baris contoh di bawah sebelum mengunggah file ini',
                'headers' => ['SKU', 'Barcode', 'Nama Produk', 'Kategori', 'Satuan', 'Harga Beli (HPP)', 'Harga Jual', 'Stok', 'Stok Minimal', 'Tipe Diskon', 'Nilai Diskon', 'Status'],
                'rows' => [
                    ['PRD-IMP-002', '8991234567891', 'Contoh Produk C', 'Balakutak', 'btl', 10000, 15000, 25, 5, 'nominal', 0, 'Aktif'],
                    ['', '', 'Contoh Produk D (SKU Otomatis)', 'Balakutak', 'btl', 20000, 28000, 10, 3, 'persen', 5, 'Aktif'],
                ],
            ],
            [
                'name' => 'Petunjuk & Referensi',
                'headers' => ['Kolom', 'Sifat', 'Keterangan'],
                'rows' => [
                    ['Nama Produk', 'WAJIB', 'Nama produk'],
                ],
            ],
        ]);

        $uploaded = new \Illuminate\Http\UploadedFile(
            $tmpXlsx,
            'template-from-numbers.xlsx',
            'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            null,
            true
        );

        $this->actingAs($admin)->post(route('products.import'), [
            'file' => $uploaded,
            'duplicate_mode' => 'skip',
            'auto_create_master' => '1',
        ])->assertRedirect(route('products.index'));

        $result = session('import_result');
        $this->assertNotNull($result);
        $this->assertEquals(2, $result['created']);
        $this->assertEquals(0, $result['failed']);

        $this->assertDatabaseHas('products', [
            'sku' => 'PRD-IMP-002',
            'barcode' => '8991234567891',
            'name' => 'Contoh Produk C',
            'selling_price' => 15000,
            'stock' => 25,
        ]);
        $this->assertDatabaseHas('products', [
            'name' => 'Contoh Produk D (SKU Otomatis)',
            'selling_price' => 28000,
            'stock' => 10,
            'discount_type' => 'percentage',
            'discount_value' => 5,
        ]);

        @unlink($tmpXlsx);
    }

    public function test_all_five_report_detail_modals_export_excel_and_pdf(): void
    {
        $admin = User::where('username', 'admin')->firstOrFail();
        $kasir = User::where('username', 'kasir')->firstOrFail();
        $product = Product::firstOrFail();
        $product->update(['stock' => 100, 'selling_price' => 50000, 'cost_price' => 30000]);

        $customer = Customer::create([
            'code' => 'CUST-EXP-01',
            'name' => 'Dedi Export Modal',
            'phone' => '081612341234',
            'member_level' => 'reseller',
            'status' => true,
        ]);

        // 1. Split payment cash sale (25k cash + 75k qris = 100k)
        $resSale = $this->actingAs($admin)->postJson(route('pos.checkout'), [
            'customer_id' => $customer->id,
            'items' => [[
                'product_id' => $product->id,
                'qty' => 2,
                'selling_price' => 50000,
                'subtotal' => 100000,
                'discount' => 0,
            ]],
            'tax_percentage' => 0,
            'paid_amount' => 100000,
            'payment_method' => 'split',
            'split_payments' => [
                ['method' => 'cash', 'amount' => 25000],
                ['method' => 'qris', 'amount' => 75000],
            ],
        ])->assertStatus(200);
        $sale = Sale::findOrFail($resSale->json('sale_id'));

        // 2. Debt sale (100k) + repayment (40k) on today for daily repayments modal
        $resDebt = $this->actingAs($admin)->postJson(route('pos.checkout'), [
            'customer_id' => $customer->id,
            'items' => [[
                'product_id' => $product->id,
                'qty' => 2,
                'selling_price' => 50000,
                'subtotal' => 100000,
                'discount' => 0,
            ]],
            'tax_percentage' => 0,
            'paid_amount' => 0,
            'payment_method' => 'debt',
        ])->assertStatus(200);
        $debtSale = Sale::findOrFail($resDebt->json('sale_id'));

        $debtService = app(\App\Services\DebtService::class);
        $repayment = $debtService->payCustomerReceivable(
            customer: $customer,
            data: [
                'amount' => 40000,
                'payment_method' => 'transfer',
                'payment_date' => now()->format('Y-m-d H:i:s'),
                'notes' => 'Cicilan test export',
                'sale_id' => $debtSale->id,
            ],
            userId: $admin->id
        );

        $today = now()->format('Y-m-d');
        $range = ['period' => 'today', 'start_date' => $today, 'end_date' => $today];

        // Verify all 5 report pages compile & render the download buttons inside each modal
        $this->actingAs($admin)->get(route('reports.sales-by-turnover', $range))
            ->assertStatus(200)
            ->assertSee('id="btnExportTurnoverDetailExcel"', false)
            ->assertSee('id="btnExportTurnoverDetailPdf"', false);
        $this->actingAs($admin)->get(route('reports.sales-by-customer', $range))
            ->assertStatus(200)
            ->assertSee('id="btnExportCustomerDetailExcel"', false)
            ->assertSee('id="btnExportCustomerDetailPdf"', false);
        $this->actingAs($admin)->get(route('reports.sales-by-cashier', $range))
            ->assertStatus(200)
            ->assertSee('id="btnExportCashierDetailExcel"', false)
            ->assertSee('id="btnExportCashierDetailPdf"', false);
        $this->actingAs($admin)->get(route('reports.finance-cash-bank', $range))
            ->assertStatus(200)
            ->assertSee('id="btnExportPaymentMethodDetailExcel"', false)
            ->assertSee('id="btnExportPaymentMethodDetailPdf"', false);
        $this->actingAs($admin)->get(route('reports.income', $range))
            ->assertStatus(200)
            ->assertSee('id="btnExportDailyRepaymentsExcel"', false)
            ->assertSee('id="btnExportDailyRepaymentsPdf"', false);

        // Permission check for kasir
        $this->actingAs($kasir)->get(route('reports.sales-by-turnover.detail.export', ['date' => $today, 'format' => 'excel']))->assertStatus(403);
        $this->actingAs($kasir)->get(route('reports.sales-by-customer.detail.export', ['customer_key' => $customer->id, 'format' => 'excel']))->assertStatus(403);
        $this->actingAs($kasir)->get(route('reports.sales-by-cashier.detail.export', ['user_id' => $admin->id, 'format' => 'excel']))->assertStatus(403);
        $this->actingAs($kasir)->get(route('reports.finance-cash-bank.detail.export', ['payment_method' => 'cash', 'format' => 'excel']))->assertStatus(403);
        $this->actingAs($kasir)->get(route('reports.income.repayments.export', ['date' => $today, 'format' => 'excel']))->assertStatus(403);

        // Helper to assert valid .xlsx zip containing expected text
        $assertValidXlsx = function ($response, array $expectedStrings) {
            $response->assertStatus(200);
            $zip = new \ZipArchive();
            $this->assertTrue($zip->open($response->getFile()->getPathname()) === true);
            $sheet1 = (string) $zip->getFromName('xl/worksheets/sheet1.xml');
            $sheet2 = (string) $zip->getFromName('xl/worksheets/sheet2.xml');
            $zip->close();
            $combined = $sheet1 . "\n" . $sheet2;
            foreach ($expectedStrings as $needle) {
                $this->assertStringContainsString($needle, $combined);
            }
        };

        // 1. Omset detail (per tanggal)
        $assertValidXlsx(
            $this->actingAs($admin)->get(route('reports.sales-by-turnover.detail.export', ['date' => $today, 'format' => 'excel'])),
            [$sale->invoice_number, 'Dedi Export Modal', $product->name]
        );
        $this->actingAs($admin)->get(route('reports.sales-by-turnover.detail.export', ['date' => $today, 'format' => 'pdf']))
            ->assertStatus(200)
            ->assertHeader('content-type', 'application/pdf');

        // 2. Customer detail
        $assertValidXlsx(
            $this->actingAs($admin)->get(route('reports.sales-by-customer.detail.export', array_merge($range, ['customer_key' => $customer->id, 'format' => 'excel']))),
            [$sale->invoice_number, $debtSale->invoice_number, $product->name]
        );
        $this->actingAs($admin)->get(route('reports.sales-by-customer.detail.export', array_merge($range, ['customer_key' => $customer->id, 'format' => 'pdf'])))
            ->assertStatus(200)
            ->assertHeader('content-type', 'application/pdf');

        // 3. Cashier detail
        $assertValidXlsx(
            $this->actingAs($admin)->get(route('reports.sales-by-cashier.detail.export', array_merge($range, ['user_id' => $admin->id, 'format' => 'excel']))),
            [$sale->invoice_number, 'Dedi Export Modal', $product->name]
        );
        $this->actingAs($admin)->get(route('reports.sales-by-cashier.detail.export', array_merge($range, ['user_id' => $admin->id, 'format' => 'pdf'])))
            ->assertStatus(200)
            ->assertHeader('content-type', 'application/pdf');

        // 4. Finance Cash & Bank payment method detail (split payment)
        $assertValidXlsx(
            $this->actingAs($admin)->get(route('reports.finance-cash-bank.detail.export', array_merge($range, ['payment_method' => 'qris', 'format' => 'excel']))),
            [$sale->invoice_number, 'Split:', '75000']
        );
        $this->actingAs($admin)->get(route('reports.finance-cash-bank.detail.export', array_merge($range, ['payment_method' => 'qris', 'format' => 'pdf'])))
            ->assertStatus(200)
            ->assertHeader('content-type', 'application/pdf');

        // 5. Daily Income repayments detail
        $assertValidXlsx(
            $this->actingAs($admin)->get(route('reports.income.repayments.export', ['date' => $today, 'format' => 'excel'])),
            [$repayment->payment_number, 'Dedi Export Modal', 'Cicilan test export', '40000']
        );
        $this->actingAs($admin)->get(route('reports.income.repayments.export', ['date' => $today, 'format' => 'pdf']))
            ->assertStatus(200)
            ->assertHeader('content-type', 'application/pdf');
    }

    public function test_loyalty_points_settings_modes_history_debt_and_auto_return_deduction(): void
    {
        $admin = User::where('username', 'admin')->firstOrFail();
        $kasir = User::where('username', 'kasir')->firstOrFail();
        $product = Product::firstOrFail();
        $product->update(['stock' => 100, 'selling_price' => 25000, 'cost_price' => 10000]);

        $customer = Customer::create([
            'code' => 'CUST-LOY-01',
            'name' => 'Rudi Loyalitas',
            'phone' => '081788889999',
            'member_level' => 'regular',
            'points' => 0,
            'status' => true,
        ]);

        // 1. Permission check: kasir can view (read-only) settings tab if they have customers.manage/pos.access, but CANNOT update rules (403)
        $this->actingAs($kasir)->get(route('loyalty-points.index', ['tab' => 'settings']))
            ->assertStatus(200)
            ->assertSee('Lihat Saja');
        $this->actingAs($kasir)->post(route('loyalty-points.update'), [
            'mode' => 'qty',
            'amount_basis' => 'grand_total',
            'amount_step' => '10000',
            'amount_points' => '1',
            'qty_step' => '1',
            'qty_points' => '1',
        ])->assertStatus(403);

        // 2. Settings page & clickable badge on customers index
        $this->actingAs($admin)->get(route('loyalty-points.index'))
            ->assertStatus(200)
            ->assertSee('Pengaturan Poin')
            ->assertSee('Jumlah Qty Barang');

        $this->actingAs($admin)->get(route('customers.index'))
            ->assertStatus(200)
            ->assertSee(route('loyalty-points.index', ['tab' => 'history', 'customer_id' => $customer->id]));

        // 3. Configure Qty mode: every 2 qty = 3 points, enabled=1
        $this->actingAs($admin)->post(route('loyalty-points.update'), [
            'enabled' => '1',
            'mode' => 'qty',
            'amount_basis' => 'grand_total',
            'amount_step' => '10000',
            'amount_points' => '1',
            'qty_step' => '2',
            'qty_points' => '3',
            'min_purchase' => '0',
        ])->assertRedirect(route('loyalty-points.index', ['tab' => 'settings']));

        // Debt (kasbon/hutang) sale with qty 5 -> floor(5/2) * 3 = 6 points!
        $resDebt = $this->actingAs($admin)->postJson(route('pos.checkout'), [
            'customer_id' => $customer->id,
            'items' => [[
                'product_id' => $product->id,
                'qty' => 5,
                'selling_price' => 25000,
                'subtotal' => 125000,
                'discount' => 0,
            ]],
            'tax_percentage' => 0,
            'paid_amount' => 0,
            'payment_method' => 'debt',
        ])->assertStatus(200);
        $debtSale = Sale::findOrFail($resDebt->json('sale_id'));

        $customer->refresh();
        $this->assertEquals(6, $customer->points);
        $this->assertDatabaseHas('customer_point_histories', [
            'customer_id' => $customer->id,
            'sale_id' => $debtSale->id,
            'type' => 'earned',
            'points' => 6,
            'balance_before' => 0,
            'balance_after' => 6,
            'basis_mode' => 'qty',
        ]);

        // 4. Configure Combined mode: Rp 20.000 => 1 point + 2 qty => 2 points
        $this->actingAs($admin)->post(route('loyalty-points.update'), [
            'enabled' => '1',
            'mode' => 'combined',
            'amount_basis' => 'grand_total',
            'amount_step' => '20000',
            'amount_points' => '1',
            'qty_step' => '2',
            'qty_points' => '2',
            'min_purchase' => '0',
        ])->assertRedirect(route('loyalty-points.index', ['tab' => 'settings']));

        // Cash sale: 4 qty * 25.000 = 100.000 -> amount: floor(100k/20k)*1 = 5; qty: floor(4/2)*2 = 4 -> +9 points (total 15)
        $resCash = $this->actingAs($admin)->postJson(route('pos.checkout'), [
            'customer_id' => $customer->id,
            'items' => [[
                'product_id' => $product->id,
                'qty' => 4,
                'selling_price' => 25000,
                'subtotal' => 100000,
                'discount' => 0,
            ]],
            'tax_percentage' => 0,
            'paid_amount' => 100000,
            'payment_method' => 'cash',
        ])->assertStatus(200);
        $cashSale = Sale::findOrFail($resCash->json('sale_id'));

        $customer->refresh();
        $this->assertEquals(15, $customer->points);

        // 5. Partial return on the earlier debt sale (qty 2 out of 5 returned -> remaining ratio 3/5 = 0.6 -> eligible floor(6*0.6)=3 -> deduct 3 points!)
        // Notice: even though settings were changed to 'combined', deduction uses the original 'qty' history!
        $returnService = app(\App\Services\ReturnService::class);
        $saleReturn1 = $returnService->processSaleReturn([
            'sale_id' => $debtSale->id,
            'refund_method' => 'credit',
            'notes' => 'Retur sebagian 2 qty',
            'items' => [[
                'product_id' => $product->id,
                'qty' => 2,
                'item_condition' => 'resellable',
                'reason' => 'Berubah pikiran',
            ]],
        ], $admin->id);

        $customer->refresh();
        $this->assertEquals(12, $customer->points);
        $this->assertDatabaseHas('customer_point_histories', [
            'customer_id' => $customer->id,
            'sale_id' => $debtSale->id,
            'sale_return_id' => $saleReturn1->id,
            'type' => 'returned',
            'points' => -3,
            'balance_before' => 15,
            'balance_after' => 12,
        ]);

        // 6. Full remaining return on debt sale (3 qty left -> deduct remaining 3 points -> balance 9)
        $returnService->processSaleReturn([
            'sale_id' => $debtSale->id,
            'refund_method' => 'credit',
            'notes' => 'Retur sisa 3 qty',
            'items' => [[
                'product_id' => $product->id,
                'qty' => 3,
                'item_condition' => 'resellable',
                'reason' => 'Retur penuh sisa',
            ]],
        ], $admin->id);

        $customer->refresh();
        $this->assertEquals(9, $customer->points);

        // 7. History tab renders all earned & returned entries
        $this->actingAs($admin)->get(route('loyalty-points.index', [
            'tab' => 'history',
            'customer_id' => $customer->id,
        ]))
            ->assertStatus(200)
            ->assertSee('Rudi Loyalitas')
            ->assertSee($debtSale->invoice_number)
            ->assertSee($cashSale->invoice_number)
            ->assertSee($saleReturn1->return_number)
            ->assertSee('Kasbon/Hutang');

        // 8. Disabling loyalty points stops awarding points on new sales
        $this->actingAs($admin)->post(route('loyalty-points.update'), [
            'mode' => 'amount',
            'amount_basis' => 'grand_total',
            'amount_step' => '10000',
            'amount_points' => '1',
            'qty_step' => '1',
            'qty_points' => '1',
            'min_purchase' => '0',
        ])->assertRedirect(route('loyalty-points.index', ['tab' => 'settings']));

        $this->actingAs($admin)->postJson(route('pos.checkout'), [
            'customer_id' => $customer->id,
            'items' => [[
                'product_id' => $product->id,
                'qty' => 1,
                'selling_price' => 25000,
                'subtotal' => 25000,
                'discount' => 0,
            ]],
            'tax_percentage' => 0,
            'paid_amount' => 25000,
            'payment_method' => 'cash',
        ])->assertStatus(200);

        $customer->refresh();
        $this->assertEquals(9, $customer->points);
    }

    public function test_point_reward_redemption_stock_deduction_receipt_and_single_bulk_reset(): void
    {
        $admin = User::where('username', 'admin')->firstOrFail();
        $kasir = User::where('username', 'kasir')->firstOrFail();
        $product = Product::firstOrFail();
        $product->update(['stock' => 20, 'selling_price' => 30000, 'cost_price' => 15000]);

        $custReseller = Customer::create([
            'code' => 'CUST-RDM-01',
            'name' => 'Ayu Penukar Poin',
            'phone' => '081800001111',
            'member_level' => 'reseller',
            'points' => 100,
            'status' => true,
        ]);
        $custRegular = Customer::create([
            'code' => 'CUST-RDM-02',
            'name' => 'Bima Regular Poin',
            'phone' => '081800002222',
            'member_level' => 'regular',
            'points' => 45,
            'status' => true,
        ]);

        // 1. Kasir CANNOT create/edit/delete rewards or reset points (403)
        $this->actingAs($kasir)->post(route('loyalty-points.rewards.store'), [
            'name' => 'Reward Ilegal',
            'points_required' => 10,
        ])->assertStatus(403);
        $this->actingAs($kasir)->post(route('loyalty-points.reset-customer', $custReseller->id), [
            'reason' => 'Coba reset',
        ])->assertStatus(403);
        $this->actingAs($kasir)->post(route('loyalty-points.reset-bulk'), [
            'reason' => 'Coba reset massal',
            'confirm_reset' => 'RESET',
        ])->assertStatus(403);

        // 2. Admin creates a product-linked reward (20 pts = 2 qty product, quota 3)
        $this->actingAs($admin)->post(route('loyalty-points.rewards.store'), [
            'name' => 'Gratis 2 Pcs Produk',
            'points_required' => 20,
            'product_id' => $product->id,
            'product_qty' => 2,
            'quota_remaining' => 3,
            'description' => 'Potong stok otomatis',
            'is_active' => '1',
        ])->assertRedirect(route('loyalty-points.index', ['tab' => 'rewards']));

        $reward = \App\Models\PointReward::where('name', 'Gratis 2 Pcs Produk')->firstOrFail();

        // 3. Kasir CAN view rewards catalog & redeem reward (qty 2 => 40 pts, 4 product stock, quota 1 left)
        $this->actingAs($kasir)->get(route('loyalty-points.index'))
            ->assertStatus(200)
            ->assertSee('Gratis 2 Pcs Produk');

        $redeemRes = $this->actingAs($kasir)->from(route('customers.index'))
            ->post(route('loyalty-points.redeem'), [
                'customer_id' => $custReseller->id,
                'point_reward_id' => $reward->id,
                'quantity' => 2,
                'notes' => 'Diambil di kasir',
            ]);
        $redeemRes->assertRedirect(route('customers.index'));
        $receiptUrl = session('last_redemption_receipt_url');
        $this->assertNotEmpty($receiptUrl);

        $custReseller->refresh();
        $product->refresh();
        $reward->refresh();
        $this->assertEquals(60, $custReseller->points);
        $this->assertEquals(16.0, (float) $product->stock);
        $this->assertEquals(1, $reward->quota_remaining);

        $redemption = \App\Models\PointRedemption::where('customer_id', $custReseller->id)->firstOrFail();
        $this->assertEquals(40, $redemption->points_used);
        $this->assertEquals(4.0, (float) $redemption->product_qty);
        $this->assertDatabaseHas('customer_point_histories', [
            'customer_id' => $custReseller->id,
            'point_redemption_id' => $redemption->id,
            'type' => 'redeemed',
            'points' => -40,
            'balance_before' => 100,
            'balance_after' => 60,
        ]);
        $this->assertDatabaseHas('stock_movements', [
            'product_id' => $product->id,
            'reference_type' => \App\Models\PointRedemption::class,
            'reference_id' => $redemption->id,
            'qty_out' => 4,
        ]);

        // Printable receipt renders cleanly for kasir
        $this->actingAs($kasir)->get($receiptUrl)
            ->assertStatus(200)
            ->assertSee('BUKTI PENUKARAN POIN LOYALITAS')
            ->assertSee($redemption->redemption_number)
            ->assertSee('Ayu Penukar Poin')
            ->assertSee('Gratis 2 Pcs Produk');

        // 4. Attempting to redeem more than remaining quota (2 > 1) is blocked
        $this->actingAs($kasir)->from(route('customers.index'))
            ->post(route('loyalty-points.redeem'), [
                'customer_id' => $custReseller->id,
                'point_reward_id' => $reward->id,
                'quantity' => 2,
            ])->assertSessionHas('error');
        $this->assertEquals(60, $custReseller->fresh()->points);

        // 5. Customers page shows Redeem button for kasir, Reset button ONLY for admin
        $this->actingAs($kasir)->get(route('customers.index'))
            ->assertStatus(200)
            ->assertSee('openCustomerRedeemModal(this)', false)
            ->assertDontSee('openCustomerResetPointModal(this)', false);
        $this->actingAs($admin)->get(route('customers.index'))
            ->assertStatus(200)
            ->assertSee('openCustomerRedeemModal(this)', false)
            ->assertSee('openCustomerResetPointModal(this)', false);

        // 6. Admin resets single customer (Ayu: 60 -> 0)
        $this->actingAs($admin)->from(route('customers.index'))
            ->post(route('loyalty-points.reset-customer', $custReseller->id), [
                'reason' => 'Koreksi saldo akhir bulan',
            ])->assertRedirect(route('customers.index'));

        $this->assertEquals(0, $custReseller->fresh()->points);
        $this->assertDatabaseHas('customer_point_histories', [
            'customer_id' => $custReseller->id,
            'type' => 'reset',
            'points' => -60,
            'balance_before' => 60,
            'balance_after' => 0,
        ]);

        // 7. Admin bulk resets remaining regular customers (Bima: 45 -> 0)
        $this->actingAs($admin)->post(route('loyalty-points.reset-bulk'), [
            'member_level' => 'regular',
            'reason' => 'Reset tahunan level regular',
            'confirm_reset' => 'RESET',
        ])->assertRedirect(route('loyalty-points.index', ['tab' => 'history']));

        $this->assertEquals(0, $custRegular->fresh()->points);
        $this->assertDatabaseHas('customer_point_histories', [
            'customer_id' => $custRegular->id,
            'type' => 'reset',
            'points' => -45,
            'balance_before' => 45,
            'balance_after' => 0,
        ]);

        // 8. History tab displays redeemed & reset badges and KPIs cleanly
        $this->actingAs($admin)->get(route('loyalty-points.index', ['tab' => 'history']))
            ->assertStatus(200)
            ->assertSee('Penukaran')
            ->assertSee('Reset')
            ->assertSee($redemption->redemption_number);
    }

    public function test_customer_excel_export_template_and_import_xlsx_and_csv(): void
    {
        $admin = User::where('username', 'admin')->firstOrFail();

        // 1. Index page displays Export Excel, Import Excel & modal
        $this->actingAs($admin)->get(route('customers.index'))
            ->assertStatus(200)
            ->assertSee('Export Excel')
            ->assertSee('Import Excel')
            ->assertSee('id="importCustomersModal"', false)
            ->assertSee(route('customers.export.excel'))
            ->assertSee(route('customers.import.template'));

        // 2. Download template .xlsx (valid 2-sheet OpenXML workbook)
        $tplRes = $this->actingAs($admin)->get(route('customers.import.template'));
        $tplRes->assertStatus(200);
        $tplZip = new \ZipArchive();
        $this->assertTrue($tplZip->open($tplRes->getFile()->getPathname()) === true);
        $tplSheet1 = (string) $tplZip->getFromName('xl/worksheets/sheet1.xml');
        $tplSheet2 = (string) $tplZip->getFromName('xl/worksheets/sheet2.xml');
        $tplZip->close();
        $this->assertStringContainsString('Nama Pelanggan', $tplSheet1);
        $this->assertStringContainsString('Level Member', $tplSheet1);
        $this->assertStringContainsString('PETUNJUK PENGISIAN', $tplSheet2);

        // 3. Import .xlsx (simulating Apple Numbers prepending "Export Summary" sheet)
        $tmpXlsx = tempnam(sys_get_temp_dir(), 'cust_imp_') . '.xlsx';
        app(\App\Services\ExcelExportService::class)->buildXlsxFile($tmpXlsx, [
            [
                'name' => 'Export Summary',
                'headers' => ['Numbers Sheet Name', 'Excel Worksheet Name'],
                'rows' => [['Template Pelanggan', 'Template Pelanggan']],
            ],
            [
                'name' => 'Template Pelanggan',
                'title' => 'TEMPLATE IMPORT DATA PELANGGAN',
                'subtitle' => 'Uji Import',
                'headers' => ['Kode Pelanggan', 'Nama Pelanggan', 'No. WhatsApp / HP', 'Email', 'Alamat', 'Level Member', 'Poin Loyalitas', 'Status'],
                'rows' => [
                    ['CUST-IMP-01', 'Nadia Import Member', '81234560001', 'nadia@example.com', 'Jl. Melati 1', 'Reseller', 30, 'Aktif'],
                    ['', 'Eko Auto Kode', '08135550002', '', 'Jl. Mawar 2', 'DPR', 0, 'Aktif'],
                    ['', '', '08111111111', '', '', 'Regular', 0, 'Aktif'], // invalid: missing name
                    ['CUST-BADMAIL', 'Salah Email', '08122223333', 'bukan-email', '', 'Regular', 0, 'Aktif'],
                ],
            ],
        ]);

        $uploadedXlsx = new \Illuminate\Http\UploadedFile(
            $tmpXlsx,
            'pelanggan-numbers.xlsx',
            'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            null,
            true
        );

        $this->actingAs($admin)->post(route('customers.import'), [
            'file' => $uploadedXlsx,
            'duplicate_mode' => 'skip',
        ])->assertRedirect(route('customers.index'));

        $result = session('import_result');
        $this->assertNotNull($result);
        $this->assertEquals(2, $result['created']);
        $this->assertEquals(2, $result['failed']);

        $nadia = Customer::where('code', 'CUST-IMP-01')->firstOrFail();
        $this->assertEquals('Nadia Import Member', $nadia->name);
        $this->assertEquals('081234560001', $nadia->phone); // leading 0 restored!
        $this->assertEquals('reseller', $nadia->member_level);
        $this->assertEquals(30, $nadia->points);
        $this->assertDatabaseHas('customer_point_histories', [
            'customer_id' => $nadia->id,
            'type' => 'adjustment',
            'points' => 30,
            'balance_after' => 30,
        ]);

        $eko = Customer::where('name', 'Eko Auto Kode')->firstOrFail();
        $this->assertEquals('dapur', $eko->member_level);
        $this->assertStringStartsWith('DPR-', $eko->code);

        // 4. Re-import in skip mode skips existing code & phone
        $uploadedSkip = new \Illuminate\Http\UploadedFile($tmpXlsx, 'skip.xlsx', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', null, true);
        $this->actingAs($admin)->post(route('customers.import'), [
            'file' => $uploadedSkip,
            'duplicate_mode' => 'skip',
        ])->assertRedirect(route('customers.index'));
        $this->assertEquals(2, session('import_result')['skipped']);

        // 5. Import CSV (BOM + semicolon) in update mode WITH points adjustment
        $tmpCsv = tempnam(sys_get_temp_dir(), 'cust_csv_') . '.csv';
        $csvContent = "\xEF\xBB\xBFKode Pelanggan;Nama Pelanggan;No. WhatsApp / HP;Level Member;Poin Loyalitas;Status\n"
            . "CUST-IMP-01;Nadia Reseller VIP;081234560001;Dapur;75;Aktif\n";
        file_put_contents($tmpCsv, $csvContent);

        $uploadedCsv = new \Illuminate\Http\UploadedFile($tmpCsv, 'update.csv', 'text/csv', null, true);
        $this->actingAs($admin)->post(route('customers.import'), [
            'file' => $uploadedCsv,
            'duplicate_mode' => 'update',
            'update_points_on_existing' => '1',
        ])->assertRedirect(route('customers.index'));

        $this->assertEquals(1, session('import_result')['updated']);
        $nadia->refresh();
        $this->assertEquals('Nadia Reseller VIP', $nadia->name);
        $this->assertEquals('dapur', $nadia->member_level);
        $this->assertEquals(75, $nadia->points);
        $this->assertDatabaseHas('customer_point_histories', [
            'customer_id' => $nadia->id,
            'type' => 'adjustment',
            'points' => 45,
            'balance_before' => 30,
            'balance_after' => 75,
        ]);

        // 6. Export Excel with level filter returns valid .xlsx containing Nadia (dapur) & excluding unrelated
        $expRes = $this->actingAs($admin)->get(route('customers.export.excel', ['member_level' => 'dapur']));
        $expRes->assertStatus(200);
        $expZip = new \ZipArchive();
        $this->assertTrue($expZip->open($expRes->getFile()->getPathname()) === true);
        $expSheet = (string) $expZip->getFromName('xl/worksheets/sheet1.xml');
        $expZip->close();
        $this->assertStringContainsString('Nadia Reseller VIP', $expSheet);
        $this->assertStringContainsString('Eko Auto Kode', $expSheet);

        @unlink($tmpXlsx);
        @unlink($tmpCsv);
    }

    public function test_grill_rental_package_isolation_cash_shift_deposit_return_invoice_and_pl(): void
    {
        $admin = User::where('username', 'admin')->firstOrFail();
        $kasir = User::where('username', 'kasir')->firstOrFail();
        $product = Product::firstOrFail();
        $product->update(['stock' => 20, 'selling_price' => 50000, 'cost_price' => 30000]);

        // 1. Kasir CANNOT manage items/packages or view rental report (403)
        $this->actingAs($kasir)->get(route('rental-items.index'))->assertStatus(403);
        $this->actingAs($kasir)->get(route('rental-packages.index'))->assertStatus(403);
        $this->actingAs($kasir)->get(route('rentals.report'))->assertStatus(403);

        // 2. Admin creates Grill Equipment & Package 250K (100k Bahan + 100k Sewa + 50k Jasa)
        $this->actingAs($admin)->post(route('rental-items.store'), [
            'code' => 'ALT-GRL-01',
            'name' => 'Grill Pan Set',
            'category' => 'Grill',
            'total_qty' => 3,
            'daily_rate' => 50000,
            'replacement_fee' => 250000,
            'is_active' => '1',
        ])->assertRedirect(route('rental-items.index'));

        $item = \App\Models\RentalItem::where('code', 'ALT-GRL-01')->firstOrFail();

        $this->actingAs($admin)->post(route('rental-packages.store'), [
            'code' => 'PKT-GRL-250',
            'name' => 'Paket Grill 250K',
            'rental_fee' => 100000,
            'service_fee' => 50000,
            'default_deposit' => 50000,
            'is_active' => '1',
            'items' => [
                ['rental_item_id' => $item->id, 'qty' => 1],
            ],
            'materials' => [
                ['product_id' => $product->id, 'qty' => 2, 'subtotal' => 100000],
            ],
        ])->assertRedirect(route('rental-packages.index'));

        $package = \App\Models\RentalPackage::where('code', 'PKT-GRL-250')->firstOrFail();
        $this->assertEquals(100000.0, (float) $package->material_total);
        $this->assertEquals(250000.0, (float) $package->total_price);

        // Open a CashShift for Kasir
        $shift = \App\Models\CashShift::create([
            'branch_id' => $kasir->branch_id,
            'user_id' => $kasir->id,
            'opened_at' => now(),
            'opening_cash' => 100000,
            'status' => 'open',
        ]);

        // 3. Kasir creates Rental using Package 250K (paid cash 250k + deposit 50k)
        $res = $this->actingAs($kasir)->post(route('rentals.store'), [
            'type' => 'package',
            'rental_package_id' => $package->id,
            'customer_name' => 'Raka Penyewa Grill',
            'customer_phone' => '081900009999',
            'rental_date' => now()->format('Y-m-d\TH:i'),
            'due_date' => now()->addDay()->format('Y-m-d\TH:i'),
            'duration_days' => 1,
            'deposit_amount' => 50000,
            'payment_method' => 'cash',
        ]);
        $rental = \App\Models\Rental::where('customer_name', 'Raka Penyewa Grill')->firstOrFail();
        $res->assertRedirect(route('rentals.show', $rental->id));

        // Verify exact separation:
        // - Sale created ONLY for 100k Bahan (COGS 60k, Gross Profit 40k)
        $this->assertNotNull($rental->sale_id);
        $sale = Sale::findOrFail($rental->sale_id);
        $this->assertEquals(100000.0, (float) $sale->grand_total);
        $this->assertEquals(18.0, (float) $product->fresh()->stock);

        // - Equipment stock shifted available 3->2, rented 0->1
        $item->refresh();
        $this->assertEquals(2, $item->available_qty);
        $this->assertEquals(1, $item->rented_qty);

        // - Cash drawer transactions recorded in open shift (no double counting)
        $this->assertDatabaseHas('cash_transactions', [
            'cash_shift_id' => $shift->id,
            'category' => 'rental',
            'type' => 'in',
            'amount' => 250000,
        ]);
        $this->assertDatabaseHas('cash_transactions', [
            'cash_shift_id' => $shift->id,
            'category' => 'rental_deposit',
            'type' => 'in',
            'amount' => 50000,
        ]);

        // - Customer Invoice shows 1 combined invoice with Bahan + Sewa Alat names ONLY (NO Jasa Pelayanan, NO per-item prices)
        $this->actingAs($kasir)->get(route('rentals.receipt', $rental->id))
            ->assertStatus(200)
            ->assertSee('INVOICE PENYEWAAN GRILL')
            ->assertSee($product->name)
            ->assertSee('Sewa Grill Pan Set')
            ->assertSee('Rp 250.000')
            ->assertDontSee('Jasa Pelayanan')
            ->assertDontSee('Rp 100.000');

        // 4. Process Return with late_fee 20k + extra_payment 20k + return deposit 50k
        $line = $rental->equipmentLines()->firstOrFail();
        $this->actingAs($kasir)->post(route('rentals.return', $rental->id), [
            'lines' => [
                $line->id => ['good_qty' => 1, 'damaged_qty' => 0, 'lost_qty' => 0, 'condition_notes' => 'Bersih'],
            ],
            'late_fee' => 20000,
            'damage_fee' => 0,
            'extra_payment' => 20000,
            'deposit_action' => 'return',
            'payment_method' => 'cash',
        ])->assertRedirect(route('rentals.show', $rental->id));

        $item->refresh();
        $this->assertEquals(3, $item->available_qty);
        $this->assertEquals(0, $item->rented_qty);
        $this->assertDatabaseHas('cash_transactions', [
            'cash_shift_id' => $shift->id,
            'category' => 'rental_deposit_refund',
            'type' => 'out',
            'amount' => 50000,
        ]);
        $this->assertDatabaseHas('cash_transactions', [
            'cash_shift_id' => $shift->id,
            'category' => 'rental_settlement',
            'type' => 'in',
            'amount' => 20000,
        ]);

        // 5. Verify P&L report isolates Bahan (100k revenue, 60k COGS, 40k gross profit) & shows rental info separately!
        $pl = app(\App\Services\ReportService::class)->getProfitLossReport(now()->startOfDay(), now()->endOfDay());
        $this->assertEquals(100000.0, $pl['total_revenue']);
        $this->assertEquals(60000.0, $pl['total_cogs']);
        $this->assertEquals(40000.0, $pl['gross_profit']);
        $this->assertEquals(100000.0, $pl['rental_equipment_income']);
        $this->assertEquals(50000.0, $pl['rental_service_income']);
        $this->assertEquals(20000.0, $pl['rental_penalty_income']);
        $this->assertEquals(170000.0, $pl['rental_total_non_sales']);

        // By default grill rental UI is hidden behind config('features.grill_rental') = false
        $this->actingAs($admin)->get(route('reports.profit-loss', ['period' => 'today']))
            ->assertStatus(200)
            ->assertDontSee('Penyewaan Grill')
            ->assertDontSee('PENDAPATAN SEWA ALAT GRILL');

        // When enabled via feature flag, P&L displays the separate rental info row
        config(['features.grill_rental' => true]);
        $this->actingAs($admin)->get(route('reports.profit-loss', ['period' => 'today']))
            ->assertStatus(200)
            ->assertSee('Penyewaan Grill')
            ->assertSee('PENDAPATAN SEWA ALAT GRILL')
            ->assertSee('Rp 170.000');

        // 6. Rental report & Excel/PDF exports return 200
        $this->actingAs($admin)->get(route('rentals.report', ['period' => 'today']))
            ->assertStatus(200)
            ->assertSee('Raka Penyewa Grill');
        $this->actingAs($admin)->get(route('rentals.report.excel', ['period' => 'today']))
            ->assertStatus(200);
        $this->actingAs($admin)->get(route('rentals.report.pdf', ['period' => 'today']))
            ->assertStatus(200)
            ->assertHeader('content-type', 'application/pdf');
    }

    public function test_product_edit_stock_is_editable_and_logs_adjustment_movement(): void
    {
        $admin = User::where('username', 'admin')->firstOrFail();
        $product = Product::firstOrFail();
        $product->update(['stock' => 10]);

        // Edit page renders editable stock input
        $this->actingAs($admin)->get(route('products.edit', $product->id))
            ->assertStatus(200)
            ->assertSee('name="stock"', false)
            ->assertDontSee('Stok Saat Ini (Hanya Lihat)');

        // Update stock to decimal 15.5 -> updates product & records stock_movement adjustment (+5.5)
        $this->actingAs($admin)->put(route('products.update', $product->id), [
            'category_id' => $product->category_id,
            'unit_id' => $product->unit_id,
            'sku' => $product->sku,
            'barcode' => $product->barcode,
            'name' => $product->name,
            'cost_price' => (float) $product->cost_price,
            'selling_price' => (float) $product->selling_price,
            'stock' => '15.5',
            'min_stock' => (int) $product->min_stock,
            'status' => '1',
        ])->assertRedirect(route('products.index'));

        $this->assertEquals(15.5, (float) $product->fresh()->stock);
        $this->assertDatabaseHas('stock_movements', [
            'product_id' => $product->id,
            'type' => 'adjustment',
            'qty_in' => 5.5,
            'stock_before' => 10,
            'stock_after' => 15.5,
        ]);

        // Updating without changing stock does NOT create another movement
        $countBefore = \App\Models\StockMovement::where('product_id', $product->id)->count();
        $this->actingAs($admin)->put(route('products.update', $product->id), [
            'category_id' => $product->category_id,
            'unit_id' => $product->unit_id,
            'sku' => $product->sku,
            'barcode' => $product->barcode,
            'name' => $product->name . ' Updated',
            'cost_price' => (float) $product->cost_price,
            'selling_price' => (float) $product->selling_price,
            'stock' => '15.5',
            'min_stock' => (int) $product->min_stock,
            'status' => '1',
        ])->assertRedirect(route('products.index'));
        $this->assertEquals($countBefore, \App\Models\StockMovement::where('product_id', $product->id)->count());
    }
}










