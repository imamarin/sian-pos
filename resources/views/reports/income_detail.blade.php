@extends('layouts.app')

@php
    $pageConfig = match ($type) {
        'real-payment' => [
            'title' => 'Detail Pembayaran Real Kios',
            'subtitle' => 'Rincian seluruh uang riil yang masuk ke toko (Cash, TF, QRIS) dari transaksi penjualan maupun pelunasan piutang pelanggan',
            'accent' => 'success',
            'icon' => 'bi-cash-stack',
        ],
        'credit' => [
            'title' => 'Detail Total Credit (Piutang Baru)',
            'subtitle' => 'Daftar transaksi penjualan kasbon/tempo yang membentuk nilai piutang baru pada periode terpilih',
            'accent' => 'danger',
            'icon' => 'bi-journal-bookmark-fill',
        ],
        default => [
            'title' => 'Detail Total Penjualan (Omset)',
            'subtitle' => 'Daftar seluruh nota penjualan selesai yang membentuk nilai omset, modal (HPP), dan laba kotor pada periode terpilih',
            'accent' => 'primary',
            'icon' => 'bi-receipt-cutoff',
        ],
    };

    $periodParams = [
        'period' => $period,
        'start_date' => $start->format('Y-m-d'),
        'end_date' => $end->format('Y-m-d'),
    ];
    $canViewSales = auth()->user()->hasPermission('sales.view') || auth()->user()->hasPermission('pos.access');
    $canManageReceivables = auth()->user()->hasPermission('receivables.manage');
@endphp

@section('title', $pageConfig['title'])

@section('content')
<div class="container-fluid px-0">
    @include('reports.partials.nav')

    <!-- Header -->
    <div class="d-flex flex-column flex-md-row justify-content-between align-items-md-center gap-3 mb-4 d-print-none">
        <div>
            <h4 class="fw-bold mb-1">
                <i class="bi {{ $pageConfig['icon'] }} text-{{ $pageConfig['accent'] }} me-2"></i>{{ $pageConfig['title'] }}
            </h4>
            <p class="text-muted small mb-0">{{ $pageConfig['subtitle'] }}</p>
        </div>
        <div class="d-flex flex-wrap gap-2">
            <button onclick="window.print()" class="btn btn-light border btn-sm rounded-pill px-3 shadow-sm d-flex align-items-center gap-1">
                <i class="bi bi-printer"></i> Print
            </button>
            <a href="{{ route('reports.income', $periodParams) }}" class="btn btn-outline-secondary btn-sm rounded-pill px-3 shadow-sm d-flex align-items-center gap-1">
                <i class="bi bi-arrow-left"></i> Kembali ke Laporan Pendapatan
            </a>
        </div>
    </div>

    <!-- Switcher 3 Kotak Detail -->
    <div class="row g-3 mb-4 d-print-none">
        <div class="col-12 col-md-4">
            <a href="{{ route('reports.income.detail', array_merge(['type' => 'sales'], $periodParams)) }}"
               class="text-decoration-none d-block h-100">
                <div class="card card-custom p-3 h-100 border-start border-4 border-primary {{ $type === 'sales' ? 'bg-primary bg-opacity-10 shadow-sm' : 'bg-white' }}">
                    <div class="d-flex justify-content-between align-items-center">
                        <small class="text-muted fw-semibold">Total Penjualan (Omset)</small>
                        @if($type === 'sales')
                            <span class="badge bg-primary rounded-pill">Aktif</span>
                        @endif
                    </div>
                    <h5 class="fw-bold text-primary mb-0 mt-1">Rp{{ number_format($summary['total_penjualan'], 0, ',', '.') }}</h5>
                    <small class="text-muted" style="font-size: 0.72rem;">{{ number_format($summary['total_transactions'], 0, ',', '.') }} nota penjualan</small>
                </div>
            </a>
        </div>
        <div class="col-12 col-md-4">
            <a href="{{ route('reports.income.detail', array_merge(['type' => 'real-payment'], $periodParams)) }}"
               class="text-decoration-none d-block h-100">
                <div class="card card-custom p-3 h-100 border-start border-4 border-success {{ $type === 'real-payment' ? 'bg-success bg-opacity-10 shadow-sm' : 'bg-white' }}">
                    <div class="d-flex justify-content-between align-items-center">
                        <small class="text-muted fw-semibold">Pembayaran Real Kios</small>
                        @if($type === 'real-payment')
                            <span class="badge bg-success rounded-pill">Aktif</span>
                        @endif
                    </div>
                    <h5 class="fw-bold text-success mb-0 mt-1">Rp{{ number_format($summary['total_pembayaran_real_kios'], 0, ',', '.') }}</h5>
                    <small class="text-muted" style="font-size: 0.72rem;">
                        Cash Rp{{ number_format($summary['total_cash'], 0, ',', '.') }} &bull;
                        TF Rp{{ number_format($summary['total_tf'], 0, ',', '.') }} &bull;
                        QRIS Rp{{ number_format($summary['total_qris'], 0, ',', '.') }}
                    </small>
                </div>
            </a>
        </div>
        <div class="col-12 col-md-4">
            <a href="{{ route('reports.income.detail', array_merge(['type' => 'credit'], $periodParams)) }}"
               class="text-decoration-none d-block h-100">
                <div class="card card-custom p-3 h-100 border-start border-4 border-danger {{ $type === 'credit' ? 'bg-danger bg-opacity-10 shadow-sm' : 'bg-white' }}">
                    <div class="d-flex justify-content-between align-items-center">
                        <small class="text-muted fw-semibold">Total Credit (Piutang Baru)</small>
                        @if($type === 'credit')
                            <span class="badge bg-danger rounded-pill">Aktif</span>
                        @endif
                    </div>
                    <h5 class="fw-bold text-danger mb-0 mt-1">Rp{{ number_format($summary['total_credit'], 0, ',', '.') }}</h5>
                    <small class="text-muted" style="font-size: 0.72rem;">{{ number_format($summary['credit_count'], 0, ',', '.') }} nota kasbon periode ini</small>
                </div>
            </a>
        </div>
    </div>

    <!-- Filter Periode -->
    <div class="card card-custom p-3 mb-4 d-print-none">
        <form method="GET" action="{{ route('reports.income.detail', ['type' => $type]) }}" class="row g-2 align-items-end">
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
                <button type="submit" class="btn btn-primary-custom btn-sm w-100"><i class="bi bi-filter me-1"></i> Terapkan</button>
                <a href="{{ route('reports.income.detail', ['type' => $type]) }}" class="btn btn-light border btn-sm" title="Reset"><i class="bi bi-arrow-counterclockwise"></i></a>
            </div>
        </form>
    </div>

    <!-- ========================= 1. DETAIL TOTAL PENJUALAN ========================= -->
    @if($type === 'sales')
        <div class="card card-custom overflow-hidden">
            <div class="card-header bg-white py-3 border-bottom d-flex justify-content-between align-items-center">
                <h6 class="fw-bold mb-0"><i class="bi bi-receipt text-primary me-2"></i>Daftar Nota Penjualan ({{ $start->format('d/m/Y') }} s/d {{ $end->format('d/m/Y') }})</h6>
                <span class="badge bg-primary-subtle text-primary border border-primary-subtle px-3 py-1 rounded-pill">
                    {{ $salesRows->count() }} Nota
                </span>
            </div>
            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0 small">
                    <thead class="table-light">
                        <tr>
                            <th style="width: 45px;" class="text-center">#</th>
                            <th>No. Nota &amp; Waktu</th>
                            <th>Pelanggan</th>
                            <th>Kasir</th>
                            <th class="text-center">Metode &amp; Status</th>
                            <th class="text-end">Nilai Produk</th>
                            <th class="text-end">Retur (-)</th>
                            <th class="text-end">Penjualan Bersih</th>
                            <th class="text-end">Modal (HPP)</th>
                            <th class="text-end">Laba Kotor</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($salesRows as $idx => $item)
                            @php $s = $item->sale; @endphp
                            <tr>
                                <td class="text-center text-muted">{{ $idx + 1 }}</td>
                                <td>
                                    @if($canViewSales)
                                        <a href="{{ route('sales.show', ['sale' => $s->id], false) }}" class="fw-bold font-monospace text-primary text-decoration-none">
                                            {{ $s->invoice_number }}
                                        </a>
                                    @else
                                        <span class="fw-bold font-monospace text-primary">{{ $s->invoice_number }}</span>
                                    @endif
                                    <div class="text-muted" style="font-size: 0.72rem;">{{ $s->transaction_date->format('d/m/Y H:i') }}</div>
                                </td>
                                <td class="fw-semibold text-dark">{{ $s->customer?->name ?? 'Pelanggan Umum' }}</td>
                                <td class="text-muted">{{ $s->user?->name ?? '-' }}</td>
                                <td class="text-center">
                                    <span class="badge bg-secondary-subtle text-secondary text-uppercase">
                                        {{ $s->payment_method === 'debt' ? 'TEMPO' : $s->payment_method }}
                                    </span>
                                    <div class="mt-1">
                                        @if($s->payment_status === 'paid')
                                            <span class="badge bg-success-subtle text-success">Lunas</span>
                                        @elseif($s->payment_status === 'partial')
                                            <span class="badge bg-warning-subtle text-warning">Cicilan</span>
                                        @else
                                            <span class="badge bg-danger-subtle text-danger">Hutang</span>
                                        @endif
                                    </div>
                                </td>
                                <td class="text-end text-nowrap">
                                    Rp{{ number_format($item->product_gross_total, 0, ',', '.') }}
                                    @if(($item->voucher_discount ?? 0) > 0)
                                        <div class="text-info-emphasis" style="font-size: 0.7rem;">Info Voucher: Rp{{ number_format($item->voucher_discount, 0, ',', '.') }}</div>
                                    @endif
                                </td>
                                <td class="text-end text-nowrap text-danger">
                                    {{ $item->returned_revenue > 0 ? '-Rp' . number_format($item->returned_revenue, 0, ',', '.') : '-' }}
                                </td>
                                <td class="text-end fw-bold text-primary text-nowrap">Rp{{ number_format($item->net_sales, 0, ',', '.') }}</td>
                                <td class="text-end text-muted text-nowrap">Rp{{ number_format($item->modal, 0, ',', '.') }}</td>
                                <td class="text-end fw-bold text-nowrap {{ $item->laba_kotor >= 0 ? 'text-success' : 'text-danger' }}">
                                    Rp{{ number_format($item->laba_kotor, 0, ',', '.') }}
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="10" class="text-center py-5 text-muted">Tidak ada transaksi penjualan pada periode ini.</td>
                            </tr>
                        @endforelse
                    </tbody>
                    @if($salesRows->count() > 0)
                        <tfoot class="table-light fw-bold">
                            <tr>
                                <td colspan="7" class="text-end">TOTAL KESELURUHAN:</td>
                                <td class="text-end text-primary text-nowrap">Rp{{ number_format($summary['total_penjualan'], 0, ',', '.') }}</td>
                                <td class="text-end text-nowrap">Rp{{ number_format($summary['total_modal'], 0, ',', '.') }}</td>
                                <td class="text-end text-success text-nowrap">Rp{{ number_format($summary['total_laba_kotor'], 0, ',', '.') }}</td>
                            </tr>
                        </tfoot>
                    @endif
                </table>
            </div>
        </div>

    <!-- ========================= 2. DETAIL PEMBAYARAN REAL KIOS ========================= -->
    @elseif($type === 'real-payment')
        <div class="card card-custom overflow-hidden">
            <div class="card-header bg-white py-3 border-bottom d-flex flex-wrap justify-content-between align-items-center gap-2">
                <div>
                    <h6 class="fw-bold mb-0"><i class="bi bi-cash-stack text-success me-2"></i>Daftar Pembayaran Real Kios ({{ $start->format('d/m/Y') }} s/d {{ $end->format('d/m/Y') }})</h6>
                    <small class="text-muted">Mencakup pembayaran tunai/TF/QRIS dari penjualan, DP kasbon, serta {{ $summary['repayment_count'] }} transaksi pelunasan piutang (Rp{{ number_format($summary['total_debt_repayment'], 0, ',', '.') }})</small>
                </div>
                <span class="badge bg-success-subtle text-success border border-success-subtle px-3 py-1 rounded-pill">
                    {{ $realPaymentRows->count() }} Penerimaan
                </span>
            </div>
            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0 small">
                    <thead class="table-light">
                        <tr>
                            <th style="width: 45px;" class="text-center">#</th>
                            <th>Tanggal &amp; No. Referensi</th>
                            <th class="text-center">Sumber</th>
                            <th>Pelanggan &amp; Keterangan</th>
                            <th class="text-center">Metode</th>
                            <th class="text-end">CASH</th>
                            <th class="text-end">TF</th>
                            <th class="text-end">QRIS</th>
                            <th class="text-end">Total Masuk</th>
                            <th class="text-center d-print-none" style="width: 85px;">Aksi</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($realPaymentRows as $idx => $row)
                            <tr>
                                <td class="text-center text-muted">{{ $idx + 1 }}</td>
                                <td>
                                    @if($row->source === 'sale' && $row->sale && $canViewSales)
                                        <a href="{{ route('sales.show', ['sale' => $row->sale->id], false) }}" class="fw-bold font-monospace text-primary text-decoration-none">
                                            {{ $row->reference_number }}
                                        </a>
                                    @elseif($row->source === 'repayment' && $row->payment && $canManageReceivables)
                                        <a href="{{ route('receivables.show', ['customer' => $row->payment->customer_id], false) }}" class="fw-bold font-monospace text-success text-decoration-none">
                                            {{ $row->reference_number }}
                                        </a>
                                    @else
                                        <span class="fw-bold font-monospace">{{ $row->reference_number }}</span>
                                    @endif
                                    <div class="text-muted" style="font-size: 0.72rem;">{{ $row->timestamp?->format('d/m/Y H:i') ?? '-' }}</div>
                                </td>
                                <td class="text-center">
                                    @if($row->source === 'repayment')
                                        <span class="badge bg-success-subtle text-success border border-success-subtle">Pelunasan Piutang</span>
                                    @else
                                        <span class="badge bg-primary-subtle text-primary border border-primary-subtle">Penjualan</span>
                                    @endif
                                </td>
                                <td>
                                    <div class="fw-semibold text-dark">{{ $row->customer?->name ?? 'Pelanggan Umum' }}</div>
                                    @if($row->source === 'repayment' && $row->payment)
                                        @foreach($row->payment->allocations as $alloc)
                                            <div class="text-muted" style="font-size: 0.72rem;">
                                                Alokasi: <span class="font-monospace">{{ $alloc->sale?->invoice_number ?? '#' . $alloc->sale_id }}</span> (Rp{{ number_format($alloc->amount, 0, ',', '.') }})
                                            </div>
                                        @endforeach
                                    @endif
                                    @if($row->shipping_from_drawer > 0)
                                        <div class="text-danger" style="font-size: 0.72rem;">
                                            <i class="bi bi-truck me-1"></i>Potongan ongkir kurir dari laci: -Rp{{ number_format($row->shipping_from_drawer, 0, ',', '.') }}
                                        </div>
                                    @endif
                                    @if($row->notes)
                                        <div class="text-muted" style="font-size: 0.72rem;">{{ $row->notes }}</div>
                                    @endif
                                </td>
                                <td class="text-center">
                                    <span class="badge bg-secondary-subtle text-secondary">{{ $row->method_label }}</span>
                                </td>
                                <td class="text-end text-nowrap">{{ $row->cash != 0 ? 'Rp' . number_format($row->cash, 0, ',', '.') : '-' }}</td>
                                <td class="text-end text-nowrap">{{ $row->tf != 0 ? 'Rp' . number_format($row->tf, 0, ',', '.') : '-' }}</td>
                                <td class="text-end text-nowrap">{{ $row->qris != 0 ? 'Rp' . number_format($row->qris, 0, ',', '.') : '-' }}</td>
                                <td class="text-end fw-bold text-success text-nowrap">Rp{{ number_format($row->total, 0, ',', '.') }}</td>
                                <td class="text-center d-print-none">
                                    <div class="d-inline-flex gap-1">
                                        @if($row->source === 'repayment' && $row->payment && $canManageReceivables)
                                            @if($row->payment->payment_proof)
                                                <a href="{{ route('receivables.payment.proof', ['payment' => $row->payment->id], false) }}" target="_blank" class="btn btn-light border btn-sm py-0 px-2" title="Lihat Bukti Pembayaran">
                                                    <i class="bi {{ $row->payment->isPaymentProofPdf() ? 'bi-file-earmark-pdf-fill text-danger' : 'bi-image text-primary' }}"></i>
                                                </a>
                                            @endif
                                            <a href="{{ route('receivables.payment.receipt', ['payment' => $row->payment->id], false) }}" target="_blank" class="btn btn-light border btn-sm py-0 px-2" title="Cetak Kwitansi">
                                                <i class="bi bi-printer"></i>
                                            </a>
                                        @elseif($row->source === 'sale' && $row->sale && $canViewSales)
                                            <a href="{{ route('sales.show', ['sale' => $row->sale->id], false) }}" class="btn btn-light border btn-sm py-0 px-2" title="Lihat Detail Nota">
                                                <i class="bi bi-eye text-primary"></i>
                                            </a>
                                        @else
                                            <span class="text-muted">-</span>
                                        @endif
                                    </div>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="10" class="text-center py-5 text-muted">Tidak ada penerimaan pembayaran real pada periode ini.</td>
                            </tr>
                        @endforelse
                    </tbody>
                    @if($realPaymentRows->count() > 0)
                        <tfoot class="table-light fw-bold">
                            <tr>
                                <td colspan="5" class="text-end">TOTAL PEMBAYARAN REAL KIOS:</td>
                                <td class="text-end text-nowrap">Rp{{ number_format($summary['total_cash'], 0, ',', '.') }}</td>
                                <td class="text-end text-nowrap">Rp{{ number_format($summary['total_tf'], 0, ',', '.') }}</td>
                                <td class="text-end text-nowrap">Rp{{ number_format($summary['total_qris'], 0, ',', '.') }}</td>
                                <td class="text-end text-success text-nowrap">Rp{{ number_format($summary['total_pembayaran_real_kios'], 0, ',', '.') }}</td>
                                <td class="d-print-none"></td>
                            </tr>
                        </tfoot>
                    @endif
                </table>
            </div>
        </div>

    <!-- ========================= 3. DETAIL TOTAL CREDIT (PIUTANG BARU) ========================= -->
    @else
        <div class="card card-custom overflow-hidden">
            <div class="card-header bg-white py-3 border-bottom d-flex flex-wrap justify-content-between align-items-center gap-2">
                <div>
                    <h6 class="fw-bold mb-0"><i class="bi bi-journal-bookmark-fill text-danger me-2"></i>Daftar Transaksi Credit / Piutang Baru ({{ $start->format('d/m/Y') }} s/d {{ $end->format('d/m/Y') }})</h6>
                    <small class="text-muted">Nilai piutang baru dihitung saat transaksi terjadi (Total Nota - DP Awal - Retur); kolom Sisa Hutang Saat Ini menunjukkan saldo terkini setelah pelunasan</small>
                </div>
                <span class="badge bg-danger-subtle text-danger border border-danger-subtle px-3 py-1 rounded-pill">
                    {{ $creditRows->count() }} Nota Kasbon
                </span>
            </div>
            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0 small">
                    <thead class="table-light">
                        <tr>
                            <th style="width: 45px;" class="text-center">#</th>
                            <th>No. Nota &amp; Waktu</th>
                            <th>Pelanggan</th>
                            <th class="text-center">Jatuh Tempo</th>
                            <th class="text-end">Total Nota</th>
                            <th class="text-end">DP Awal</th>
                            <th class="text-end">Piutang Baru (Credit)</th>
                            <th class="text-end">Sisa Hutang Saat Ini</th>
                            <th class="text-center">Status Kini</th>
                            <th class="text-center d-print-none" style="width: 110px;">Aksi</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($creditRows as $idx => $item)
                            @php
                                $s = $item->sale;
                                $isOverdue = $item->current_remaining_debt > 0 && $s->due_date && $s->due_date->isPast();
                            @endphp
                            <tr>
                                <td class="text-center text-muted">{{ $idx + 1 }}</td>
                                <td>
                                    @if($canViewSales)
                                        <a href="{{ route('sales.show', ['sale' => $s->id], false) }}" class="fw-bold font-monospace text-primary text-decoration-none">
                                            {{ $s->invoice_number }}
                                        </a>
                                    @else
                                        <span class="fw-bold font-monospace text-primary">{{ $s->invoice_number }}</span>
                                    @endif
                                    <div class="text-muted" style="font-size: 0.72rem;">{{ $s->transaction_date->format('d/m/Y H:i') }}</div>
                                </td>
                                <td>
                                    @if($canManageReceivables && $s->customer_id)
                                        <a href="{{ route('receivables.show', ['customer' => $s->customer_id], false) }}" class="fw-semibold text-dark text-decoration-none">
                                            {{ $s->customer?->name ?? '-' }}
                                        </a>
                                    @else
                                        <span class="fw-semibold text-dark">{{ $s->customer?->name ?? '-' }}</span>
                                    @endif
                                    @if($s->customer?->phone)
                                        <div class="text-muted" style="font-size: 0.72rem;">{{ $s->customer->phone }}</div>
                                    @endif
                                </td>
                                <td class="text-center">
                                    @if($s->due_date)
                                        <span class="badge {{ $isOverdue ? 'bg-danger text-white' : 'bg-light text-dark border' }}">
                                            {{ $s->due_date->format('d/m/Y') }}
                                        </span>
                                    @else
                                        <span class="text-muted">-</span>
                                    @endif
                                </td>
                                <td class="text-end text-nowrap">
                                    Rp{{ number_format($item->grand_total, 0, ',', '.') }}
                                    @if($item->returned_revenue > 0)
                                        <div class="text-danger" style="font-size: 0.7rem;">Retur: -Rp{{ number_format($item->returned_revenue, 0, ',', '.') }}</div>
                                    @endif
                                </td>
                                <td class="text-end text-nowrap text-success">
                                    @if($item->initial_dp > 0)
                                        Rp{{ number_format($item->initial_dp, 0, ',', '.') }}
                                        @if($item->dp_method)
                                            <div class="text-muted text-uppercase" style="font-size: 0.68rem;">{{ $item->dp_method }}</div>
                                        @endif
                                    @else
                                        <span class="text-muted">-</span>
                                    @endif
                                </td>
                                <td class="text-end fw-bold text-danger text-nowrap">Rp{{ number_format($item->net_credit, 0, ',', '.') }}</td>
                                <td class="text-end fw-semibold text-nowrap {{ $item->current_remaining_debt > 0 ? 'text-danger' : 'text-success' }}">
                                    Rp{{ number_format($item->current_remaining_debt, 0, ',', '.') }}
                                </td>
                                <td class="text-center">
                                    @if($s->payment_status === 'paid')
                                        <span class="badge bg-success-subtle text-success">Sudah Lunas</span>
                                    @elseif($s->payment_status === 'partial')
                                        <span class="badge bg-warning-subtle text-warning">Cicilan</span>
                                    @else
                                        <span class="badge bg-danger-subtle text-danger">Belum Bayar</span>
                                    @endif
                                </td>
                                <td class="text-center d-print-none">
                                    @if($canManageReceivables && $s->customer_id)
                                        <a href="{{ route('receivables.show', ['customer' => $s->customer_id], false) }}" class="btn btn-outline-danger btn-sm rounded-pill px-2 py-0" style="font-size: 0.72rem;">
                                            <i class="bi bi-cash-coin me-1"></i>Pelunasan
                                        </a>
                                    @elseif($canViewSales)
                                        <a href="{{ route('sales.show', ['sale' => $s->id], false) }}" class="btn btn-light border btn-sm py-0 px-2">
                                            <i class="bi bi-eye text-primary"></i>
                                        </a>
                                    @else
                                        <span class="text-muted">-</span>
                                    @endif
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="10" class="text-center py-5 text-muted">Tidak ada transaksi piutang baru (credit) pada periode ini.</td>
                            </tr>
                        @endforelse
                    </tbody>
                    @if($creditRows->count() > 0)
                        <tfoot class="table-light fw-bold">
                            <tr>
                                <td colspan="6" class="text-end">TOTAL PIUTANG BARU PERIODE INI:</td>
                                <td class="text-end text-danger text-nowrap">Rp{{ number_format($summary['total_credit'], 0, ',', '.') }}</td>
                                <td class="text-end text-nowrap {{ $summary['total_credit_remaining_now'] > 0 ? 'text-danger' : 'text-success' }}">
                                    Rp{{ number_format($summary['total_credit_remaining_now'], 0, ',', '.') }}
                                </td>
                                <td colspan="2"></td>
                            </tr>
                        </tfoot>
                    @endif
                </table>
            </div>
        </div>
    @endif
</div>
@endsection
