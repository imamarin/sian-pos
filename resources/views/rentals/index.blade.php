@extends('layouts.app')

@section('title', 'Transaksi Penyewaan Grill')

@section('content')
<div class="container-fluid px-0">
    <div class="d-flex flex-column flex-md-row justify-content-between align-items-md-center gap-3 mb-4">
        <div>
            <h4 class="fw-bold mb-1"><i class="bi bi-calendar2-check-fill text-primary me-2"></i>Transaksi Penyewaan Alat Grill</h4>
            <p class="text-muted small mb-0">Kelola penyewaan alat saja maupun paket grill, proses pengembalian alat, deposit, dan cetak nota pelanggan</p>
        </div>
        <div class="d-flex flex-wrap gap-2">
            @if(auth()->user()->hasPermission(['settings.manage', 'reports.finance']))
                <a href="{{ route('rentals.report') }}" class="btn btn-outline-success btn-sm rounded-pill px-3">
                    <i class="bi bi-clipboard2-data me-1"></i> Laporan Sewa
                </a>
                <a href="{{ route('rental-packages.index') }}" class="btn btn-outline-primary btn-sm rounded-pill px-3">
                    <i class="bi bi-box2-heart me-1"></i> Paket Sewa
                </a>
            @endif
            <a href="{{ route('rentals.create') }}" class="btn btn-primary-custom btn-sm rounded-pill px-3">
                <i class="bi bi-plus-circle me-1"></i> Buat Sewa Baru
            </a>
        </div>
    </div>

    <div class="row g-3 mb-4">
        <div class="col-4">
            <div class="card card-custom p-3 bg-white border-start border-4 border-primary">
                <small class="text-muted d-block">Sedang Disewa</small>
                <h4 class="fw-bold text-primary mb-0">{{ $activeCount }} Transaksi</h4>
            </div>
        </div>
        <div class="col-4">
            <div class="card card-custom p-3 bg-white border-start border-4 border-danger">
                <small class="text-muted d-block">Terlambat Kembali</small>
                <h4 class="fw-bold text-danger mb-0">{{ $overdueCount }} Transaksi</h4>
            </div>
        </div>
        <div class="col-4">
            <div class="card card-custom p-3 bg-white border-start border-4 border-success">
                <small class="text-muted d-block">Sudah Dikembalikan</small>
                <h4 class="fw-bold text-success mb-0">{{ $returnedCount }} Transaksi</h4>
            </div>
        </div>
    </div>

    <div class="card card-custom p-3 mb-4">
        <form method="GET" action="{{ route('rentals.index') }}" class="row g-2 align-items-end">
            <div class="col-12 col-md-5">
                <label class="form-label small text-muted">Cari</label>
                <input type="text" name="search" class="form-control form-control-sm" placeholder="No. sewa, nama pelanggan, HP, nama paket..." value="{{ request('search') }}">
            </div>
            <div class="col-6 col-md-3">
                <label class="form-label small text-muted">Status</label>
                <select name="status" class="form-select form-select-sm" onchange="this.form.submit()">
                    <option value="">Semua Status</option>
                    <option value="active" {{ request('status') === 'active' ? 'selected' : '' }}>Sedang Disewa</option>
                    <option value="overdue" {{ request('status') === 'overdue' ? 'selected' : '' }}>Terlambat Kembali</option>
                    <option value="returned" {{ request('status') === 'returned' ? 'selected' : '' }}>Dikembalikan</option>
                    <option value="cancelled" {{ request('status') === 'cancelled' ? 'selected' : '' }}>Dibatalkan</option>
                </select>
            </div>
            <div class="col-6 col-md-2">
                <label class="form-label small text-muted">Tipe</label>
                <select name="type" class="form-select form-select-sm" onchange="this.form.submit()">
                    <option value="">Semua Tipe</option>
                    <option value="package" {{ request('type') === 'package' ? 'selected' : '' }}>Paket</option>
                    <option value="equipment_only" {{ request('type') === 'equipment_only' ? 'selected' : '' }}>Alat Saja</option>
                </select>
            </div>
            <div class="col-12 col-md-2 d-flex gap-1">
                <button type="submit" class="btn btn-primary-custom btn-sm w-100">Filter</button>
                @if(request()->hasAny(['search', 'status', 'type']))
                    <a href="{{ route('rentals.index') }}" class="btn btn-light border btn-sm"><i class="bi bi-arrow-counterclockwise"></i></a>
                @endif
            </div>
        </form>
    </div>

    <div class="card card-custom">
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0 small">
                <thead class="table-light">
                    <tr>
                        <th>No. Sewa</th>
                        <th>Pelanggan</th>
                        <th>Tipe / Paket</th>
                        <th>Tgl Sewa &amp; Kembali</th>
                        <th class="text-end">Total Tagihan</th>
                        <th class="text-end">Deposit</th>
                        <th class="text-center">Pembayaran</th>
                        <th class="text-center">Status Sewa</th>
                        <th class="text-center" style="width: 110px;">Aksi</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($rentals as $r)
                        <tr>
                            <td>
                                <a href="{{ route('rentals.show', $r->id) }}" class="fw-bold font-monospace text-decoration-none">{{ $r->rental_number }}</a>
                                @if($r->sale)
                                    <div class="text-muted font-monospace" style="font-size: 0.7rem;">Nota Bahan: {{ $r->sale->invoice_number }}</div>
                                @endif
                            </td>
                            <td>
                                <div class="fw-semibold text-dark">{{ $r->customer_name }}</div>
                                @if($r->customer_phone)
                                    <small class="text-muted">{{ $r->customer_phone }}</small>
                                @endif
                            </td>
                            <td>
                                @if($r->type === 'package')
                                    <span class="badge bg-primary-subtle text-primary border border-primary-subtle">Paket</span>
                                    <div class="fw-semibold small mt-1">{{ $r->package_name }}</div>
                                @else
                                    <span class="badge bg-info-subtle text-info-emphasis border border-info-subtle">Alat Saja</span>
                                    <div class="text-muted small mt-1">{{ $r->equipmentLines->sum('qty') }} unit alat</div>
                                @endif
                            </td>
                            <td>
                                <div>{{ $r->rental_date->format('d/m/Y H:i') }}</div>
                                <small class="{{ $r->is_overdue ? 'text-danger fw-bold' : 'text-muted' }}">
                                    Kembali: {{ $r->due_date->format('d/m/Y H:i') }}
                                    @if($r->is_overdue) (Terlambat!) @endif
                                </small>
                            </td>
                            <td class="text-end fw-bold text-primary text-nowrap">Rp {{ number_format($r->grand_total, 0, ',', '.') }}</td>
                            <td class="text-end text-nowrap">
                                @if((float) $r->deposit_amount > 0)
                                    <div>Rp {{ number_format($r->deposit_amount, 0, ',', '.') }}</div>
                                    <small class="text-muted text-uppercase" style="font-size: 0.65rem;">{{ $r->deposit_status }}</small>
                                @else
                                    <span class="text-muted">-</span>
                                @endif
                            </td>
                            <td class="text-center">
                                @if($r->payment_status === 'paid')
                                    <span class="badge bg-success-subtle text-success">Lunas</span>
                                @elseif($r->payment_status === 'partial')
                                    <span class="badge bg-warning-subtle text-warning-emphasis">DP / Sebagian</span>
                                @else
                                    <span class="badge bg-danger-subtle text-danger">Belum Bayar</span>
                                @endif
                                <div class="text-muted text-uppercase" style="font-size: 0.65rem;">{{ $r->payment_method }}</div>
                            </td>
                            <td class="text-center">
                                @if($r->status === 'active')
                                    <span class="badge {{ $r->is_overdue ? 'bg-danger' : 'bg-primary' }}">
                                        {{ $r->is_overdue ? 'Terlambat' : 'Sedang Disewa' }}
                                    </span>
                                @elseif($r->status === 'returned')
                                    <span class="badge bg-success">Dikembalikan</span>
                                @else
                                    <span class="badge bg-secondary">Dibatalkan</span>
                                @endif
                            </td>
                            <td class="text-center">
                                <div class="btn-group btn-group-sm">
                                    <a href="{{ route('rentals.show', $r->id) }}" class="btn btn-light border" title="Detail / Proses Kembali">
                                        <i class="bi bi-eye text-primary"></i>
                                    </a>
                                    <a href="{{ route('rentals.receipt', $r->id) }}" target="_blank" class="btn btn-light border" title="Cetak Nota Pelanggan">
                                        <i class="bi bi-printer text-dark"></i>
                                    </a>
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="9" class="text-center py-5 text-muted">Belum ada transaksi penyewaan alat grill.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if($rentals->hasPages())
            <div class="p-3 border-top">{{ $rentals->links() }}</div>
        @endif
    </div>
</div>
@endsection
