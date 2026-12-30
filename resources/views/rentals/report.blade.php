@extends('layouts.app')

@section('title', 'Laporan Penyewaan Alat Grill')

@section('content')
<div class="container-fluid px-0">
    <div class="d-flex flex-column flex-md-row justify-content-between align-items-md-center gap-3 mb-4 d-print-none">
        <div>
            <h4 class="fw-bold mb-1"><i class="bi bi-clipboard2-data-fill text-primary me-2"></i>Laporan Penyewaan Alat Grill</h4>
            <p class="text-muted small mb-0">Rekap terpisah pendapatan sewa alat, jasa pelayanan, dan denda (komponen bahan sudah tercatat di Laporan Penjualan)</p>
        </div>
        <div class="d-flex gap-2">
            <a href="{{ route('rentals.report.excel', request()->all()) }}" class="btn btn-outline-success btn-sm rounded-pill px-3">
                <i class="bi bi-file-earmark-excel me-1"></i> Export Excel
            </a>
            <a href="{{ route('rentals.report.pdf', request()->all()) }}" class="btn btn-outline-danger btn-sm rounded-pill px-3">
                <i class="bi bi-file-earmark-pdf me-1"></i> Export PDF
            </a>
            <button onclick="window.print()" class="btn btn-light border btn-sm rounded-pill px-3">
                <i class="bi bi-printer me-1"></i> Print
            </button>
        </div>
    </div>

    <div class="card card-custom p-3 mb-4 d-print-none">
        <form method="GET" action="{{ route('rentals.report') }}" class="row g-2 align-items-end">
            <div class="col-6 col-md-2">
                <label class="form-label small text-muted">Periode</label>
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
                <label class="form-label small text-muted">Status</label>
                <select name="status" class="form-select form-select-sm">
                    <option value="">Semua (Kecuali Batal)</option>
                    <option value="active" {{ $statusFilter === 'active' ? 'selected' : '' }}>Sedang Disewa</option>
                    <option value="returned" {{ $statusFilter === 'returned' ? 'selected' : '' }}>Dikembalikan</option>
                </select>
            </div>
            <div class="col-12 col-md-3 d-flex gap-1">
                <button type="submit" class="btn btn-primary-custom btn-sm w-100">Filter</button>
                <a href="{{ route('rentals.report') }}" class="btn btn-light border btn-sm"><i class="bi bi-arrow-counterclockwise"></i></a>
            </div>
        </form>
    </div>

    <div class="row g-3 mb-4">
        <div class="col-6 col-md-3">
            <div class="card card-custom p-3 bg-white border-start border-4 border-primary">
                <small class="text-muted d-block">Pendapatan Sewa Alat</small>
                <h5 class="fw-bold text-primary mb-0">Rp {{ number_format($summary['rental_fee_total'], 0, ',', '.') }}</h5>
            </div>
        </div>
        <div class="col-6 col-md-3">
            <div class="card card-custom p-3 bg-white border-start border-4 border-secondary">
                <small class="text-muted d-block">Pendapatan Jasa Pelayanan</small>
                <h5 class="fw-bold text-dark mb-0">Rp {{ number_format($summary['service_fee_total'], 0, ',', '.') }}</h5>
            </div>
        </div>
        <div class="col-6 col-md-3">
            <div class="card card-custom p-3 bg-white border-start border-4 border-danger">
                <small class="text-muted d-block">Denda Telat / Rusak</small>
                <h5 class="fw-bold text-danger mb-0">Rp {{ number_format($summary['fees_total'], 0, ',', '.') }}</h5>
            </div>
        </div>
        <div class="col-6 col-md-3">
            <div class="card card-custom p-3 bg-white border-start border-4 border-success">
                <small class="text-muted d-block">Bahan (Ref. di Penjualan)</small>
                <h5 class="fw-bold text-success mb-0">Rp {{ number_format($summary['material_total'], 0, ',', '.') }}</h5>
            </div>
        </div>
    </div>

    <div class="card card-custom">
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0 small">
                <thead class="table-light">
                    <tr>
                        <th>#</th>
                        <th>No. Sewa &amp; Tanggal</th>
                        <th>Pelanggan</th>
                        <th>Tipe / Paket</th>
                        <th class="text-center">Status</th>
                        <th class="text-end">Bahan (Ref.)</th>
                        <th class="text-end">Sewa Alat</th>
                        <th class="text-end">Jasa</th>
                        <th class="text-end">Denda</th>
                        <th class="text-end">Grand Total</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($rentals as $idx => $r)
                        <tr>
                            <td>{{ $idx + 1 }}</td>
                            <td>
                                <a href="{{ route('rentals.show', $r->id) }}" class="fw-bold font-monospace text-decoration-none">{{ $r->rental_number }}</a>
                                <div class="text-muted" style="font-size: 0.72rem;">{{ $r->rental_date->format('d/m/Y H:i') }}</div>
                            </td>
                            <td>{{ $r->customer_name }}</td>
                            <td>{{ $r->type === 'package' ? $r->package_name : 'Sewa Alat Saja' }}</td>
                            <td class="text-center">
                                <span class="badge {{ $r->status === 'returned' ? 'bg-success-subtle text-success' : 'bg-primary-subtle text-primary' }}">
                                    {{ $r->status === 'returned' ? 'Dikembalikan' : 'Aktif' }}
                                </span>
                            </td>
                            <td class="text-end text-success">Rp {{ number_format($r->material_total, 0, ',', '.') }}</td>
                            <td class="text-end text-primary fw-semibold">Rp {{ number_format($r->rental_fee_total, 0, ',', '.') }}</td>
                            <td class="text-end">Rp {{ number_format($r->service_fee_total, 0, ',', '.') }}</td>
                            <td class="text-end text-danger">Rp {{ number_format($r->late_fee + $r->damage_fee, 0, ',', '.') }}</td>
                            <td class="text-end fw-bold">Rp {{ number_format($r->grand_total, 0, ',', '.') }}</td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="10" class="text-center py-5 text-muted">Belum ada transaksi sewa pada periode ini.</td>
                        </tr>
                    @endforelse
                </tbody>
                @if($rentals->isNotEmpty())
                    <tfoot class="table-light fw-bold">
                        <tr>
                            <td colspan="5" class="text-end">TOTAL:</td>
                            <td class="text-end text-success">Rp {{ number_format($summary['material_total'], 0, ',', '.') }}</td>
                            <td class="text-end text-primary">Rp {{ number_format($summary['rental_fee_total'], 0, ',', '.') }}</td>
                            <td class="text-end">Rp {{ number_format($summary['service_fee_total'], 0, ',', '.') }}</td>
                            <td class="text-end text-danger">Rp {{ number_format($summary['fees_total'], 0, ',', '.') }}</td>
                            <td class="text-end">Rp {{ number_format($summary['grand_total'], 0, ',', '.') }}</td>
                        </tr>
                    </tfoot>
                @endif
            </table>
        </div>
    </div>
</div>
@endsection
