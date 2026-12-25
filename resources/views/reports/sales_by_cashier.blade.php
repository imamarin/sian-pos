@extends('layouts.app')

@section('title', 'Laporan Penjualan per Kasir')

@section('content')
<div class="container-fluid px-0">
    @include('reports.partials.nav')

    <div class="d-flex flex-column flex-md-row justify-content-between align-items-md-center gap-3 mb-4 d-print-none">
        <div>
            <h4 class="fw-bold mb-1">Laporan Penjualan per Kasir</h4>
            <p class="text-muted small mb-0">Evaluasi produktivitas, pencapaian omset, dan volume transaksi per staf kasir</p>
        </div>
        <div class="d-flex gap-2">
            <a href="{{ route('reports.sales-by-cashier.excel', request()->all()) }}" class="btn btn-outline-success btn-sm rounded-pill px-3 shadow-sm d-flex align-items-center gap-1">
                <i class="bi bi-file-earmark-excel"></i> Export Excel
            </a>
            <a href="{{ route('reports.sales-by-cashier.pdf', request()->all()) }}" class="btn btn-outline-danger btn-sm rounded-pill px-3 shadow-sm d-flex align-items-center gap-1">
                <i class="bi bi-file-earmark-pdf"></i> Ekspor PDF
            </a>
            <button onclick="window.print()" class="btn btn-light border btn-sm rounded-pill px-3 shadow-sm d-flex align-items-center gap-1">
                <i class="bi bi-printer me-1"></i> Print Laporan
            </button>
        </div>
    </div>

    <!-- Kop Header Toko (Khusus Cetak / Print) -->
    <div class="d-none d-print-block mb-3 border-bottom pb-2">
        <table style="width: 100%; border: none; margin-bottom: 5px;">
            <tr style="border: none;">
                <td style="border: none; padding: 0;">
                    <h3 style="margin: 0; font-weight: bold; text-transform: uppercase;">{{ \App\Models\Setting::get('store_name', 'Kasir POS') }}</h3>
                    <div style="font-size: 9pt; color: #555;">{{ \App\Models\Setting::get('store_address', 'Jl. Toko') }} &bull; Telp: {{ \App\Models\Setting::get('store_phone', '-') }}</div>
                </td>
                <td style="border: none; padding: 0; text-align: right; font-size: 8.5pt; color: #555;">
                    Dicetak: {{ now()->format('d/m/Y H:i') }}<br>
                    Petugas: {{ auth()->user()->name }}
                </td>
            </tr>
        </table>
        <div style="text-align: center; margin-top: 8px;">
            <h4 style="margin: 0; font-weight: bold; text-decoration: underline; text-transform: uppercase;">LAPORAN PENJUALAN PER KASIR</h4>
            <div style="font-size: 9pt; color: #555; margin-top: 3px;">
                Periode: <strong>{{ $start->format('d/m/Y') }}</strong> s/d <strong>{{ $end->format('d/m/Y') }}</strong>
            </div>
        </div>
    </div>

    <!-- Filter Card (Hanya di Layar Web) -->
    <div class="card card-custom p-3 mb-4 d-print-none">
        <form method="GET" action="{{ route('reports.sales-by-cashier') }}" class="row g-2 align-items-end">
            <div class="col-6 col-md-2">
                <label class="form-label small text-muted">Preset Periode</label>
                <select name="period" class="form-select form-select-sm" onchange="this.form.submit()">
                    <option value="today" {{ $period === 'today' ? 'selected' : '' }}>Hari Ini</option>
                    <option value="yesterday" {{ $period === 'yesterday' ? 'selected' : '' }}>Kemarin</option>
                    <option value="this_week" {{ $period === 'this_week' ? 'selected' : '' }}>Minggu Ini</option>
                    <option value="this_month" {{ $period === 'this_month' ? 'selected' : '' }}>Bulan Ini</option>
                    <option value="this_year" {{ $period === 'this_year' ? 'selected' : '' }}>Tahun Ini</option>
                    <option value="custom" {{ $period === 'custom' ? 'selected' : '' }}>Kustom</option>
                </select>
            </div>
            <div class="col-6 col-md-2">
                <label class="form-label small text-muted">Mulai</label>
                <input type="date" name="start_date" class="form-control form-control-sm" value="{{ $start->format('Y-m-d') }}">
            </div>
            <div class="col-6 col-md-2">
                <label class="form-label small text-muted">Sampai</label>
                <input type="date" name="end_date" class="form-control form-control-sm" value="{{ $end->format('Y-m-d') }}">
            </div>
            <div class="col-6 col-md-3">
                <label class="form-label small text-muted">Pilih Kasir</label>
                <select name="user_id" class="form-select form-select-sm">
                    <option value="">-- Semua Kasir / Staf --</option>
                    @foreach($cashierList as $cUser)
                        <option value="{{ $cUser->id }}" {{ $selectedUserId == $cUser->id ? 'selected' : '' }}>
                            {{ $cUser->name }} ({{ $cUser->role->name ?? 'Kasir' }})
                        </option>
                    @endforeach
                </select>
            </div>
            <div class="col-12 col-md-3 d-flex gap-1">
                <button type="submit" class="btn btn-primary-custom btn-sm w-100" title="Terapkan Filter"><i class="bi bi-filter"></i> Filter</button>
                <a href="{{ route('reports.sales-by-cashier') }}" class="btn btn-light border btn-sm" title="Reset"><i class="bi bi-arrow-counterclockwise"></i></a>
            </div>
        </form>
    </div>

    <!-- Summary KPI Cards (Web View) -->
    <div class="row g-3 mb-4 d-print-none">
        <div class="col-6 col-md-3">
            <div class="card card-custom p-3 bg-white">
                <small class="text-muted d-block">Kasir Bertransaksi</small>
                <h4 class="fw-bold text-dark mb-0">{{ $summary['total_cashiers_count'] }} Staf</h4>
                <small class="text-muted" style="font-size: 0.75rem;">Staf aktif melayani transaksi</small>
            </div>
        </div>
        <div class="col-6 col-md-3">
            <div class="card card-custom p-3 bg-white">
                <small class="text-muted d-block">Total Transaksi Selesai</small>
                <h4 class="fw-bold text-dark mb-0">{{ number_format($summary['overall_transactions'], 0, ',', '.') }} Nota</h4>
                <small class="text-muted" style="font-size: 0.75rem;">Volume seluruh nota dilayani</small>
            </div>
        </div>
        <div class="col-6 col-md-3">
            <div class="card card-custom p-3 bg-white border-primary">
                <small class="text-primary fw-semibold d-block">Total Pencapaian Omset</small>
                <h4 class="fw-bold text-primary mb-0">Rp {{ number_format($summary['overall_turnover'], 0, ',', '.') }}</h4>
                <small class="text-muted" style="font-size: 0.75rem;">Penerimaan omset kotor toko</small>
            </div>
        </div>
        <div class="col-6 col-md-3">
            <div class="card card-custom p-3 bg-white">
                <small class="text-muted d-block">Rata-rata Penjualan / Nota</small>
                <h4 class="fw-bold text-success mb-0">Rp {{ number_format($summary['avg_store_basket_size'], 0, ',', '.') }}</h4>
                <small class="text-muted" style="font-size: 0.75rem;">Nilai rata-rata per transaksi</small>
            </div>
        </div>
    </div>

    <!-- Ringkasan Format Tabel Cetak (Khusus Print) -->
    <div class="d-none d-print-block mb-3">
        <table>
            <thead>
                <tr>
                    <th style="width: 25%;">Total Kasir Bertransaksi</th>
                    <th style="width: 25%;">Total Transaksi Dilayani</th>
                    <th style="width: 25%;">Total Pencapaian Omset</th>
                    <th style="width: 25%;">Rata-rata Nilai / Nota</th>
                </tr>
            </thead>
            <tbody>
                <tr>
                    <td class="fw-bold">{{ $summary['total_cashiers_count'] }} Staf Kasir</td>
                    <td class="fw-bold">{{ number_format($summary['overall_transactions'], 0, ',', '.') }} Nota</td>
                    <td class="fw-bold text-primary">Rp {{ number_format($summary['overall_turnover'], 0, ',', '.') }}</td>
                    <td class="fw-bold text-success">Rp {{ number_format($summary['avg_store_basket_size'], 0, ',', '.') }}</td>
                </tr>
            </tbody>
        </table>
    </div>

    <!-- Cashier Performance Table -->
    <div class="card card-custom">
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0">
                <thead class="table-light small">
                    <tr>
                        <th style="width: 5%;" class="text-center">#</th>
                        <th style="width: 20%;">Nama Kasir</th>
                        <th style="width: 11%;" class="text-center">Jabatan / Role</th>
                        <th style="width: 11%;" class="text-center">Jumlah Transaksi</th>
                        <th style="width: 12%;" class="text-end">Subtotal Kotor</th>
                        <th style="width: 9%;" class="text-end">Diskon</th>
                        <th style="width: 9%;" class="text-end">Retur (-)</th>
                        <th style="width: 13%;" class="text-end">Total Omset Bersih</th>
                        <th style="width: 10%;" class="text-end">Kontribusi</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($cashiers as $idx => $c)
                        <tr>
                            <td class="text-center">{{ $idx + 1 }}</td>
                            <td>
                                <button
                                    type="button"
                                    class="btn btn-link p-0 text-start text-decoration-none fw-bold text-primary d-print-none"
                                    data-cashier-id="{{ (string) $c->user_id }}"
                                    data-cashier-name="{{ $c->cashier_name }}"
                                    data-cashier-username="{{ $c->cashier_username }}"
                                    data-cashier-role="{{ $c->cashier_role }}"
                                    onclick="openCashierSalesModal(this)"
                                    title="Klik untuk melihat detail penjualan {{ $c->cashier_name }}"
                                >
                                    <span class="text-decoration-underline">{{ $c->cashier_name }}</span>
                                    <i class="bi bi-box-arrow-up-right ms-1" style="font-size: 0.72rem;"></i>
                                    <div class="small text-muted font-monospace fw-normal">{{ '@' . $c->cashier_username }}</div>
                                </button>
                                <div class="d-none d-print-block">
                                    <div class="fw-bold text-dark">{{ $c->cashier_name }}</div>
                                    <small class="text-muted font-monospace">{{ '@' . $c->cashier_username }}</small>
                                </div>
                            </td>
                            <td class="text-center">
                                <span class="badge bg-light text-dark border">{{ $c->cashier_role }}</span>
                            </td>
                            <td class="text-center">
                                <span class="fw-bold">{{ number_format($c->total_transactions, 0, ',', '.') }}</span> Nota
                            </td>
                            <td class="text-end">Rp {{ number_format($c->total_subtotal, 0, ',', '.') }}</td>
                            <td class="text-end text-danger">
                                {{ $c->total_discount > 0 ? '-Rp ' . number_format($c->total_discount, 0, ',', '.') : '-' }}
                            </td>
                            <td class="text-end text-danger">
                                {{ ($c->total_returns ?? 0) > 0 ? '-Rp ' . number_format($c->total_returns, 0, ',', '.') : '-' }}
                            </td>
                            <td class="text-end fw-bold text-primary">
                                Rp {{ number_format($c->total_grand_total, 0, ',', '.') }}
                            </td>
                            <td class="text-end">
                                <div class="fw-semibold">{{ number_format($c->contribution_percentage, 1) }}%</div>
                                <div class="progress mt-1 d-print-none" style="height: 4px;">
                                    <div class="progress-bar bg-primary" role="progressbar" style="width: {{ $c->contribution_percentage }}%"></div>
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="9" class="text-center text-muted py-4">Belum ada transaksi yang dilakukan oleh kasir pada periode ini.</td>
                        </tr>
                    @endforelse
                </tbody>
                @if($cashiers->count() > 0)
                    <tfoot class="table-light fw-bold small">
                        <tr>
                            <td colspan="3" class="text-end">TOTAL KESELURUHAN:</td>
                            <td class="text-center">{{ number_format($summary['overall_transactions'], 0, ',', '.') }} Nota</td>
                            <td class="text-end">Rp {{ number_format($cashiers->sum('total_subtotal'), 0, ',', '.') }}</td>
                            <td class="text-end text-danger">-Rp {{ number_format($cashiers->sum('total_discount'), 0, ',', '.') }}</td>
                            <td class="text-end text-danger">-Rp {{ number_format($summary['overall_returns'] ?? 0, 0, ',', '.') }}</td>
                            <td class="text-end text-primary">Rp {{ number_format($summary['overall_turnover'], 0, ',', '.') }}</td>
                            <td class="text-end">100.0%</td>
                        </tr>
                    </tfoot>
                @endif
            </table>
        </div>
    </div>

    <!-- Tanda Tangan Khusus Print -->
    <div class="d-none d-print-block mt-4">
        <table style="width: 100%; border: none; margin-top: 30px;">
            <tr style="border: none;">
                <td style="width: 50%; text-align: center; border: none; vertical-align: top;">
                    <p style="margin-bottom: 50px;">Disiapkan Oleh,</p>
                    <p style="font-weight: bold; text-decoration: underline; margin-bottom: 2px;">{{ auth()->user()->name }}</p>
                    <span style="color: #666; font-size: 8.5pt;">Supervisor Kasir</span>
                </td>
                <td style="width: 50%; text-align: center; border: none; vertical-align: top;">
                    <p style="margin-bottom: 50px;">Mengetahui & Menyetujui,</p>
                    <p style="font-weight: bold; text-decoration: underline; margin-bottom: 2px;">( .................................................. )</p>
                    <span style="color: #666; font-size: 8.5pt;">Owner / Manajer Toko</span>
                </td>
            </tr>
        </table>
    </div>
</div>

<!-- Modal Detail Penjualan per Kasir -->
<div class="modal fade d-print-none" id="cashierSalesModal" tabindex="-1" aria-labelledby="cashierSalesModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-xl modal-dialog-centered modal-dialog-scrollable">
        <div class="modal-content rounded-4 border-0 shadow">
            <div class="modal-header border-bottom flex-wrap gap-2">
                <div class="me-auto">
                    <h6 class="modal-title fw-bold mb-0" id="cashierSalesModalLabel">
                        <i class="bi bi-person-badge text-primary me-1"></i> Detail Penjualan Kasir
                    </h6>
                    <small class="text-muted" id="cashierSalesModalSub">Rincian transaksi penjualan yang dilayani kasir pada periode terpilih</small>
                </div>
                <div class="d-flex align-items-center gap-2 ms-auto">
                    <a href="#" id="btnExportCashierDetailExcel" class="btn btn-sm btn-outline-success rounded-pill px-3 text-nowrap">
                        <i class="bi bi-file-earmark-excel me-1"></i> Excel
                    </a>
                    <a href="#" id="btnExportCashierDetailPdf" class="btn btn-sm btn-outline-danger rounded-pill px-3 text-nowrap">
                        <i class="bi bi-file-earmark-pdf me-1"></i> PDF
                    </a>
                    <button type="button" class="btn-close m-0 ms-1" data-bs-dismiss="modal" aria-label="Tutup"></button>
                </div>
            </div>
            <div class="modal-body p-0">
                <div class="table-responsive">
                    <table class="table table-hover align-top mb-0 small">
                        <thead class="table-light">
                            <tr>
                                <th style="width: 40px;" class="text-center">#</th>
                                <th style="width: 185px;">Tanggal &amp; No. Nota</th>
                                <th style="width: 180px;">Nama Customer</th>
                                <th>Barang yang Dibeli</th>
                                <th style="width: 130px;" class="text-center">Metode / Status</th>
                                <th style="width: 145px;" class="text-end">Nominal</th>
                            </tr>
                        </thead>
                        <tbody id="cashierSalesModalBody">
                            <!-- Diisi via JS -->
                        </tbody>
                        <tfoot class="table-light fw-bold">
                            <tr>
                                <td colspan="5" class="text-end">TOTAL OMSET BERSIH KASIR:</td>
                                <td class="text-end text-primary" id="cashierSalesModalTotal">Rp0</td>
                            </tr>
                        </tfoot>
                    </table>
                </div>
            </div>
            <div class="modal-footer border-top py-2">
                <button type="button" class="btn btn-sm btn-secondary rounded-pill px-4" data-bs-dismiss="modal">Tutup</button>
            </div>
        </div>
    </div>
</div>

@php
    $canViewSalesCashier = auth()->user()->hasPermission('sales.view') || auth()->user()->hasPermission('pos.access');
    $salesByCashierPayload = [];

    foreach (($salesByCashier ?? []) as $uKey => $saleList) {
        $salesByCashierPayload[(string) $uKey] = collect($saleList)->map(function ($sale) use ($canViewSalesCashier) {
            $returnedAmount = (float) $sale->returns->where('refund_method', '!=', 'none')->sum('total_refund');
            $grossTotal = (float) $sale->grand_total;
            $netTotal = max(0.0, $grossTotal - $returnedAmount);

            $items = $sale->details->map(function ($d) {
                $unit = $d->product?->unit?->short_name ?? $d->product?->unit?->name ?? 'pcs';
                return [
                    'name' => $d->product_name,
                    'qty' => (float) $d->qty,
                    'unit' => $unit,
                    'price' => (float) $d->selling_price,
                    'discount' => (float) $d->discount_amount,
                    'subtotal' => (float) $d->subtotal,
                ];
            })->values()->all();

            return [
                'id' => $sale->id,
                'invoice_number' => $sale->invoice_number,
                'date_label' => $sale->transaction_date ? $sale->transaction_date->translatedFormat('d M Y, H:i') : '-',
                'sale_url' => $canViewSalesCashier ? route('sales.show', ['sale' => $sale->id], false) : null,
                'customer_name' => $sale->customer?->name ?? 'Pelanggan Umum',
                'customer_phone' => $sale->customer?->phone ?? '',
                'customer_level' => $sale->customer?->member_level ? strtoupper($sale->customer->member_level) : '',
                'payment_method' => strtoupper((string) ($sale->payment_method ?? 'cash')),
                'payment_status' => strtolower((string) ($sale->payment_status ?? 'paid')),
                'discount_amount' => (float) $sale->discount_amount,
                'voucher_code' => $sale->voucher_code ?? '',
                'voucher_discount' => (float) $sale->voucher_discount,
                'shipping_cost' => (float) $sale->shipping_cost,
                'tax_amount' => (float) $sale->tax_amount,
                'gross_total' => $grossTotal,
                'returned_amount' => $returnedAmount,
                'net_total' => $netTotal,
                'items' => $items,
            ];
        })->values()->all();
    }
@endphp

@push('scripts')
<script>
const cashierSalesMap = @json($salesByCashierPayload);

function escapeCashierReportHtml(str) {
    const div = document.createElement('div');
    div.textContent = str ?? '';
    return div.innerHTML;
}

function formatCashierReportRupiah(val) {
    return 'Rp' + new Intl.NumberFormat('id-ID').format(Math.round(Number(val) || 0));
}

function formatCashierReportQty(val) {
    const num = Number(val) || 0;
    if (Number.isInteger(num)) {
        return new Intl.NumberFormat('id-ID').format(num);
    }
    return new Intl.NumberFormat('id-ID', { minimumFractionDigits: 0, maximumFractionDigits: 3 }).format(num);
}

function getCashierReportPaymentStatusBadge(status) {
    if (status === 'paid') {
        return '<span class="badge bg-success-subtle text-success border border-success-subtle">Lunas</span>';
    }
    if (status === 'partial') {
        return '<span class="badge bg-warning-subtle text-warning-emphasis border border-warning-subtle">Sebagian</span>';
    }
    return '<span class="badge bg-danger-subtle text-danger border border-danger-subtle">Belum Lunas</span>';
}

function openCashierSalesModal(btn) {
    const cashierId = btn.getAttribute('data-cashier-id');
    const cashierName = btn.getAttribute('data-cashier-name') || 'Kasir';
    const cashierUsername = btn.getAttribute('data-cashier-username') || '';
    const cashierRole = btn.getAttribute('data-cashier-role') || '';
    const rows = cashierSalesMap[cashierId] || [];

    document.getElementById('cashierSalesModalLabel').innerHTML =
        `<i class="bi bi-person-badge text-primary me-1"></i> Detail Penjualan — ${escapeCashierReportHtml(cashierName)}`;

    const subParts = [`${rows.length} transaksi selesai`];
    if (cashierRole) subParts.push(`Role: ${cashierRole}`);
    if (cashierUsername && cashierUsername !== '-') subParts.push(`@${cashierUsername}`);
    document.getElementById('cashierSalesModalSub').textContent = subParts.join(' • ');

    const tbody = document.getElementById('cashierSalesModalBody');
    const totalEl = document.getElementById('cashierSalesModalTotal');

    if (rows.length === 0) {
        tbody.innerHTML = '<tr><td colspan="6" class="text-center py-4 text-muted">Tidak ada detail transaksi untuk kasir ini pada periode terpilih.</td></tr>';
        totalEl.textContent = 'Rp0';
    } else {
        let grandTotal = 0;
        tbody.innerHTML = rows.map((sale, idx) => {
            grandTotal += Number(sale.net_total) || 0;

            const invoiceHtml = sale.sale_url
                ? `<a href="${escapeCashierReportHtml(sale.sale_url)}" class="fw-semibold font-monospace text-decoration-none">${escapeCashierReportHtml(sale.invoice_number)}</a>`
                : `<span class="fw-semibold font-monospace text-dark">${escapeCashierReportHtml(sale.invoice_number)}</span>`;

            const customerMeta = [];
            if (sale.customer_level) {
                customerMeta.push(`<span class="badge bg-info-subtle text-info-emphasis border border-info-subtle">${escapeCashierReportHtml(sale.customer_level)}</span>`);
            }
            if (sale.customer_phone) {
                customerMeta.push(`<span class="text-muted">${escapeCashierReportHtml(sale.customer_phone)}</span>`);
            }
            const customerMetaHtml = customerMeta.length > 0
                ? `<div class="mt-1 d-flex flex-wrap align-items-center gap-1" style="font-size: 0.72rem;">${customerMeta.join(' ')}</div>`
                : '';

            const itemsListHtml = (sale.items || []).map(item => {
                const discText = item.discount > 0
                    ? ` <span class="text-danger">(diskon -${formatCashierReportRupiah(item.discount)})</span>`
                    : '';
                return `
                    <li class="mb-1">
                        <span class="fw-semibold text-dark">${escapeCashierReportHtml(item.name)}</span>
                        <span class="text-muted">(${formatCashierReportQty(item.qty)} ${escapeCashierReportHtml(item.unit)} &times; ${formatCashierReportRupiah(item.price)})</span>${discText}
                        <span class="fw-semibold text-nowrap float-end ms-2">${formatCashierReportRupiah(item.subtotal)}</span>
                    </li>
                `;
            }).join('');

            const extras = [];
            if (sale.discount_amount > 0) {
                extras.push(`<span class="text-danger">Diskon Nota: -${formatCashierReportRupiah(sale.discount_amount)}</span>`);
            }
            if (sale.voucher_discount > 0) {
                const vCode = sale.voucher_code ? ` (${escapeCashierReportHtml(sale.voucher_code)})` : '';
                extras.push(`<span class="text-success">Voucher${vCode}: -${formatCashierReportRupiah(sale.voucher_discount)}</span>`);
            }
            if (sale.shipping_cost > 0) {
                extras.push(`<span class="text-info">Ongkir: +${formatCashierReportRupiah(sale.shipping_cost)}</span>`);
            }
            if (sale.tax_amount > 0) {
                extras.push(`<span class="text-muted">PPN: ${formatCashierReportRupiah(sale.tax_amount)}</span>`);
            }
            const extrasHtml = extras.length > 0
                ? `<div class="mt-1 pt-1 border-top d-flex flex-wrap gap-2" style="font-size: 0.72rem;">${extras.join(' &bull; ')}</div>`
                : '';

            const nominalHtml = sale.returned_amount > 0
                ? `
                    <div class="fw-bold text-primary text-nowrap">${formatCashierReportRupiah(sale.net_total)}</div>
                    <div class="text-muted text-decoration-line-through text-nowrap" style="font-size: 0.72rem;">${formatCashierReportRupiah(sale.gross_total)}</div>
                    <div class="text-danger text-nowrap" style="font-size: 0.72rem;">Retur -${formatCashierReportRupiah(sale.returned_amount)}</div>
                `
                : `<div class="fw-bold text-primary text-nowrap">${formatCashierReportRupiah(sale.net_total)}</div>`;

            return `
                <tr>
                    <td class="text-center text-muted">${idx + 1}</td>
                    <td>
                        <div>${invoiceHtml}</div>
                        <div class="text-muted" style="font-size: 0.72rem;"><i class="bi bi-calendar3 me-1"></i>${escapeCashierReportHtml(sale.date_label)}</div>
                    </td>
                    <td>
                        <div class="fw-semibold text-dark">${escapeCashierReportHtml(sale.customer_name)}</div>
                        ${customerMetaHtml}
                    </td>
                    <td>
                        ${itemsListHtml ? `<ul class="list-unstyled mb-0 pe-1">${itemsListHtml}</ul>` : '<span class="text-muted">-</span>'}
                        ${extrasHtml}
                    </td>
                    <td class="text-center">
                        <div><span class="badge bg-light text-dark border">${escapeCashierReportHtml(sale.payment_method)}</span></div>
                        <div class="mt-1">${getCashierReportPaymentStatusBadge(sale.payment_status)}</div>
                    </td>
                    <td class="text-end">${nominalHtml}</td>
                </tr>
            `;
        }).join('');

        totalEl.textContent = formatCashierReportRupiah(grandTotal);
    }

    const baseExportUrl = @json(route('reports.sales-by-cashier.detail.export', [], false));
    const exportStart = @json($start->format('Y-m-d'));
    const exportEnd = @json($end->format('Y-m-d'));
    const excelBtn = document.getElementById('btnExportCashierDetailExcel');
    const pdfBtn = document.getElementById('btnExportCashierDetailPdf');
    if (excelBtn && pdfBtn) {
        const qs = new URLSearchParams({
            user_id: cashierId,
            period: 'custom',
            start_date: exportStart,
            end_date: exportEnd,
        });
        excelBtn.href = `${baseExportUrl}?${qs.toString()}&format=excel`;
        pdfBtn.href = `${baseExportUrl}?${qs.toString()}&format=pdf`;
        excelBtn.classList.toggle('disabled', rows.length === 0);
        pdfBtn.classList.toggle('disabled', rows.length === 0);
    }

    const modal = bootstrap.Modal.getOrCreateInstance(document.getElementById('cashierSalesModal'));
    modal.show();
}
</script>
@endpush
@endsection
