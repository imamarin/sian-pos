@extends('layouts.app')

@section('title', 'Laporan Penjualan per Omset')

@section('content')
<div class="container-fluid px-0">
    @include('reports.partials.nav')

    <div class="d-flex flex-column flex-md-row justify-content-between align-items-md-center gap-3 mb-4 d-print-none">
        <div>
            <h4 class="fw-bold mb-1">Laporan Penjualan per Omset (Tren & Harian)</h4>
            <p class="text-muted small mb-0">Analisis rekapitulasi perolehan omset harian, diskon, pajak, dan rata-rata nilai transaksi</p>
        </div>
        <div class="d-flex gap-2">
            <a href="{{ route('reports.sales-by-turnover.excel', request()->all()) }}" class="btn btn-outline-success btn-sm rounded-pill px-3 shadow-sm d-flex align-items-center gap-1">
                <i class="bi bi-file-earmark-excel"></i> Export Excel
            </a>
            <a href="{{ route('reports.sales-by-turnover.pdf', request()->all()) }}" class="btn btn-outline-danger btn-sm rounded-pill px-3 shadow-sm d-flex align-items-center gap-1">
                <i class="bi bi-file-earmark-pdf"></i> Ekspor PDF
            </a>
            <button onclick="window.print()" class="btn btn-light border btn-sm rounded-pill px-3 shadow-sm d-flex align-items-center gap-1">
                <i class="bi bi-printer me-1"></i> Print Laporan
            </button>
        </div>
    </div>

    <!-- Kop Header Toko (Khusus Tampilan Cetak / Print) -->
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
            <h4 style="margin: 0; font-weight: bold; text-decoration: underline; text-transform: uppercase;">LAPORAN PENJUALAN PER OMSET (HARIAN & TREN)</h4>
            <div style="font-size: 9pt; color: #555; margin-top: 3px;">
                Periode: <strong>{{ $start->format('d/m/Y') }}</strong> s/d <strong>{{ $end->format('d/m/Y') }}</strong>
            </div>
        </div>
    </div>

    <!-- Filter Card (Hanya di Layar Web) -->
    <div class="card card-custom p-3 mb-4 d-print-none">
        <form method="GET" action="{{ route('reports.sales-by-turnover') }}" class="row g-2 align-items-end">
            <div class="col-6 col-md-3">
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
            <div class="col-6 col-md-3">
                <label class="form-label small text-muted">Mulai</label>
                <input type="date" name="start_date" class="form-control form-control-sm" value="{{ $start->format('Y-m-d') }}">
            </div>
            <div class="col-6 col-md-3">
                <label class="form-label small text-muted">Sampai</label>
                <input type="date" name="end_date" class="form-control form-control-sm" value="{{ $end->format('Y-m-d') }}">
            </div>
            <div class="col-12 col-md-3 d-flex gap-1">
                <button type="submit" class="btn btn-primary-custom btn-sm w-100" title="Terapkan Filter"><i class="bi bi-filter"></i> Filter</button>
                <a href="{{ route('reports.sales-by-turnover') }}" class="btn btn-light border btn-sm" title="Reset"><i class="bi bi-arrow-counterclockwise"></i></a>
            </div>
        </form>
    </div>

    <!-- Summary KPI Cards (Hanya di Layar Web) -->
    <div class="row g-3 mb-4 d-print-none">
        <div class="col-6 col-md-3">
            <div class="card card-custom p-3 bg-white">
                <small class="text-muted d-block">Grand Total Omset Bersih</small>
                <h4 class="fw-bold text-primary mb-0">Rp {{ number_format($summary['total_grand_total'], 0, ',', '.') }}</h4>
                <small class="text-muted" style="font-size: 0.75rem;">Total penerimaan periode ini</small>
            </div>
        </div>
        <div class="col-6 col-md-3">
            <div class="card card-custom p-3 bg-white">
                <small class="text-muted d-block">Total Transaksi / Nota</small>
                <h4 class="fw-bold text-dark mb-0">{{ number_format($summary['total_transactions'], 0, ',', '.') }} Nota</h4>
                <small class="text-muted" style="font-size: 0.75rem;">Tersebar dalam {{ $summary['active_days'] }} hari penjualan</small>
            </div>
        </div>
        <div class="col-6 col-md-3">
            <div class="card card-custom p-3 bg-white">
                <small class="text-muted d-block">Rata-rata Omset Harian</small>
                <h4 class="fw-bold text-success mb-0">Rp {{ number_format($summary['avg_daily_turnover'], 0, ',', '.') }}</h4>
                <small class="text-muted" style="font-size: 0.75rem;">Omset rata-rata per hari aktif</small>
            </div>
        </div>
        <div class="col-6 col-md-3">
            <div class="card card-custom p-3 bg-white">
                <small class="text-muted d-block">Rata-rata per Nota (AOV)</small>
                <h4 class="fw-bold text-info mb-0">Rp {{ number_format($summary['avg_basket_size'], 0, ',', '.') }}</h4>
                <small class="text-muted" style="font-size: 0.75rem;">Nilai rata-rata per keranjang transaksi</small>
            </div>
        </div>
    </div>

    <!-- Ringkasan Format Tabel Cetak (Khusus Print) -->
    <div class="d-none d-print-block mb-2">
        <table>
            <thead>
                <tr>
                    <th style="width: 25%;">Grand Total Omset</th>
                    <th style="width: 25%;">Total Transaksi</th>
                    <th style="width: 25%;">Rata-rata Omset Harian</th>
                    <th style="width: 25%;">Rata-rata Nilai per Nota</th>
                </tr>
            </thead>
            <tbody>
                <tr>
                    <td class="fw-bold text-primary">Rp {{ number_format($summary['total_grand_total'], 0, ',', '.') }}</td>
                    <td class="fw-bold">{{ number_format($summary['total_transactions'], 0, ',', '.') }} Nota ({{ $summary['active_days'] }} Hari)</td>
                    <td class="fw-bold">Rp {{ number_format($summary['avg_daily_turnover'], 0, ',', '.') }} / hari</td>
                    <td class="fw-bold">Rp {{ number_format($summary['avg_basket_size'], 0, ',', '.') }} / nota</td>
                </tr>
            </tbody>
        </table>
    </div>

    <!-- Turnovers Table -->
    <div class="card card-custom">
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0">
                <thead class="table-light small">
                    <tr>
                        <th style="width: 4%;" class="text-center">#</th>
                        <th style="width: 13%;">Tanggal</th>
                        <th style="width: 10%;" class="text-center">Jumlah Nota</th>
                        <th style="width: 12%;" class="text-end">Subtotal Produk</th>
                        <th style="width: 10%;" class="text-end">Diskon</th>
                        <th style="width: 10%;" class="text-end">Retur</th>
                        <th style="width: 9%;" class="text-end">Ongkir</th>
                        <th style="width: 9%;" class="text-end">Pajak (PPN)</th>
                        <th style="width: 12%;" class="text-end">Grand Total Bersih</th>
                        <th style="width: 11%;" class="text-end">Rata-rata / Nota</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($turnovers as $idx => $t)
                        @php
                            $avgPerNota = $t->total_transactions > 0 ? ($t->total_grand_total / $t->total_transactions) : 0;
                            $tDate = \Carbon\Carbon::parse($t->date);
                        @endphp
                        <tr>
                            <td class="text-center">{{ $idx + 1 }}</td>
                            <td class="fw-bold text-dark">
                                <button
                                    type="button"
                                    class="btn btn-link p-0 text-start text-decoration-none fw-bold text-primary d-print-none"
                                    data-date="{{ $t->date }}"
                                    data-date-label="{{ $tDate->translatedFormat('d F Y') }}"
                                    onclick="openDailyTurnoverModal(this)"
                                    title="Klik untuk melihat detail transaksi tanggal {{ $tDate->translatedFormat('d F Y') }}"
                                >
                                    <span class="text-decoration-underline">{{ $tDate->translatedFormat('d F Y') }}</span>
                                    <i class="bi bi-box-arrow-up-right ms-1" style="font-size: 0.72rem;"></i>
                                    <div class="small text-muted fw-normal">({{ $tDate->translatedFormat('l') }})</div>
                                </button>
                                <div class="d-none d-print-block">
                                    {{ $tDate->translatedFormat('d F Y') }}
                                    <div class="small text-muted fw-normal">({{ $tDate->translatedFormat('l') }})</div>
                                </div>
                            </td>
                            <td class="text-center fw-semibold">{{ $t->total_transactions }} Nota</td>
                            <td class="text-end">Rp {{ number_format($t->total_subtotal, 0, ',', '.') }}</td>
                            <td class="text-end text-danger">{{ $t->total_discount > 0 ? '-Rp ' . number_format($t->total_discount, 0, ',', '.') : '-' }}</td>
                            <td class="text-end text-danger">{{ ($t->total_returns ?? 0) > 0 ? '-Rp ' . number_format($t->total_returns, 0, ',', '.') : '-' }}</td>
                            <td class="text-end text-info">{{ $t->total_shipping > 0 ? '+Rp ' . number_format($t->total_shipping, 0, ',', '.') : '-' }}</td>
                            <td class="text-end text-muted">{{ $t->total_tax > 0 ? 'Rp ' . number_format($t->total_tax, 0, ',', '.') : '-' }}</td>
                            <td class="text-end fw-bold text-primary">Rp {{ number_format($t->total_grand_total, 0, ',', '.') }}</td>
                            <td class="text-end fw-semibold text-secondary">Rp {{ number_format($avgPerNota, 0, ',', '.') }}</td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="10" class="text-center py-5 text-muted">Belum ada perolehan omset pada periode ini.</td>
                        </tr>
                    @endforelse
                </tbody>
                <tfoot class="table-light fw-bold">
                    <tr>
                        <td colspan="2" class="text-end">TOTAL KESELURUHAN OMSET:</td>
                        <td class="text-center">{{ number_format($summary['total_transactions'], 0, ',', '.') }} Nota</td>
                        <td class="text-end">Rp {{ number_format($summary['total_subtotal'], 0, ',', '.') }}</td>
                        <td class="text-end text-danger">-Rp {{ number_format($summary['total_discount'], 0, ',', '.') }}</td>
                        <td class="text-end text-danger">-Rp {{ number_format($summary['total_returns'] ?? 0, 0, ',', '.') }}</td>
                        <td class="text-end text-info">+Rp {{ number_format($summary['total_shipping'], 0, ',', '.') }}</td>
                        <td class="text-end">Rp {{ number_format($summary['total_tax'], 0, ',', '.') }}</td>
                        <td class="text-end text-primary">Rp {{ number_format($summary['total_grand_total'], 0, ',', '.') }}</td>
                        <td class="text-end">Rp {{ number_format($summary['avg_basket_size'], 0, ',', '.') }}</td>
                    </tr>
                </tfoot>
            </table>
        </div>
    </div>

    <!-- Signature Block (Khusus Print) -->
    <div class="d-none d-print-block mt-4">
        <table style="width: 100%; border: none;">
            <tr style="border: none;">
                <td style="width: 50%; border: none; text-align: center; padding-top: 20px;">
                    <p style="margin-bottom: 50px;">Disiapkan Oleh,</p>
                    <p class="fw-bold mb-0" style="text-decoration: underline;">{{ auth()->user()->name }}</p>
                    <small style="color: #666;">Bagian Kasir / Keuangan</small>
                </td>
                <td style="width: 50%; border: none; text-align: center; padding-top: 20px;">
                    <p style="margin-bottom: 50px;">Mengetahui & Menyetujui,</p>
                    <p class="fw-bold mb-0" style="text-decoration: underline;">( .................................................. )</p>
                    <small style="color: #666;">Owner / Manajer Toko</small>
                </td>
            </tr>
        </table>
    </div>
</div>

<!-- Modal Detail Penjualan per Tanggal -->
<div class="modal fade d-print-none" id="dailyTurnoverModal" tabindex="-1" aria-labelledby="dailyTurnoverModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-xl modal-dialog-centered modal-dialog-scrollable">
        <div class="modal-content rounded-4 border-0 shadow">
            <div class="modal-header border-bottom flex-wrap gap-2">
                <div class="me-auto">
                    <h6 class="modal-title fw-bold mb-0" id="dailyTurnoverModalLabel">
                        <i class="bi bi-receipt-cutoff text-primary me-1"></i> Detail Penjualan
                    </h6>
                    <small class="text-muted" id="dailyTurnoverModalSub">Rincian pelanggan, barang yang dibeli, dan nominal transaksi pada tanggal terpilih</small>
                </div>
                <div class="d-flex align-items-center gap-2 ms-auto">
                    <a href="#" id="btnExportTurnoverDetailExcel" class="btn btn-sm btn-outline-success rounded-pill px-3 text-nowrap">
                        <i class="bi bi-file-earmark-excel me-1"></i> Excel
                    </a>
                    <a href="#" id="btnExportTurnoverDetailPdf" class="btn btn-sm btn-outline-danger rounded-pill px-3 text-nowrap">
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
                                <th style="width: 170px;">No. Nota &amp; Jam</th>
                                <th style="width: 185px;">Nama Customer</th>
                                <th>Barang yang Dibeli</th>
                                <th style="width: 130px;" class="text-center">Metode / Status</th>
                                <th style="width: 145px;" class="text-end">Nominal</th>
                            </tr>
                        </thead>
                        <tbody id="dailyTurnoverModalBody">
                            <!-- Diisi via JS -->
                        </tbody>
                        <tfoot class="table-light fw-bold">
                            <tr>
                                <td colspan="5" class="text-end">TOTAL NOMINAL TANGGAL INI:</td>
                                <td class="text-end text-primary" id="dailyTurnoverModalTotal">Rp0</td>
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
    $canViewSales = auth()->user()->hasPermission('sales.view') || auth()->user()->hasPermission('pos.access');
    $salesByDatePayload = [];

    foreach (($salesByDate ?? []) as $dKey => $saleList) {
        $salesByDatePayload[$dKey] = collect($saleList)->map(function ($sale) use ($canViewSales) {
            $returnedAmount = (float) $sale->returns->where('refund_method', '!=', 'none')->sum('total_refund');
            $grossTotal = (float) $sale->grand_total;
            $netTotal = max(0.0, $grossTotal - $returnedAmount);

            $paymentMethod = strtoupper((string) ($sale->payment_method ?? 'cash'));
            $paymentStatus = strtolower((string) ($sale->payment_status ?? 'paid'));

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
                'time' => $sale->transaction_date ? $sale->transaction_date->format('H:i') : '-',
                'sale_url' => $canViewSales ? route('sales.show', ['sale' => $sale->id], false) : null,
                'cashier_name' => $sale->user?->name ?? 'Admin',
                'customer_name' => $sale->customer?->name ?? 'Pelanggan Umum',
                'customer_phone' => $sale->customer?->phone ?? '',
                'customer_level' => $sale->customer?->member_level ? strtoupper($sale->customer->member_level) : '',
                'payment_method' => $paymentMethod,
                'payment_status' => $paymentStatus,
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
    const dailyTurnoverMap = @json($salesByDatePayload);

    function escapeTurnoverHtml(str) {
        const div = document.createElement('div');
        div.textContent = str ?? '';
        return div.innerHTML;
    }

    function formatTurnoverRupiah(val) {
        return 'Rp' + new Intl.NumberFormat('id-ID').format(Math.round(Number(val) || 0));
    }

    function formatTurnoverQty(val) {
        const num = Number(val) || 0;
        if (Number.isInteger(num)) {
            return new Intl.NumberFormat('id-ID').format(num);
        }
        return new Intl.NumberFormat('id-ID', { minimumFractionDigits: 0, maximumFractionDigits: 3 }).format(num);
    }

    function getTurnoverPaymentStatusBadge(status) {
        if (status === 'paid') {
            return '<span class="badge bg-success-subtle text-success border border-success-subtle">Lunas</span>';
        }
        if (status === 'partial') {
            return '<span class="badge bg-warning-subtle text-warning-emphasis border border-warning-subtle">Sebagian</span>';
        }
        return '<span class="badge bg-danger-subtle text-danger border border-danger-subtle">Belum Lunas</span>';
    }

    function openDailyTurnoverModal(btn) {
        const dateKey = btn.getAttribute('data-date');
        const dateLabel = btn.getAttribute('data-date-label') || dateKey;
        const rows = dailyTurnoverMap[dateKey] || [];

        document.getElementById('dailyTurnoverModalLabel').innerHTML =
            `<i class="bi bi-receipt-cutoff text-primary me-1"></i> Detail Penjualan — ${escapeTurnoverHtml(dateLabel)}`;
        document.getElementById('dailyTurnoverModalSub').textContent =
            `${rows.length} transaksi selesai pada tanggal ${dateLabel}`;

        const tbody = document.getElementById('dailyTurnoverModalBody');
        const totalEl = document.getElementById('dailyTurnoverModalTotal');

        if (rows.length === 0) {
            tbody.innerHTML = '<tr><td colspan="6" class="text-center py-4 text-muted">Tidak ada detail transaksi pada tanggal ini.</td></tr>';
            totalEl.textContent = 'Rp0';
        } else {
            let grandTotal = 0;
            tbody.innerHTML = rows.map((sale, idx) => {
                grandTotal += Number(sale.net_total) || 0;

                const invoiceHtml = sale.sale_url
                    ? `<a href="${escapeTurnoverHtml(sale.sale_url)}" class="fw-semibold font-monospace text-decoration-none">${escapeTurnoverHtml(sale.invoice_number)}</a>`
                    : `<span class="fw-semibold font-monospace text-dark">${escapeTurnoverHtml(sale.invoice_number)}</span>`;

                const customerMeta = [];
                if (sale.customer_level) {
                    customerMeta.push(`<span class="badge bg-info-subtle text-info-emphasis border border-info-subtle">${escapeTurnoverHtml(sale.customer_level)}</span>`);
                }
                if (sale.customer_phone) {
                    customerMeta.push(`<span class="text-muted">${escapeTurnoverHtml(sale.customer_phone)}</span>`);
                }
                const customerMetaHtml = customerMeta.length > 0
                    ? `<div class="mt-1 d-flex flex-wrap align-items-center gap-1" style="font-size: 0.72rem;">${customerMeta.join(' ')}</div>`
                    : '';

                const itemsListHtml = (sale.items || []).map(item => {
                    const discText = item.discount > 0
                        ? ` <span class="text-danger">(diskon -${formatTurnoverRupiah(item.discount)})</span>`
                        : '';
                    return `
                        <li class="mb-1">
                            <span class="fw-semibold text-dark">${escapeTurnoverHtml(item.name)}</span>
                            <span class="text-muted">(${formatTurnoverQty(item.qty)} ${escapeTurnoverHtml(item.unit)} &times; ${formatTurnoverRupiah(item.price)})</span>${discText}
                            <span class="fw-semibold text-nowrap float-end ms-2">${formatTurnoverRupiah(item.subtotal)}</span>
                        </li>
                    `;
                }).join('');

                const extras = [];
                if (sale.discount_amount > 0) {
                    extras.push(`<span class="text-danger">Diskon Nota: -${formatTurnoverRupiah(sale.discount_amount)}</span>`);
                }
                if (sale.voucher_discount > 0) {
                    const vCode = sale.voucher_code ? ` (${escapeTurnoverHtml(sale.voucher_code)})` : '';
                    extras.push(`<span class="text-success">Voucher${vCode}: -${formatTurnoverRupiah(sale.voucher_discount)}</span>`);
                }
                if (sale.shipping_cost > 0) {
                    extras.push(`<span class="text-info">Ongkir: +${formatTurnoverRupiah(sale.shipping_cost)}</span>`);
                }
                if (sale.tax_amount > 0) {
                    extras.push(`<span class="text-muted">PPN: ${formatTurnoverRupiah(sale.tax_amount)}</span>`);
                }
                const extrasHtml = extras.length > 0
                    ? `<div class="mt-1 pt-1 border-top d-flex flex-wrap gap-2" style="font-size: 0.72rem;">${extras.join(' &bull; ')}</div>`
                    : '';

                const nominalHtml = sale.returned_amount > 0
                    ? `
                        <div class="fw-bold text-primary text-nowrap">${formatTurnoverRupiah(sale.net_total)}</div>
                        <div class="text-muted text-decoration-line-through text-nowrap" style="font-size: 0.72rem;">${formatTurnoverRupiah(sale.gross_total)}</div>
                        <div class="text-danger text-nowrap" style="font-size: 0.72rem;">Retur -${formatTurnoverRupiah(sale.returned_amount)}</div>
                    `
                    : `<div class="fw-bold text-primary text-nowrap">${formatTurnoverRupiah(sale.net_total)}</div>`;

                return `
                    <tr>
                        <td class="text-center text-muted">${idx + 1}</td>
                        <td>
                            <div>${invoiceHtml}</div>
                            <div class="text-muted" style="font-size: 0.72rem;"><i class="bi bi-clock me-1"></i>${escapeTurnoverHtml(sale.time)} &bull; ${escapeTurnoverHtml(sale.cashier_name)}</div>
                        </td>
                        <td>
                            <div class="fw-semibold text-dark">${escapeTurnoverHtml(sale.customer_name)}</div>
                            ${customerMetaHtml}
                        </td>
                        <td>
                            ${itemsListHtml ? `<ul class="list-unstyled mb-0 pe-1">${itemsListHtml}</ul>` : '<span class="text-muted">-</span>'}
                            ${extrasHtml}
                        </td>
                        <td class="text-center">
                            <div><span class="badge bg-light text-dark border">${escapeTurnoverHtml(sale.payment_method)}</span></div>
                            <div class="mt-1">${getTurnoverPaymentStatusBadge(sale.payment_status)}</div>
                        </td>
                        <td class="text-end">${nominalHtml}</td>
                    </tr>
                `;
            }).join('');

            totalEl.textContent = formatTurnoverRupiah(grandTotal);
        }

        const baseExportUrl = @json(route('reports.sales-by-turnover.detail.export', [], false));
        const excelBtn = document.getElementById('btnExportTurnoverDetailExcel');
        const pdfBtn = document.getElementById('btnExportTurnoverDetailPdf');
        if (excelBtn && pdfBtn) {
            excelBtn.href = `${baseExportUrl}?date=${encodeURIComponent(dateKey)}&format=excel`;
            pdfBtn.href = `${baseExportUrl}?date=${encodeURIComponent(dateKey)}&format=pdf`;
            excelBtn.classList.toggle('disabled', rows.length === 0);
            pdfBtn.classList.toggle('disabled', rows.length === 0);
        }

        const modal = bootstrap.Modal.getOrCreateInstance(document.getElementById('dailyTurnoverModal'));
        modal.show();
    }
</script>
@endpush
@endsection
