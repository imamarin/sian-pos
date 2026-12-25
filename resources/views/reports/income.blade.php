@extends('layouts.app')

@section('title', 'Laporan Pendapatan')

@section('content')
<div class="container-fluid px-0">
    @include('reports.partials.nav')

    <div class="d-flex flex-column flex-md-row justify-content-between align-items-md-center gap-3 mb-4 d-print-none">
        <div>
            <h4 class="fw-bold mb-1">Laporan Pendapatan Harian</h4>
            <p class="text-muted small mb-0">Rekapitulasi penjualan, pembayaran real kios (Cash, TF, QRIS), piutang (Credit), modal (HPP), dan laba kotor harian</p>
        </div>
        <div class="d-flex gap-2">
            <a href="{{ route('reports.income.excel', request()->all()) }}" class="btn btn-outline-success btn-sm rounded-pill px-3 shadow-sm d-flex align-items-center gap-1">
                <i class="bi bi-file-earmark-excel"></i> Export Excel
            </a>
            <a href="{{ route('reports.income.pdf', request()->all()) }}" class="btn btn-outline-danger btn-sm rounded-pill px-3 shadow-sm d-flex align-items-center gap-1">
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
            <h4 style="margin: 0; font-weight: bold; text-decoration: underline; text-transform: uppercase;">LAPORAN PENDAPATAN</h4>
            <div style="font-size: 9pt; color: #555; margin-top: 3px;">
                Periode: <strong>{{ $start->format('d-m-Y') }}</strong> s/d <strong>{{ $end->format('d-m-Y') }}</strong>
            </div>
        </div>
    </div>

    <!-- Filter Card (Hanya di Layar Web) -->
    <div class="card card-custom p-3 mb-4 d-print-none">
        <form method="GET" action="{{ route('reports.income') }}" class="row g-2 align-items-end">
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
                <a href="{{ route('reports.income') }}" class="btn btn-light border btn-sm" title="Reset"><i class="bi bi-arrow-counterclockwise"></i></a>
            </div>
        </form>
    </div>

    <!-- Summary KPI Cards (Hanya di Layar Web) -->
    @php
        $detailPeriodParams = [
            'period' => $period,
            'start_date' => $start->format('Y-m-d'),
            'end_date' => $end->format('Y-m-d'),
        ];
    @endphp
    <div class="row g-3 mb-4 d-print-none">
        <div class="col-6 col-lg-3">
            <a href="{{ route('reports.income.detail', array_merge(['type' => 'sales'], $detailPeriodParams)) }}"
               class="text-decoration-none d-block h-100 income-kpi-card-link"
               title="Klik untuk melihat daftar detail transaksi penjualan periode ini">
                <div class="card card-custom p-3 bg-white h-100 border-start border-4 border-primary">
                    <div class="d-flex justify-content-between align-items-start gap-1">
                        <small class="text-muted d-block">Total Penjualan (Omset)</small>
                        <i class="bi bi-box-arrow-up-right text-primary small"></i>
                    </div>
                    <h4 class="fw-bold text-primary mb-0">Rp{{ number_format($summary['total_penjualan'], 0, ',', '.') }}</h4>
                    <small class="text-muted d-block" style="font-size: 0.75rem;">{{ number_format($summary['total_transactions'], 0, ',', '.') }} nota dalam {{ $summary['total_days'] }} hari aktif</small>
                    @if(($summary['total_voucher_discount'] ?? 0) > 0)
                        <small class="text-info-emphasis d-block" style="font-size: 0.7rem;">Info Voucher (terpisah): Rp{{ number_format($summary['total_voucher_discount'], 0, ',', '.') }}</small>
                    @endif
                </div>
            </a>
        </div>
        <div class="col-6 col-lg-3">
            <a href="{{ route('reports.income.detail', array_merge(['type' => 'real-payment'], $detailPeriodParams)) }}"
               class="text-decoration-none d-block h-100 income-kpi-card-link"
               title="Klik untuk melihat daftar detail pembayaran real kios (Cash, TF, QRIS &amp; Pelunasan)">
                <div class="card card-custom p-3 bg-white h-100 border-start border-4 border-success">
                    <div class="d-flex justify-content-between align-items-start gap-1">
                        <small class="text-muted d-block">Pembayaran Real Kios</small>
                        <i class="bi bi-box-arrow-up-right text-success small"></i>
                    </div>
                    <h4 class="fw-bold text-success mb-0">Rp{{ number_format($summary['total_pembayaran_real_kios'], 0, ',', '.') }}</h4>
                    <small class="text-muted" style="font-size: 0.75rem;">
                        Cash + TF + QRIS diterima
                        @if($summary['total_debt_repayment'] > 0)
                            (termasuk pelunasan Rp{{ number_format($summary['total_debt_repayment'], 0, ',', '.') }})
                        @endif
                    </small>
                </div>
            </a>
        </div>
        <div class="col-6 col-lg-3">
            <a href="{{ route('reports.income.detail', array_merge(['type' => 'credit'], $detailPeriodParams)) }}"
               class="text-decoration-none d-block h-100 income-kpi-card-link"
               title="Klik untuk melihat daftar detail transaksi credit / piutang baru periode ini">
                <div class="card card-custom p-3 bg-white h-100 border-start border-4 border-danger">
                    <div class="d-flex justify-content-between align-items-start gap-1">
                        <small class="text-muted d-block">Total Credit (Piutang Baru)</small>
                        <i class="bi bi-box-arrow-up-right text-danger small"></i>
                    </div>
                    <h4 class="fw-bold text-danger mb-0">Rp{{ number_format($summary['total_credit'], 0, ',', '.') }}</h4>
                    <small class="text-muted" style="font-size: 0.75rem;">Akumulasi piutang transaksi periode ini</small>
                </div>
            </a>
        </div>
        <div class="col-6 col-lg-3">
            <div class="card card-custom p-3 bg-white h-100 border-start border-4 border-info">
                <small class="text-muted d-block">Total Laba Kotor</small>
                <h4 class="fw-bold text-info mb-0">Rp{{ number_format($summary['total_laba_kotor'], 0, ',', '.') }}</h4>
                <small class="text-muted" style="font-size: 0.75rem;">Modal (HPP): Rp{{ number_format($summary['total_modal'], 0, ',', '.') }} ({{ number_format($summary['gross_margin_percentage'], 1) }}%)</small>
            </div>
        </div>
    </div>
    <style>
        .income-kpi-card-link .card {
            transition: transform 0.15s ease, box-shadow 0.15s ease;
        }
        .income-kpi-card-link:hover .card {
            transform: translateY(-2px);
            box-shadow: 0 0.5rem 1rem rgba(15, 23, 42, 0.08) !important;
        }
    </style>

    <!-- Tabel Utama PENDAPATAN (Sesuai Format Spreadsheet) -->
    <div class="card card-custom overflow-hidden">
        <div class="text-center py-2 fw-bold border-bottom d-print-none" style="background-color: #f8fafc; font-size: 1.05rem; letter-spacing: 0.05em;">
            PENDAPATAN
        </div>
        <div class="table-responsive">
            <table class="table table-bordered table-hover align-middle mb-0" style="font-size: 0.875rem;">
                <thead>
                    <tr class="text-center align-middle" style="background-color: #3b7ddd; color: #ffffff;">
                        <th style="width: 4%; background-color: #3b7ddd; color: #fff;">NO</th>
                        <th style="width: 10%; background-color: #3b7ddd; color: #fff;">TANGGAL</th>
                        <th style="width: 11%; background-color: #3b7ddd; color: #fff;">PENJUALAN</th>
                        <th style="width: 12%; background-color: #3b7ddd; color: #fff;">PEMBAYARAN<br>REAL KIOS</th>
                        <th style="width: 10%; background-color: #3b7ddd; color: #fff;">CASH</th>
                        <th style="width: 10%; background-color: #3b7ddd; color: #fff;">TF</th>
                        <th style="width: 10%; background-color: #3b7ddd; color: #fff;">QRIS</th>
                        <th style="width: 10%; background-color: #3b7ddd; color: #fff;">CREDIT</th>
                        <th style="width: 11%; background-color: #3b7ddd; color: #fff;">MODAL</th>
                        <th style="width: 12%; background-color: #3b7ddd; color: #fff;">LABA KOTOR</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($records as $idx => $row)
                        @php
                            $rowDate = \Carbon\Carbon::parse($row->date);
                        @endphp
                        <tr>
                            <td class="text-center">{{ $idx + 1 }}</td>
                            <td class="text-center fw-semibold text-nowrap">
                                {{ $rowDate->format('d-m-Y') }}
                            </td>
                            <td class="text-end text-nowrap">
                                Rp{{ number_format($row->penjualan, 0, ',', '.') }}
                            </td>
                            <td class="text-end fw-semibold text-nowrap">
                                Rp{{ number_format($row->pembayaran_real_kios, 0, ',', '.') }}
                                @if($row->debt_repayment > 0)
                                    <div class="d-print-none mt-1">
                                        <button
                                            type="button"
                                            class="btn btn-link p-0 text-success text-decoration-none fw-normal d-inline-flex align-items-center gap-1"
                                            style="font-size: 0.72rem;"
                                            data-date="{{ $row->date }}"
                                            data-date-label="{{ $rowDate->format('d-m-Y') }}"
                                            onclick="openDailyRepaymentsModal(this)"
                                            title="Klik untuk melihat daftar pelunasan piutang tanggal {{ $rowDate->format('d-m-Y') }}"
                                        >
                                            <i class="bi bi-list-ul"></i>
                                            <span class="text-decoration-underline">+Pelunasan Rp{{ number_format($row->debt_repayment, 0, ',', '.') }}</span>
                                        </button>
                                    </div>
                                @endif
                            </td>
                            <td class="text-end text-nowrap">
                                {{ $row->cash > 0 ? 'Rp' . number_format($row->cash, 0, ',', '.') : '' }}
                            </td>
                            <td class="text-end text-nowrap">
                                {{ $row->tf > 0 ? 'Rp' . number_format($row->tf, 0, ',', '.') : '' }}
                            </td>
                            <td class="text-end text-nowrap">
                                {{ $row->qris > 0 ? 'Rp' . number_format($row->qris, 0, ',', '.') : '' }}
                            </td>
                            <td class="text-end text-nowrap text-danger">
                                {{ $row->credit > 0 ? 'Rp' . number_format($row->credit, 0, ',', '.') : '' }}
                            </td>
                            <td class="text-end text-nowrap">
                                Rp{{ number_format($row->modal, 0, ',', '.') }}
                            </td>
                            <td class="text-end fw-bold text-nowrap {{ $row->laba_kotor >= 0 ? 'text-success' : 'text-danger' }}">
                                Rp{{ number_format($row->laba_kotor, 0, ',', '.') }}
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="10" class="text-center py-5 text-muted">
                                Belum ada data transaksi pendapatan pada periode ini.
                            </td>
                        </tr>
                    @endforelse
                </tbody>
                @if($records->count() > 0)
                <tfoot class="table-light fw-bold">
                    <tr>
                        <td colspan="2" class="text-center">TOTAL</td>
                        <td class="text-end text-nowrap">Rp{{ number_format($summary['total_penjualan'], 0, ',', '.') }}</td>
                        <td class="text-end text-nowrap">Rp{{ number_format($summary['total_pembayaran_real_kios'], 0, ',', '.') }}</td>
                        <td class="text-end text-nowrap">{{ $summary['total_cash'] > 0 ? 'Rp' . number_format($summary['total_cash'], 0, ',', '.') : '-' }}</td>
                        <td class="text-end text-nowrap">{{ $summary['total_tf'] > 0 ? 'Rp' . number_format($summary['total_tf'], 0, ',', '.') : '-' }}</td>
                        <td class="text-end text-nowrap">{{ $summary['total_qris'] > 0 ? 'Rp' . number_format($summary['total_qris'], 0, ',', '.') : '-' }}</td>
                        <td class="text-end text-nowrap text-danger">{{ $summary['total_credit'] > 0 ? 'Rp' . number_format($summary['total_credit'], 0, ',', '.') : '-' }}</td>
                        <td class="text-end text-nowrap">Rp{{ number_format($summary['total_modal'], 0, ',', '.') }}</td>
                        <td class="text-end text-nowrap text-success">Rp{{ number_format($summary['total_laba_kotor'], 0, ',', '.') }}</td>
                    </tr>
                </tfoot>
                @endif
            </table>
        </div>
    </div>

    <!-- Keterangan Rumus (Hanya di Layar Web) -->
    <div class="card card-custom p-3 mt-3 bg-light border-0 d-print-none">
        <div class="small text-muted">
            <strong><i class="bi bi-info-circle me-1"></i> Keterangan Perhitungan:</strong>
            <ul class="mb-0 mt-1 ps-3">
                <li><strong>PENJUALAN:</strong> Total nilai nota penjualan selesai pada tanggal tersebut (termasuk penjualan tunai, non-tunai, maupun kasbon/piutang).</li>
                <li><strong>PEMBAYARAN REAL KIOS:</strong> Total uang riil yang masuk ke toko pada tanggal tersebut (<code>CASH + TF + QRIS</code>), termasuk uang muka (DP) kasbon dan cicilan/pelunasan piutang pelanggan yang dibayarkan di tanggal tersebut.</li>
                <li><strong>CREDIT:</strong> Nilai piutang pelanggan baru yang belum terbayar pada tanggal transaksi penjualan terjadi (<code>Penjualan Kasbon - DP Awal</code>).</li>
                <li><strong>MODAL &amp; LABA KOTOR:</strong> <code>MODAL</code> adalah total Harga Pokok Penjualan (HPP) dari barang yang terjual di tanggal tersebut, sedangkan <code>LABA KOTOR = PENJUALAN - MODAL</code>.</li>
            </ul>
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

<!-- Modal Daftar Pelunasan Piutang per Tanggal -->
<div class="modal fade d-print-none" id="dailyRepaymentsModal" tabindex="-1" aria-labelledby="dailyRepaymentsModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-xl modal-dialog-centered modal-dialog-scrollable">
        <div class="modal-content rounded-4 border-0 shadow">
            <div class="modal-header border-bottom flex-wrap gap-2">
                <div class="me-auto">
                    <h6 class="modal-title fw-bold mb-0" id="dailyRepaymentsModalLabel">
                        <i class="bi bi-cash-coin text-success me-1"></i> Daftar Pelunasan Piutang
                    </h6>
                    <small class="text-muted" id="dailyRepaymentsModalSub">Rincian pembayaran/cicilan piutang pelanggan yang masuk pada tanggal terpilih</small>
                </div>
                <div class="d-flex align-items-center gap-2 ms-auto">
                    <a href="#" id="btnExportDailyRepaymentsExcel" class="btn btn-sm btn-outline-success rounded-pill px-3 text-nowrap">
                        <i class="bi bi-file-earmark-excel me-1"></i> Excel
                    </a>
                    <a href="#" id="btnExportDailyRepaymentsPdf" class="btn btn-sm btn-outline-danger rounded-pill px-3 text-nowrap">
                        <i class="bi bi-file-earmark-pdf me-1"></i> PDF
                    </a>
                    <button type="button" class="btn-close m-0 ms-1" data-bs-dismiss="modal" aria-label="Tutup"></button>
                </div>
            </div>
            <div class="modal-body p-0">
                <div class="table-responsive">
                    <table class="table table-hover align-middle mb-0 small">
                        <thead class="table-light">
                            <tr>
                                <th style="width: 40px;" class="text-center">#</th>
                                <th style="width: 155px;">No. Kwitansi &amp; Jam</th>
                                <th style="width: 170px;">Pelanggan</th>
                                <th style="width: 95px;" class="text-center">Metode</th>
                                <th>Nota yang Dilunasi / Catatan</th>
                                <th style="width: 120px;">Petugas</th>
                                <th style="width: 130px;" class="text-end">Total Bayar</th>
                                <th style="width: 95px;" class="text-center">Aksi</th>
                            </tr>
                        </thead>
                        <tbody id="dailyRepaymentsModalBody">
                            <!-- Diisi via JS -->
                        </tbody>
                        <tfoot class="table-light fw-bold">
                            <tr>
                                <td colspan="6" class="text-end">TOTAL PELUNASAN TANGGAL INI:</td>
                                <td class="text-end text-success" id="dailyRepaymentsModalTotal">Rp0</td>
                                <td></td>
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
    $canManageReceivables = auth()->user()->hasPermission('receivables.manage');
    $canViewSales = auth()->user()->hasPermission('sales.view') || auth()->user()->hasPermission('pos.access');
    $repaymentsByDatePayload = [];

    foreach (($repaymentsByDate ?? []) as $dKey => $pmtList) {
        $repaymentsByDatePayload[$dKey] = collect($pmtList)->map(function ($pmt) use ($canManageReceivables, $canViewSales) {
            return [
                'id' => $pmt->id,
                'payment_number' => $pmt->payment_number,
                'time' => $pmt->payment_date ? $pmt->payment_date->format('H:i') : '-',
                'customer_name' => $pmt->customer?->name ?? 'Pelanggan',
                'customer_code' => $pmt->customer?->code ?? '',
                'customer_url' => ($canManageReceivables && $pmt->customer_id)
                    ? route('receivables.show', ['customer' => $pmt->customer_id], false)
                    : null,
                'payment_method' => strtoupper((string) ($pmt->payment_method ?? 'cash')),
                'total_paid' => (float) $pmt->total_paid,
                'notes' => $pmt->notes ?? '',
                'user_name' => $pmt->user?->name ?? 'Admin',
                'receipt_url' => $canManageReceivables
                    ? route('receivables.payment.receipt', ['payment' => $pmt->id], false)
                    : null,
                'proof_url' => ($canManageReceivables && $pmt->payment_proof)
                    ? route('receivables.payment.proof', ['payment' => $pmt->id], false)
                    : null,
                'proof_is_pdf' => $pmt->isPaymentProofPdf(),
                'allocations' => $pmt->allocations->map(function ($alloc) use ($canViewSales) {
                    return [
                        'invoice_number' => $alloc->sale?->invoice_number ?? ('#' . $alloc->sale_id),
                        'amount' => (float) $alloc->amount,
                        'sale_url' => ($canViewSales && $alloc->sale_id)
                            ? route('sales.show', ['sale' => $alloc->sale_id], false)
                            : null,
                    ];
                })->values()->all(),
            ];
        })->values()->all();
    }
@endphp

@push('scripts')
<script>
    const dailyRepaymentsMap = @json($repaymentsByDatePayload);

    function escapeIncomeHtml(str) {
        const div = document.createElement('div');
        div.textContent = str ?? '';
        return div.innerHTML;
    }

    function formatIncomeRupiah(val) {
        return 'Rp' + new Intl.NumberFormat('id-ID').format(Math.round(Number(val) || 0));
    }

    function openDailyRepaymentsModal(btn) {
        const dateKey = btn.getAttribute('data-date');
        const dateLabel = btn.getAttribute('data-date-label') || dateKey;
        const rows = dailyRepaymentsMap[dateKey] || [];

        document.getElementById('dailyRepaymentsModalLabel').innerHTML =
            `<i class="bi bi-cash-coin text-success me-1"></i> Daftar Pelunasan Piutang — ${escapeIncomeHtml(dateLabel)}`;
        document.getElementById('dailyRepaymentsModalSub').textContent =
            `${rows.length} transaksi pelunasan / cicilan piutang pelanggan pada tanggal ${dateLabel}`;

        const tbody = document.getElementById('dailyRepaymentsModalBody');
        const totalEl = document.getElementById('dailyRepaymentsModalTotal');

        if (rows.length === 0) {
            tbody.innerHTML = '<tr><td colspan="8" class="text-center py-4 text-muted">Tidak ada rincian pelunasan piutang pada tanggal ini.</td></tr>';
            totalEl.textContent = 'Rp0';
        } else {
            let grandTotal = 0;
            tbody.innerHTML = rows.map((pmt, idx) => {
                grandTotal += Number(pmt.total_paid) || 0;

                const customerHtml = pmt.customer_url
                    ? `<a href="${pmt.customer_url}" class="fw-semibold text-dark text-decoration-none">${escapeIncomeHtml(pmt.customer_name)}</a>`
                    : `<span class="fw-semibold text-dark">${escapeIncomeHtml(pmt.customer_name)}</span>`;

                const customerCodeHtml = pmt.customer_code
                    ? `<div class="text-muted font-monospace" style="font-size: 0.7rem;">${escapeIncomeHtml(pmt.customer_code)}</div>`
                    : '';

                const allocsHtml = (pmt.allocations || []).map(a => {
                    const invHtml = a.sale_url
                        ? `<a href="${a.sale_url}" class="font-monospace text-decoration-none">${escapeIncomeHtml(a.invoice_number)}</a>`
                        : `<span class="font-monospace">${escapeIncomeHtml(a.invoice_number)}</span>`;
                    return `<div>${invHtml}: <strong class="text-dark">${formatIncomeRupiah(a.amount)}</strong></div>`;
                }).join('');

                const notesHtml = pmt.notes
                    ? `<div class="text-muted mt-1" style="font-size: 0.72rem;">Catatan: ${escapeIncomeHtml(pmt.notes)}</div>`
                    : '';

                let actionsHtml = '';
                if (pmt.proof_url) {
                    const proofIcon = pmt.proof_is_pdf
                        ? 'bi-file-earmark-pdf-fill text-danger'
                        : 'bi-image text-primary';
                    actionsHtml += `<a href="${pmt.proof_url}" target="_blank" class="btn btn-light border btn-sm py-0 px-2" title="Lihat Bukti Pembayaran"><i class="bi ${proofIcon}"></i></a>`;
                }
                if (pmt.receipt_url) {
                    actionsHtml += `<a href="${pmt.receipt_url}" target="_blank" class="btn btn-light border btn-sm py-0 px-2" title="Cetak Kwitansi"><i class="bi bi-printer"></i></a>`;
                }
                if (!actionsHtml) {
                    actionsHtml = '<span class="text-muted">-</span>';
                }

                return `
                    <tr>
                        <td class="text-center text-muted">${idx + 1}</td>
                        <td>
                            <div class="fw-bold font-monospace text-primary">${escapeIncomeHtml(pmt.payment_number)}</div>
                            <div class="text-muted" style="font-size: 0.72rem;"><i class="bi bi-clock me-1"></i>${escapeIncomeHtml(pmt.time)}</div>
                        </td>
                        <td>${customerHtml}${customerCodeHtml}</td>
                        <td class="text-center"><span class="badge bg-secondary-subtle text-secondary">${escapeIncomeHtml(pmt.payment_method)}</span></td>
                        <td>${allocsHtml || '<span class="text-muted">-</span>'}${notesHtml}</td>
                        <td class="text-muted">${escapeIncomeHtml(pmt.user_name)}</td>
                        <td class="text-end fw-bold text-success text-nowrap">${formatIncomeRupiah(pmt.total_paid)}</td>
                        <td class="text-center"><div class="d-inline-flex gap-1">${actionsHtml}</div></td>
                    </tr>
                `;
            }).join('');

            totalEl.textContent = formatIncomeRupiah(grandTotal);
        }

        const baseExportUrl = @json(route('reports.income.repayments.export', [], false));
        const excelBtn = document.getElementById('btnExportDailyRepaymentsExcel');
        const pdfBtn = document.getElementById('btnExportDailyRepaymentsPdf');
        if (excelBtn && pdfBtn) {
            excelBtn.href = `${baseExportUrl}?date=${encodeURIComponent(dateKey)}&format=excel`;
            pdfBtn.href = `${baseExportUrl}?date=${encodeURIComponent(dateKey)}&format=pdf`;
            excelBtn.classList.toggle('disabled', rows.length === 0);
            pdfBtn.classList.toggle('disabled', rows.length === 0);
        }

        const modalEl = document.getElementById('dailyRepaymentsModal');
        bootstrap.Modal.getOrCreateInstance(modalEl).show();
    }
</script>
@endpush
@endsection

