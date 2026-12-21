@extends('layouts.app')

@section('title', 'Dashboard')

@section('content')
<div class="container-fluid px-0">
    <!-- Header Title & Filter Periode -->
    <div class="d-flex flex-column flex-md-row justify-content-between align-items-md-center gap-3 mb-4">
        <div>
            <h4 class="fw-bold mb-1">Dashboard Analitik</h4>
            <p class="text-muted small mb-0">Ringkasan performa penjualan, perputaran kas, dan persediaan stok</p>
        </div>

        <!-- Filter Periode Form -->
        <form method="GET" action="{{ route('dashboard') }}" class="d-flex flex-wrap align-items-center gap-2">
            <div class="btn-group shadow-sm" role="group" aria-label="Filter Periode">
                <a href="{{ route('dashboard', ['period' => 'today']) }}" class="btn btn-sm {{ $period === 'today' ? 'btn-primary' : 'btn-light' }}">Hari Ini</a>
                <a href="{{ route('dashboard', ['period' => 'yesterday']) }}" class="btn btn-sm {{ $period === 'yesterday' ? 'btn-primary' : 'btn-light' }}">Kemarin</a>
                <a href="{{ route('dashboard', ['period' => 'this_week']) }}" class="btn btn-sm {{ $period === 'this_week' ? 'btn-primary' : 'btn-light' }}">Minggu Ini</a>
                <a href="{{ route('dashboard', ['period' => 'this_month']) }}" class="btn btn-sm {{ $period === 'this_month' ? 'btn-primary' : 'btn-light' }}">Bulan Ini</a>
                <a href="{{ route('dashboard', ['period' => 'this_year']) }}" class="btn btn-sm {{ $period === 'this_year' ? 'btn-primary' : 'btn-light' }}">Tahun Ini</a>
            </div>

            <!-- Custom Date Trigger -->
            <button class="btn btn-sm btn-outline-secondary dropdown-toggle shadow-sm rounded-3" type="button" data-bs-toggle="collapse" data-bs-target="#customDateCollapse" aria-expanded="false">
                <i class="bi bi-calendar3"></i> Kustom Tanggal
            </button>
        </form>
    </div>

    <!-- Collapsible Custom Date Form -->
    <div class="collapse mb-4 {{ $period === 'custom' ? 'show' : '' }}" id="customDateCollapse">
        <div class="card card-custom p-3 bg-white">
            <form method="GET" action="{{ route('dashboard') }}" class="row g-2 align-items-end">
                <input type="hidden" name="period" value="custom">
                <div class="col-md-4">
                    <label class="form-label small text-muted">Tanggal Mulai</label>
                    <input type="date" name="start_date" class="form-control form-control-sm" value="{{ request('start_date', $startDate->format('Y-m-d')) }}">
                </div>
                <div class="col-md-4">
                    <label class="form-label small text-muted">Tanggal Selesai</label>
                    <input type="date" name="end_date" class="form-control form-control-sm" value="{{ request('end_date', $endDate->format('Y-m-d')) }}">
                </div>
                <div class="col-md-4">
                    <button type="submit" class="btn btn-sm btn-primary-custom w-100">
                        <i class="bi bi-funnel-fill me-1"></i> Terapkan Filter
                    </button>
                </div>
            </form>
        </div>
    </div>

    <!-- Active Filter Info Banner -->
    <div class="alert alert-light border border-secondary-subtle py-2 px-3 rounded-3 mb-4 d-flex flex-wrap align-items-center justify-content-between gap-2 small">
        <span class="text-secondary">
            <i class="bi bi-clock-history me-1 text-primary"></i> Rentang Periode Aktif: 
            <strong>{{ $startDate->translatedFormat('d F Y') }}</strong> s/d <strong>{{ $endDate->translatedFormat('d F Y') }}</strong>
        </span>
        <div class="d-flex align-items-center gap-2">
            @if(!empty($isAllBranchesMode))
                <span class="badge bg-indigo text-white px-2 py-1" style="background-color: #4f46e5;">
                    <i class="bi bi-diagram-3-fill me-1"></i> Konsolidasi: Semua Cabang
                </span>
            @elseif(!empty($activeBranch))
                <span class="badge bg-info-subtle text-info-emphasis border border-info-subtle px-2 py-1">
                    <i class="bi bi-shop-window me-1"></i> Cabang: {{ $activeBranch->name }} ({{ $activeBranch->code }})
                </span>
            @endif
            <span class="badge bg-primary-subtle text-primary border border-primary-subtle px-2 py-1">
                Mode: {{ ucfirst(str_replace('_', ' ', $period)) }}
            </span>
        </div>
    </div>

    <!-- Notifikasi Uang Lebih Shift Kasir (Khusus Owner / Super Admin / Admin) -->
    @if(($unacknowledgedOveragesCount ?? 0) > 0)
        <div class="alert alert-primary border border-primary-subtle rounded-3 shadow-xs mb-4 d-flex flex-column flex-md-row justify-content-between align-items-md-center gap-3">
            <div>
                <div class="fw-bold text-primary mb-1">
                    <i class="bi bi-bell-fill me-1"></i>
                    Informasi Uang Lebih Tutup Shift Kasir ({{ $unacknowledgedOveragesCount }} Shift &bull; Total +Rp {{ number_format($unacknowledgedOveragesTotal, 0, ',', '.') }})
                </div>
                <div class="small text-dark">
                    @foreach($recentOverageShifts as $ovShift)
                        <span class="d-inline-block me-3">
                            <a href="{{ route('cash-shifts.show', $ovShift->id) }}" class="fw-semibold text-primary text-decoration-underline">
                                Shift #{{ $ovShift->id }} ({{ $ovShift->user?->name ?? 'Kasir' }})
                            </a>:
                            <strong class="text-primary">+Rp {{ number_format($ovShift->difference, 0, ',', '.') }}</strong>
                            @if($ovShift->overage_reason)
                                <span class="text-muted">— {{ $ovShift->overage_reason }}</span>
                            @endif
                        </span>
                    @endforeach
                </div>
            </div>
            <div class="flex-shrink-0">
                <a href="{{ route('cash-shifts.index', ['filter' => 'unacknowledged', 'period' => 'all']) }}" class="btn btn-primary btn-sm rounded-pill px-3 fw-semibold shadow-sm">
                    <i class="bi bi-eye me-1"></i> Tinjau Uang Lebih
                </a>
            </div>
        </div>
    @endif

    <!-- KPI Metric Cards Grid -->
    @php
        $dashUser = auth()->user();
        $dashPeriodParams = [
            'period' => $period,
            'start_date' => $startDate->format('Y-m-d'),
            'end_date' => $endDate->format('Y-m-d'),
        ];

        $totalSalesUrl = $dashUser->hasPermission('reports.sales')
            ? route('reports.sales', $dashPeriodParams)
            : ($dashUser->hasPermission(['sales.view', 'pos.access'])
                ? route('sales.index', ['start_date' => $startDate->format('Y-m-d'), 'end_date' => $endDate->format('Y-m-d')])
                : null);

        $profitLossUrl = $dashUser->hasPermission('reports.finance')
            ? route('reports.profit-loss', $dashPeriodParams)
            : null;

        $purchasesUrl = $dashUser->hasPermission('reports.inventory')
            ? route('reports.purchases', $dashPeriodParams)
            : ($dashUser->hasPermission('purchases.manage') ? route('purchases.index') : null);

        $inventoryUrl = $dashUser->hasPermission(['stocks.manage', 'reports.inventory'])
            ? route('stocks.index')
            : ($dashUser->hasPermission(['products.view', 'products.manage']) ? route('products.index') : null);

        $lowStockUrl = $dashUser->hasPermission(['stocks.manage', 'reports.inventory'])
            ? route('stocks.index', ['filter' => 'low'])
            : null;

        $customersUrl = $dashUser->hasPermission('customers.manage')
            ? route('customers.index')
            : ($dashUser->hasPermission('reports.sales') ? route('reports.sales-by-customer', $dashPeriodParams) : null);

        $suppliersUrl = $dashUser->hasPermission('purchases.manage')
            ? route('suppliers.index')
            : null;

        $expensesUrl = $dashUser->hasPermission('reports.finance')
            ? route('reports.finance-cash-bank', $dashPeriodParams)
            : null;

        $cogsUrl = $dashUser->hasPermission('reports.sales')
            ? route('reports.sales-by-product', $dashPeriodParams)
            : ($dashUser->hasPermission('reports.finance') ? route('reports.profit-loss', $dashPeriodParams) : null);
    @endphp
    <style>
        .dash-kpi-clickable {
            transition: transform 0.15s ease, box-shadow 0.15s ease, border-color 0.15s ease;
            cursor: pointer;
        }
        .dash-kpi-clickable:hover {
            transform: translateY(-2px);
            box-shadow: 0 0.5rem 1rem rgba(15, 23, 42, 0.08) !important;
            border-color: #cbd5e1 !important;
        }
    </style>

    <div class="row g-3 mb-4">
        <!-- 1. Total Penjualan -->
        <div class="col-12 col-sm-6 col-xl-3">
            <div class="card-stat position-relative {{ $totalSalesUrl ? 'dash-kpi-clickable' : '' }}">
                <div class="d-flex align-items-center justify-content-between mb-2">
                    <span class="text-muted small fw-semibold text-uppercase">Total Penjualan</span>
                    <div class="stat-icon bg-success-subtle text-success">
                        <i class="bi bi-currency-dollar"></i>
                    </div>
                </div>
                <h4 class="fw-bold mb-1 text-dark">Rp {{ number_format($totalSalesAmount, 0, ',', '.') }}</h4>
                <div class="d-flex align-items-center justify-content-between text-muted small">
                    <div class="d-flex align-items-center">
                        <span class="badge bg-success-subtle text-success me-1">{{ $totalSalesCount }} Transaksi</span>
                        <span>selama periode</span>
                    </div>
                    @if($totalSalesUrl)
                        <a href="{{ $totalSalesUrl }}" class="stretched-link text-success" title="Lihat detail penjualan"><i class="bi bi-arrow-up-right"></i></a>
                    @endif
                </div>
            </div>
        </div>

        <!-- 2. Keuntungan Bersih -->
        <div class="col-12 col-sm-6 col-xl-3">
            <div class="card-stat position-relative {{ $profitLossUrl ? 'dash-kpi-clickable' : '' }}">
                <div class="d-flex align-items-center justify-content-between mb-2">
                    <span class="text-muted small fw-semibold text-uppercase">Estimasi Keuntungan</span>
                    <div class="stat-icon bg-primary-subtle text-primary">
                        <i class="bi bi-graph-up-arrow"></i>
                    </div>
                </div>
                <h4 class="fw-bold mb-1 text-primary">Rp {{ number_format($profitLoss['net_profit'], 0, ',', '.') }}</h4>
                <div class="d-flex align-items-center justify-content-between text-muted small">
                    <span class="text-success me-1">Laba Kotor: Rp {{ number_format($profitLoss['gross_profit'], 0, ',', '.') }}</span>
                    @if($profitLossUrl)
                        <a href="{{ $profitLossUrl }}" class="stretched-link text-primary" title="Lihat detail laporan laba rugi"><i class="bi bi-arrow-up-right"></i></a>
                    @endif
                </div>
            </div>
        </div>

        <!-- 3. Total Pembelian (PO) -->
        <div class="col-12 col-sm-6 col-xl-3">
            <div class="card-stat position-relative {{ $purchasesUrl ? 'dash-kpi-clickable' : '' }}">
                <div class="d-flex align-items-center justify-content-between mb-2">
                    <span class="text-muted small fw-semibold text-uppercase">Total Pembelian</span>
                    <div class="stat-icon bg-warning-subtle text-warning">
                        <i class="bi bi-cart-dash-fill"></i>
                    </div>
                </div>
                <h4 class="fw-bold mb-1 text-dark">Rp {{ number_format($totalPurchasesAmount, 0, ',', '.') }}</h4>
                <div class="d-flex align-items-center justify-content-between text-muted small">
                    <div class="d-flex align-items-center">
                        <span class="badge bg-warning-subtle text-warning me-1">{{ $totalPurchasesCount }} PO Supplier</span>
                        <span>barang masuk</span>
                    </div>
                    @if($purchasesUrl)
                        <a href="{{ $purchasesUrl }}" class="stretched-link text-warning" title="Lihat detail pembelian"><i class="bi bi-arrow-up-right"></i></a>
                    @endif
                </div>
            </div>
        </div>

        <!-- 4. Produk & Stok Menipis -->
        <div class="col-12 col-sm-6 col-xl-3">
            <div class="card-stat position-relative {{ $inventoryUrl ? 'dash-kpi-clickable' : '' }}">
                <div class="d-flex align-items-center justify-content-between mb-2">
                    <span class="text-muted small fw-semibold text-uppercase">Persediaan Produk</span>
                    <div class="stat-icon bg-danger-subtle text-danger">
                        <i class="bi bi-box-seam"></i>
                    </div>
                </div>
                <h4 class="fw-bold mb-1 text-dark">{{ $totalProducts }} <span class="fs-6 fw-normal text-muted">Item</span></h4>
                <div class="d-flex align-items-center justify-content-between text-muted small">
                    <div class="d-flex align-items-center">
                        @if($lowStockCount > 0)
                            <span class="badge bg-danger text-white me-1">{{ $lowStockCount }} Stok Menipis</span>
                            @if($lowStockUrl)
                                <a href="{{ $lowStockUrl }}" class="text-danger small position-relative z-1">Cek detail &rarr;</a>
                            @endif
                        @else
                            <span class="badge bg-success-subtle text-success">Stok Aman</span>
                        @endif
                    </div>
                    @if($inventoryUrl)
                        <a href="{{ $inventoryUrl }}" class="stretched-link text-danger" title="Lihat detail persediaan produk"><i class="bi bi-arrow-up-right"></i></a>
                    @endif
                </div>
            </div>
        </div>
    </div>

    <!-- Row 2: Secondary Quick Stats -->
    <div class="row g-3 mb-4">
        <div class="col-6 col-md-3">
            <div class="card-custom p-3 bg-white d-flex align-items-center gap-3 position-relative h-100 {{ $customersUrl ? 'dash-kpi-clickable' : '' }}">
                <div class="rounded-circle bg-info-subtle text-info p-3 d-flex align-items-center justify-content-center flex-shrink-0" style="width: 44px; height: 44px;">
                    <i class="bi bi-people fs-5"></i>
                </div>
                <div class="min-w-0 flex-grow-1">
                    <div class="text-muted small d-flex justify-content-between align-items-center">
                        <span>Total Pelanggan</span>
                        @if($customersUrl)
                            <a href="{{ $customersUrl }}" class="stretched-link text-info" title="Lihat daftar pelanggan"><i class="bi bi-arrow-up-right"></i></a>
                        @endif
                    </div>
                    <div class="fw-bold fs-5">{{ $totalCustomers }} Member</div>
                </div>
            </div>
        </div>
        <div class="col-6 col-md-3">
            <div class="card-custom p-3 bg-white d-flex align-items-center gap-3 position-relative h-100 {{ $suppliersUrl ? 'dash-kpi-clickable' : '' }}">
                <div class="rounded-circle bg-secondary-subtle text-secondary p-3 d-flex align-items-center justify-content-center flex-shrink-0" style="width: 44px; height: 44px;">
                    <i class="bi bi-truck fs-5"></i>
                </div>
                <div class="min-w-0 flex-grow-1">
                    <div class="text-muted small d-flex justify-content-between align-items-center">
                        <span>Total Supplier</span>
                        @if($suppliersUrl)
                            <a href="{{ $suppliersUrl }}" class="stretched-link text-secondary" title="Lihat daftar supplier"><i class="bi bi-arrow-up-right"></i></a>
                        @endif
                    </div>
                    <div class="fw-bold fs-5">{{ $totalSuppliers }} Mitra</div>
                </div>
            </div>
        </div>
        <div class="col-6 col-md-3">
            <div class="card-custom p-3 bg-white d-flex align-items-center gap-3 position-relative h-100 {{ $expensesUrl ? 'dash-kpi-clickable' : '' }}">
                <div class="rounded-circle bg-purple-subtle text-primary p-3 d-flex align-items-center justify-content-center flex-shrink-0" style="width: 44px; height: 44px; background-color: #f3e8ff;">
                    <i class="bi bi-cash-stack fs-5"></i>
                </div>
                <div class="min-w-0 flex-grow-1">
                    <div class="text-muted small d-flex justify-content-between align-items-center">
                        <span>Biaya Operasional</span>
                        @if($expensesUrl)
                            <a href="{{ $expensesUrl }}" class="stretched-link text-primary" title="Lihat detail biaya operasional"><i class="bi bi-arrow-up-right"></i></a>
                        @endif
                    </div>
                    <div class="fw-bold fs-5">Rp {{ number_format($profitLoss['expenses'], 0, ',', '.') }}</div>
                </div>
            </div>
        </div>
        <div class="col-6 col-md-3">
            <div class="card-custom p-3 bg-white d-flex align-items-center gap-3 position-relative h-100 {{ $cogsUrl ? 'dash-kpi-clickable' : '' }}">
                <div class="rounded-circle bg-success-subtle text-success p-3 d-flex align-items-center justify-content-center flex-shrink-0" style="width: 44px; height: 44px;">
                    <i class="bi bi-check2-circle fs-5"></i>
                </div>
                <div class="min-w-0 flex-grow-1">
                    <div class="text-muted small d-flex justify-content-between align-items-center">
                        <span>HPP Terjual (COGS)</span>
                        @if($cogsUrl)
                            <a href="{{ $cogsUrl }}" class="stretched-link text-success" title="Lihat detail HPP produk terjual"><i class="bi bi-arrow-up-right"></i></a>
                        @endif
                    </div>
                    <div class="fw-bold fs-5">Rp {{ number_format($profitLoss['total_cogs'], 0, ',', '.') }}</div>
                </div>
            </div>
        </div>
    </div>

    @if(!empty($branchComparison) && $branchComparison['branches']->count() > 1)
    <!-- Ringkasan Performa Antar Cabang (Konsolidasi) -->
    <div class="card card-custom p-4 mb-4">
        <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
            <div>
                <h6 class="fw-bold mb-1">
                    <i class="bi bi-diagram-3-fill text-primary me-1"></i> Ringkasan Performa Antar Cabang
                </h6>
                <small class="text-muted">Perbandingan omset, laba kotor, dan aset stok seluruh cabang aktif pada periode terpilih</small>
            </div>
            @if(!empty($canSwitchBranch))
                <div class="d-flex gap-2">
                    @if(!$isAllBranchesMode)
                        <form action="{{ route('branches.switch') }}" method="POST" class="d-inline">
                            @csrf
                            <input type="hidden" name="branch_id" value="all">
                            <button type="submit" class="btn btn-sm btn-outline-primary rounded-pill">
                                <i class="bi bi-layers me-1"></i> Lihat Mode Konsolidasi
                            </button>
                        </form>
                    @endif
                    <a href="{{ route('branches.index') }}" class="btn btn-sm btn-light border rounded-pill">
                        <i class="bi bi-sliders me-1"></i> Kelola Cabang
                    </a>
                </div>
            @endif
        </div>
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0 small">
                <thead class="table-light">
                    <tr>
                        <th>Cabang</th>
                        <th class="text-center">Transaksi</th>
                        <th class="text-end">Omset Bersih</th>
                        <th class="text-end">HPP (Modal)</th>
                        <th class="text-end">Laba Kotor</th>
                        <th class="text-center">Produk (SKU)</th>
                        <th class="text-end">Nilai Aset Stok</th>
                        <th class="text-center">Aksi</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach($branchComparison['branches'] as $row)
                        @php $isSelected = !empty($activeBranch) && $activeBranch->id === $row->branch->id; @endphp
                        <tr class="{{ $isSelected ? 'table-primary bg-opacity-10' : '' }}">
                            <td>
                                <div class="fw-bold text-dark">
                                    {{ $row->branch->name }}
                                    @if($row->branch->is_headquarters)
                                        <span class="badge bg-primary-subtle text-primary ms-1">Pusat</span>
                                    @endif
                                    @if($isSelected)
                                        <span class="badge bg-success ms-1">Aktif</span>
                                    @endif
                                </div>
                                <small class="text-muted">{{ $row->branch->code }}</small>
                            </td>
                            <td class="text-center fw-semibold">{{ number_format($row->transactions, 0, ',', '.') }}</td>
                            <td class="text-end fw-bold text-dark">Rp {{ number_format($row->net_sales, 0, ',', '.') }}</td>
                            <td class="text-end text-muted">Rp {{ number_format($row->cogs, 0, ',', '.') }}</td>
                            <td class="text-end fw-bold {{ $row->gross_profit >= 0 ? 'text-success' : 'text-danger' }}">
                                Rp {{ number_format($row->gross_profit, 0, ',', '.') }}
                            </td>
                            <td class="text-center">
                                <span class="fw-semibold">{{ number_format($row->products_count, 0, ',', '.') }}</span>
                                @if($row->low_stock_count > 0)
                                    <span class="badge bg-danger-subtle text-danger ms-1">{{ $row->low_stock_count }} tipis</span>
                                @endif
                            </td>
                            <td class="text-end">Rp {{ number_format($row->inventory_value, 0, ',', '.') }}</td>
                            <td class="text-center">
                                <form action="{{ route('branches.switch') }}" method="POST" class="d-inline">
                                    @csrf
                                    <input type="hidden" name="branch_id" value="{{ $row->branch->id }}">
                                    <button type="submit" class="btn btn-sm {{ $isSelected ? 'btn-primary' : 'btn-outline-secondary' }} py-0 px-2" {{ $isSelected ? 'disabled' : '' }}>
                                        {{ $isSelected ? 'Dipilih' : 'Buka' }}
                                    </button>
                                </form>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
                <tfoot class="table-light fw-bold">
                    <tr>
                        <td>TOTAL KONSOLIDASI ({{ $branchComparison['branches']->count() }} Cabang)</td>
                        <td class="text-center">{{ number_format($branchComparison['totals']['transactions'], 0, ',', '.') }}</td>
                        <td class="text-end text-primary">Rp {{ number_format($branchComparison['totals']['net_sales'], 0, ',', '.') }}</td>
                        <td class="text-end">Rp {{ number_format($branchComparison['totals']['cogs'], 0, ',', '.') }}</td>
                        <td class="text-end text-success">Rp {{ number_format($branchComparison['totals']['gross_profit'], 0, ',', '.') }}</td>
                        <td class="text-center">{{ number_format($branchComparison['totals']['products_count'], 0, ',', '.') }}</td>
                        <td class="text-end">Rp {{ number_format($branchComparison['totals']['inventory_value'], 0, ',', '.') }}</td>
                        <td></td>
                    </tr>
                </tfoot>
            </table>
        </div>
    </div>
    @endif

    <!-- Row 3: Grafik Penjualan 7 Hari Terakhir & Produk Terlaris -->
    <div class="row g-4 mb-4">
        <!-- Grafik Penjualan vs Pembelian -->
        <div class="col-12 col-xl-8">
            <div class="card card-custom p-4 h-100">
                <div class="d-flex justify-content-between align-items-center mb-3">
                    <div>
                        <h6 class="fw-bold mb-1">Tren Penjualan 7 Hari Terakhir</h6>
                        <small class="text-muted">Grafik fluktuasi omset penjualan tunai & non-tunai</small>
                    </div>
                    <span class="badge bg-primary-subtle text-primary px-3 py-2 rounded-pill">7 Hari Terakhir</span>
                </div>
                <div style="position: relative; height: 300px; width: 100%;">
                    <canvas id="salesTrendsChart"></canvas>
                </div>
            </div>
        </div>

        <!-- Top 5 Produk Terlaris -->
        <div class="col-12 col-xl-4">
            <div class="card card-custom p-4 h-100">
                <div class="d-flex justify-content-between align-items-center mb-3">
                    <h6 class="fw-bold mb-0">Produk Terlaris</h6>
                    <small class="text-muted">Periode ini</small>
                </div>
                @if($bestSellers->count() > 0)
                    <div class="table-responsive">
                        <table class="table table-hover align-middle mb-0">
                            <thead class="table-light small">
                                <tr>
                                    <th>Produk</th>
                                    <th class="text-center">Qty</th>
                                    <th class="text-end">Total</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach($bestSellers as $item)
                                    <tr>
                                        <td>
                                            <div class="fw-semibold text-truncate" style="max-width: 150px;">{{ $item->product_name }}</div>
                                            <small class="text-success" style="font-size: 0.72rem;">Laba: Rp {{ number_format($item->total_profit, 0, ',', '.') }}</small>
                                        </td>
                                        <td class="text-center">
                                            <span class="badge bg-primary rounded-pill">{{ $item->total_qty }}</span>
                                        </td>
                                        <td class="text-end fw-semibold small">
                                            Rp {{ number_format($item->total_sales, 0, ',', '.') }}
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @else
                    <div class="text-center py-5 text-muted">
                        <i class="bi bi-bag-x fs-1 d-block mb-2 text-secondary"></i>
                        Belum ada data penjualan pada periode ini
                    </div>
                @endif
            </div>
        </div>
    </div>

    <!-- Row 4: Transaksi Terbaru & Alert Stok Menipis -->
    <div class="row g-4">
        <!-- Transaksi Terbaru -->
        <div class="col-12 col-lg-8">
            <div class="card card-custom p-4">
                <div class="d-flex justify-content-between align-items-center mb-3">
                    <h6 class="fw-bold mb-0">Transaksi Penjualan Terbaru</h6>
                    <a href="{{ route('sales.index') }}" class="btn btn-sm btn-outline-primary rounded-pill">Lihat Semua</a>
                </div>
                @if($recentSales->count() > 0)
                    <div class="table-responsive">
                        <table class="table table-hover align-middle mb-0">
                            <thead class="table-light small">
                                <tr>
                                    <th>No. Nota</th>
                                    <th>Kasir</th>
                                    <th>Pelanggan</th>
                                    <th>Metode</th>
                                    <th class="text-end">Total</th>
                                    <th class="text-center">Aksi</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach($recentSales as $sale)
                                    <tr>
                                        <td>
                                            <div class="fw-bold text-primary">{{ $sale->invoice_number }}</div>
                                            <small class="text-muted">
                                                {{ $sale->transaction_date->format('d/m/Y H:i') }}
                                                @if(!empty($isAllBranchesMode) && $sale->branch)
                                                    &bull; <span class="text-info-emphasis">{{ $sale->branch->name }}</span>
                                                @endif
                                            </small>
                                        </td>
                                        <td>{{ $sale->user?->name ?? 'Kasir' }}</td>
                                        <td>{{ $sale->customer?->name ?? 'Umum' }}</td>
                                        <td>
                                            <span class="badge bg-secondary-subtle text-secondary text-uppercase">{{ $sale->payment_method }}</span>
                                        </td>
                                        <td class="text-end fw-bold">Rp {{ number_format($sale->grand_total, 0, ',', '.') }}</td>
                                        <td class="text-center">
                                            <a href="{{ route('sales.receipt', $sale->id) }}" target="_blank" class="btn btn-sm btn-light border" title="Cetak Struk">
                                                <i class="bi bi-printer"></i>
                                            </a>
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @else
                    <div class="text-center py-4 text-muted">
                        <p class="mb-0">Belum ada transaksi penjualan yang tercatat.</p>
                    </div>
                @endif
            </div>
        </div>

        <!-- Alert Stok Menipis -->
        <div class="col-12 col-lg-4">
            <div class="card card-custom p-4">
                <div class="d-flex justify-content-between align-items-center mb-3">
                    <h6 class="fw-bold mb-0 text-danger"><i class="bi bi-exclamation-triangle-fill me-1"></i> Stok Menipis</h6>
                    <a href="{{ route('stocks.index', ['filter' => 'low']) }}" class="small text-danger">Kelola Stok</a>
                </div>
                @if($lowStockProducts->count() > 0)
                    <ul class="list-group list-group-flush">
                        @foreach($lowStockProducts as $prod)
                            <li class="list-group-item px-0 py-2 d-flex justify-content-between align-items-center">
                                <div>
                                    <div class="fw-semibold text-dark">{{ $prod->name }}</div>
                                    <small class="text-muted">
                                        Min: {{ $prod->min_stock }} {{ $prod->unit?->short_name ?? 'pcs' }}
                                        @if(!empty($isAllBranchesMode) && $prod->branch)
                                            &bull; <span class="text-info-emphasis">{{ $prod->branch->name }}</span>
                                        @endif
                                    </small>
                                </div>
                                <span class="badge bg-danger rounded-pill px-3 py-2">
                                    Sisa {{ $prod->stock }} {{ $prod->unit?->short_name ?? 'pcs' }}
                                </span>
                            </li>
                        @endforeach
                    </ul>
                @else
                    <div class="text-center py-4 text-success">
                        <i class="bi bi-check-circle fs-2 d-block mb-1"></i>
                        Semua persediaan produk dalam batas aman!
                    </div>
                @endif
            </div>
        </div>
    </div>
</div>
@endsection

@push('scripts')
<!-- Chart.js CDN -->
<script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
<script>
    const ctx = document.getElementById('salesTrendsChart').getContext('2d');
    const chart = new Chart(ctx, {
        type: 'line',
        data: {
            labels: {!! json_encode($chartDates) !!},
            datasets: [
                {
                    label: 'Penjualan (Rp)',
                    data: {!! json_encode($chartSales) !!},
                    borderColor: '#4f46e5',
                    backgroundColor: 'rgba(79, 70, 229, 0.1)',
                    fill: true,
                    tension: 0.35,
                    borderWidth: 3,
                    pointBackgroundColor: '#4f46e5',
                    pointRadius: 4
                },
                {
                    label: 'Pembelian (Rp)',
                    data: {!! json_encode($chartPurchases) !!},
                    borderColor: '#f59e0b',
                    backgroundColor: 'transparent',
                    borderDash: [5, 5],
                    tension: 0.35,
                    borderWidth: 2,
                    pointBackgroundColor: '#f59e0b',
                    pointRadius: 3
                }
            ]
        },
        options: {
            responsive: true,
            maintainAspectRatio: false,
            plugins: {
                legend: {
                    position: 'top',
                    labels: {
                        boxWidth: 12,
                        font: { family: 'Inter', size: 12 }
                    }
                },
                tooltip: {
                    callbacks: {
                        label: function(context) {
                            let label = context.dataset.label || '';
                            if (label) {
                                label += ': ';
                            }
                            if (context.parsed.y !== null) {
                                label += 'Rp ' + new Intl.NumberFormat('id-ID').format(context.parsed.y);
                            }
                            return label;
                        }
                    }
                }
            },
            scales: {
                y: {
                    beginAtZero: true,
                    ticks: {
                        callback: function(value) {
                            return 'Rp ' + new Intl.NumberFormat('id-ID', { notation: 'compact' }).format(value);
                        },
                        font: { family: 'Inter', size: 11 }
                    },
                    grid: { color: '#f1f5f9' }
                },
                x: {
                    grid: { display: false },
                    ticks: { font: { family: 'Inter', size: 11 } }
                }
            }
        }
    });
</script>
@endpush
