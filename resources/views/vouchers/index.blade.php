@extends('layouts.app')

@section('title', 'Kelola Voucher & Kupon Barcode')

@section('content')
<div class="container-fluid px-0">
    <div class="d-flex flex-column flex-md-row justify-content-between align-items-md-center gap-3 mb-4">
        <div>
            <h4 class="fw-bold mb-1">Voucher & Kupon Belanja</h4>
            <p class="text-muted small mb-0">Kelola promo diskon %, nominal Rp, tukar produk gratis, generate kode unik massal, dan cetak kupon barcode</p>
        </div>
        <div class="d-flex flex-wrap gap-2">
            <a href="{{ route('vouchers.create', ['mode' => 'batch']) }}" class="btn btn-outline-primary btn-sm rounded-pill px-3 d-flex align-items-center gap-1">
                <i class="bi bi-layers-fill"></i> Generate Banyak Kode (Batch)
            </a>
            <a href="{{ route('vouchers.create') }}" class="btn btn-primary-custom btn-sm rounded-pill px-3 d-flex align-items-center gap-1 shadow-sm">
                <i class="bi bi-plus-circle-fill"></i> Buat Voucher Baru
            </a>
        </div>
    </div>

    @if(session('generated_batch_code'))
        <div class="alert alert-success border-0 shadow-sm rounded-3 d-flex flex-wrap justify-content-between align-items-center gap-2 mb-4">
            <div>
                <i class="bi bi-check-circle-fill me-2"></i>
                Batch <strong>{{ session('generated_batch_code') }}</strong> siap dicetak menjadi kupon barcode!
            </div>
            <a href="{{ route('vouchers.print', ['batch' => session('generated_batch_code')]) }}" target="_blank" class="btn btn-success btn-sm rounded-pill px-3 fw-semibold">
                <i class="bi bi-printer-fill me-1"></i> Cetak Kupon Barcode Batch Ini
            </a>
        </div>
    @endif

    <!-- KPI Cards -->
    <div class="row g-3 mb-4">
        <div class="col-6 col-xl-3">
            <div class="card card-custom p-3">
                <small class="text-muted">Total Kode Voucher</small>
                <div class="fw-bold fs-4 text-dark">{{ number_format($summary['total_vouchers'], 0, ',', '.') }}</div>
            </div>
        </div>
        <div class="col-6 col-xl-3">
            <div class="card card-custom p-3">
                <small class="text-muted">Voucher Aktif Siap Pakai</small>
                <div class="fw-bold fs-4 text-success">{{ number_format($summary['active_vouchers'], 0, ',', '.') }}</div>
            </div>
        </div>
        <div class="col-6 col-xl-3">
            <div class="card card-custom p-3">
                <small class="text-muted">Total Penukaran (Redeem)</small>
                <div class="fw-bold fs-4 text-primary">{{ number_format($summary['total_usages'], 0, ',', '.') }}x</div>
            </div>
        </div>
        <div class="col-6 col-xl-3">
            <div class="card card-custom p-3">
                <small class="text-muted">Total Potongan Voucher</small>
                <div class="fw-bold fs-4 text-danger">Rp {{ number_format($summary['total_discount_given'], 0, ',', '.') }}</div>
            </div>
        </div>
    </div>

    <!-- Tab Navigasi -->
    <ul class="nav nav-pills bg-white p-2 rounded-4 shadow-sm border mb-4 gap-2" role="tablist">
        <li class="nav-item">
            <a href="{{ route('vouchers.index') }}" class="nav-link rounded-3 fw-semibold {{ $activeTab === 'vouchers' ? 'active' : '' }}">
                <i class="bi bi-ticket-perforated-fill me-1"></i> Daftar Voucher ({{ $summary['total_vouchers'] }})
            </a>
        </li>
        <li class="nav-item">
            <a href="{{ route('vouchers.index', ['tab' => 'usages']) }}" class="nav-link rounded-3 fw-semibold {{ $activeTab === 'usages' ? 'active' : '' }}">
                <i class="bi bi-clock-history me-1"></i> Riwayat Penukaran ({{ $summary['total_usages'] }})
            </a>
        </li>
    </ul>

    @if($activeTab === 'vouchers')
        <!-- Filter Bar -->
        <div class="card card-custom p-3 mb-4">
            <form method="GET" action="{{ route('vouchers.index') }}" class="row g-2 align-items-end">
                <div class="col-12 col-md-3">
                    <label class="form-label small text-muted mb-1">Cari Kode / Nama / Batch</label>
                    <input type="text" name="search" class="form-control form-control-sm" value="{{ request('search') }}" placeholder="Ketik kode atau nama...">
                </div>
                <div class="col-6 col-md-2">
                    <label class="form-label small text-muted mb-1">Tipe Voucher</label>
                    <select name="type" class="form-select form-select-sm">
                        <option value="">Semua Tipe</option>
                        <option value="fixed" {{ request('type') === 'fixed' ? 'selected' : '' }}>Nominal (Rp)</option>
                        <option value="percentage" {{ request('type') === 'percentage' ? 'selected' : '' }}>Persentase (%)</option>
                        <option value="free_item" {{ request('type') === 'free_item' ? 'selected' : '' }}>Tukar Produk Gratis</option>
                    </select>
                </div>
                <div class="col-6 col-md-2">
                    <label class="form-label small text-muted mb-1">Status</label>
                    <select name="status_filter" class="form-select form-select-sm">
                        <option value="">Semua Status</option>
                        <option value="active" {{ request('status_filter') === 'active' ? 'selected' : '' }}>Aktif</option>
                        <option value="exhausted" {{ request('status_filter') === 'exhausted' ? 'selected' : '' }}>Habis / Terpakai</option>
                        <option value="expired" {{ request('status_filter') === 'expired' ? 'selected' : '' }}>Kedaluwarsa</option>
                        <option value="inactive" {{ request('status_filter') === 'inactive' ? 'selected' : '' }}>Nonaktif</option>
                    </select>
                </div>
                <div class="col-12 col-md-3">
                    <label class="form-label small text-muted mb-1">Filter Batch Cetak</label>
                    <select name="batch" class="form-select form-select-sm">
                        <option value="">Semua Batch</option>
                        @foreach($batches as $b)
                            <option value="{{ $b->batch_code }}" {{ request('batch') === $b->batch_code ? 'selected' : '' }}>
                                {{ $b->batch_code }} — {{ $b->name }} ({{ $b->total_codes }} kode)
                            </option>
                        @endforeach
                    </select>
                </div>
                <div class="col-12 col-md-2 d-flex gap-1">
                    <button type="submit" class="btn btn-primary-custom btn-sm w-100">Filter</button>
                    @if(request()->hasAny(['search', 'type', 'status_filter', 'batch']))
                        <a href="{{ route('vouchers.index') }}" class="btn btn-light border btn-sm" title="Reset"><i class="bi bi-arrow-counterclockwise"></i></a>
                    @endif
                </div>
            </form>
        </div>

        <!-- Tabel Voucher + Cetak Massal -->
        <div class="card card-custom">
            <div class="card-header bg-white border-bottom py-3 d-flex flex-wrap justify-content-between align-items-center gap-2">
                <h6 class="fw-bold mb-0"><i class="bi bi-ticket-detailed text-primary me-1"></i> Daftar Kode Voucher</h6>
                <div class="d-flex flex-wrap gap-2">
                    @if(request('batch'))
                        <a href="{{ route('vouchers.print', ['batch' => request('batch')]) }}" target="_blank" class="btn btn-sm btn-success rounded-pill px-3">
                            <i class="bi bi-printer-fill me-1"></i> Cetak Semua Kupon Batch {{ request('batch') }}
                        </a>
                    @endif
                    <button type="button" class="btn btn-sm btn-outline-dark rounded-pill px-3" onclick="printSelectedVouchers()">
                        <i class="bi bi-upc-scan me-1"></i> Cetak Kupon Terpilih
                    </button>
                </div>
            </div>
            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0 small">
                    <thead class="table-light">
                        <tr>
                            <th class="text-center" style="width: 40px;">
                                <input type="checkbox" class="form-check-input" id="selectAllVouchers" onchange="toggleSelectAllVouchers(this)">
                            </th>
                            <th>Kode & Nama Voucher</th>
                            <th>Tipe & Nilai</th>
                            <th>Cakupan & Syarat</th>
                            <th class="text-center">Kuota / Terpakai</th>
                            <th>Masa Berlaku</th>
                            <th class="text-center">Status</th>
                            <th class="text-center" style="width: 150px;">Aksi</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($vouchers as $v)
                            @php
                                $st = $v->computed_status;
                                $badgeMap = [
                                    'active' => ['bg-success-subtle text-success border border-success-subtle', 'Aktif'],
                                    'exhausted' => ['bg-secondary-subtle text-secondary border', 'Habis / Terpakai'],
                                    'expired' => ['bg-danger-subtle text-danger border border-danger-subtle', 'Kedaluwarsa'],
                                    'scheduled' => ['bg-info-subtle text-info-emphasis border border-info-subtle', 'Terjadwal'],
                                    'inactive' => ['bg-light text-muted border', 'Nonaktif'],
                                ];
                                [$stClass, $stLabel] = $badgeMap[$st] ?? ['bg-light text-dark', $st];
                            @endphp
                            <tr>
                                <td class="text-center">
                                    <input type="checkbox" class="form-check-input voucher-check" value="{{ $v->id }}">
                                </td>
                                <td>
                                    <a href="{{ route('vouchers.show', $v->id) }}" class="fw-bold text-primary font-monospace text-decoration-none fs-6">
                                        {{ $v->code }}
                                    </a>
                                    <div class="fw-semibold text-dark">{{ $v->name }}</div>
                                    <div class="d-flex flex-wrap gap-1 mt-1">
                                        @if($v->batch_code)
                                            <a href="{{ route('vouchers.index', ['batch' => $v->batch_code]) }}" class="badge bg-light text-secondary border text-decoration-none" style="font-size: 0.65rem;">
                                                Batch: {{ $v->batch_code }}
                                            </a>
                                        @endif
                                        @if($v->branch)
                                            <span class="badge bg-info-subtle text-info-emphasis border border-info-subtle" style="font-size: 0.65rem;">
                                                {{ $v->branch->name }}
                                            </span>
                                        @else
                                            <span class="badge bg-light text-muted border" style="font-size: 0.65rem;">Semua Cabang</span>
                                        @endif
                                    </div>
                                </td>
                                <td>
                                    <div class="fw-bold {{ $v->type === 'free_item' ? 'text-success' : 'text-primary' }}">
                                        {{ $v->value_display }}
                                    </div>
                                    <div class="text-muted" style="font-size: 0.72rem;">{{ $v->type_label }}</div>
                                </td>
                                <td>
                                    <span class="badge bg-light text-dark border">{{ $v->scope_label }}</span>
                                    @if($v->scope_type === 'product' && $v->targets->isNotEmpty())
                                        <div class="text-muted mt-1" style="font-size: 0.72rem;">
                                            {{ $v->targets->map(fn($t) => $t->product_name ?: $t->product?->name ?: $t->product_sku)->filter()->take(2)->implode(', ') }}
                                            @if($v->targets->count() > 2)
                                                +{{ $v->targets->count() - 2 }} lainnya
                                            @endif
                                        </div>
                                    @elseif($v->scope_type === 'category' && $v->targets->isNotEmpty())
                                        <div class="text-muted mt-1" style="font-size: 0.72rem;">
                                            {{ $v->targets->map(fn($t) => $t->category?->name)->filter()->implode(', ') }}
                                        </div>
                                    @endif
                                    @if((float) $v->min_purchase > 0)
                                        <div class="text-muted" style="font-size: 0.72rem;">Min. belanja: Rp {{ number_format($v->min_purchase, 0, ',', '.') }}</div>
                                    @endif
                                    <div class="text-muted" style="font-size: 0.72rem;">
                                        @if($v->member_level)
                                            Khusus Member: <strong class="text-uppercase">{{ $v->member_level }}</strong>
                                        @elseif($v->member_only)
                                            Khusus Member Terdaftar
                                        @else
                                            Semua Pelanggan (Umum & Member)
                                        @endif
                                    </div>
                                </td>
                                <td class="text-center">
                                    <div class="fw-bold">
                                        {{ $v->used_count }} / {{ is_null($v->usage_limit) ? '∞' : $v->usage_limit }}
                                    </div>
                                    @if(!is_null($v->remaining_quota))
                                        <small class="text-muted">Sisa: {{ $v->remaining_quota }}</small>
                                    @endif
                                </td>
                                <td class="text-muted">
                                    @if($v->valid_from || $v->valid_until)
                                        <div>{{ $v->valid_from ? $v->valid_from->format('d/m/Y') : 'Sekarang' }}</div>
                                        <div>s/d {{ $v->valid_until ? $v->valid_until->format('d/m/Y') : 'Selamanya' }}</div>
                                    @else
                                        <span>Tanpa batas waktu</span>
                                    @endif
                                </td>
                                <td class="text-center">
                                    <span class="badge {{ $stClass }} rounded-pill px-2 py-1">{{ $stLabel }}</span>
                                </td>
                                <td class="text-center">
                                    <div class="d-inline-flex gap-1">
                                        <a href="{{ route('vouchers.show', $v->id) }}" class="btn btn-sm btn-light border py-0 px-2" title="Detail & Riwayat">
                                            <i class="bi bi-eye text-primary"></i>
                                        </a>
                                        <a href="{{ route('vouchers.print', ['id' => $v->id]) }}" target="_blank" class="btn btn-sm btn-light border py-0 px-2" title="Cetak Kupon Barcode">
                                            <i class="bi bi-printer text-dark"></i>
                                        </a>
                                        <form action="{{ route('vouchers.toggle', $v->id) }}" method="POST" class="d-inline">
                                            @csrf
                                            @method('PATCH')
                                            <button type="submit" class="btn btn-sm btn-light border py-0 px-2" title="{{ $v->status ? 'Nonaktifkan' : 'Aktifkan' }}">
                                                <i class="bi {{ $v->status ? 'bi-pause-circle text-warning' : 'bi-play-circle text-success' }}"></i>
                                            </button>
                                        </form>
                                        @if($v->used_count === 0)
                                            <form action="{{ route('vouchers.destroy', $v->id) }}" method="POST" class="d-inline" onsubmit="return confirm('Hapus voucher {{ $v->code }}?')">
                                                @csrf
                                                @method('DELETE')
                                                <button type="submit" class="btn btn-sm btn-light border py-0 px-2" title="Hapus">
                                                    <i class="bi bi-trash text-danger"></i>
                                                </button>
                                            </form>
                                        @endif
                                    </div>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="8" class="text-center py-5 text-muted">
                                    Belum ada voucher yang dibuat. Klik <strong>Buat Voucher Baru</strong> atau <strong>Generate Banyak Kode</strong> untuk memulai.
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            @if($vouchers->hasPages())
                <div class="p-3 border-top">
                    {{ $vouchers->links() }}
                </div>
            @endif
        </div>
    @else
        <!-- TAB 2: Riwayat Penukaran Voucher -->
        <div class="card card-custom">
            <div class="card-header bg-white border-bottom py-3 d-flex flex-wrap justify-content-between align-items-center gap-2">
                <h6 class="fw-bold mb-0"><i class="bi bi-clock-history text-primary me-1"></i> Riwayat Penukaran Voucher di Kasir</h6>
                @if(request('start_date') && request('end_date'))
                    <div class="d-flex align-items-center gap-2">
                        <span class="badge bg-info-subtle text-info-emphasis border border-info-subtle px-2 py-1">
                            Periode: {{ \Carbon\Carbon::parse(request('start_date'))->format('d/m/Y') }} s/d {{ \Carbon\Carbon::parse(request('end_date'))->format('d/m/Y') }}
                        </span>
                        <a href="{{ route('vouchers.index', ['tab' => 'usages']) }}" class="btn btn-light border btn-sm py-0 px-2" title="Reset Filter Tanggal">
                            <i class="bi bi-x-lg"></i>
                        </a>
                    </div>
                @endif
            </div>
            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0 small">
                    <thead class="table-light">
                        <tr>
                            <th style="width: 45px;">#</th>
                            <th>Waktu Penukaran</th>
                            <th>Kode Voucher</th>
                            <th>No. Invoice</th>
                            <th>Cabang</th>
                            <th>Pelanggan</th>
                            <th>Kasir</th>
                            <th class="text-end">Nominal Potongan</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($usages as $idx => $u)
                            <tr>
                                <td>{{ $usages->firstItem() + $idx }}</td>
                                <td>{{ $u->used_at?->format('d/m/Y H:i') ?? '-' }}</td>
                                <td>
                                    @if($u->voucher)
                                        <a href="{{ route('vouchers.show', $u->voucher_id) }}" class="fw-bold font-monospace text-primary text-decoration-none">
                                            {{ $u->voucher->code }}
                                        </a>
                                        <div class="text-muted" style="font-size: 0.72rem;">{{ $u->voucher->name }}</div>
                                    @else
                                        <span class="text-muted">-</span>
                                    @endif
                                </td>
                                <td>
                                    @if($u->sale_id)
                                        <a href="{{ route('sales.show', $u->sale_id) }}" class="font-monospace text-decoration-none">
                                            {{ $u->sale?->invoice_number ?? '#' . $u->sale_id }}
                                        </a>
                                    @else
                                        -
                                    @endif
                                </td>
                                <td>{{ $u->branch?->name ?? '-' }}</td>
                                <td>{{ $u->customer?->name ?? 'Umum (Non-Member)' }}</td>
                                <td>{{ $u->user?->name ?? 'Kasir' }}</td>
                                <td class="text-end fw-bold text-danger">
                                    -Rp {{ number_format($u->discount_amount, 0, ',', '.') }}
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="8" class="text-center py-5 text-muted">Belum ada riwayat penukaran voucher.</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            @if($usages->hasPages())
                <div class="p-3 border-top">
                    {{ $usages->links() }}
                </div>
            @endif
        </div>
    @endif
</div>

@push('scripts')
<script>
    function toggleSelectAllVouchers(master) {
        document.querySelectorAll('.voucher-check').forEach(cb => cb.checked = master.checked);
    }

    function printSelectedVouchers() {
        const selected = Array.from(document.querySelectorAll('.voucher-check:checked')).map(cb => cb.value);
        if (selected.length === 0) {
            alert('Centang minimal 1 voucher yang ingin dicetak kupon barcodenya.');
            return;
        }
        const params = selected.map(id => 'ids[]=' + encodeURIComponent(id)).join('&');
        window.open(@json(route('vouchers.print')) + '?' + params, '_blank');
    }
</script>
@endpush
@endsection

