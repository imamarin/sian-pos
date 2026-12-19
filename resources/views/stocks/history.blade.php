@extends('layouts.app')

@section('title', 'Histori Keluar Masuk Barang')

@section('content')
@php
    $fmtQty = fn ($val) => rtrim(rtrim(number_format((float) $val, 3, ',', '.'), '0'), ',') ?: '0';
@endphp
<div class="container-fluid px-0">
    <!-- Header Toolbar (Layar Web) -->
    <div class="d-flex flex-column flex-md-row justify-content-between align-items-md-center gap-3 mb-4 d-print-none">
        <div>
            <h4 class="fw-bold mb-1">Histori Keluar Masuk Barang</h4>
            <p class="text-muted small mb-0">Log mutasi persediaan global lintas seluruh produk dari transaksi otomatis maupun pencatatan manual</p>
        </div>
        <div class="d-flex flex-wrap gap-2">
            @if(auth()->user()->hasPermission('stocks.manage'))
                <a href="{{ route('stocks.history.manual.create') }}" class="btn btn-primary-custom btn-sm rounded-pill px-3 shadow-sm d-flex align-items-center gap-1">
                    <i class="bi bi-plus-slash-minus"></i> Catat Masuk / Keluar Manual
                </a>
            @endif
            <a href="{{ route('stocks.history.pdf', request()->query()) }}" class="btn btn-outline-danger btn-sm rounded-pill px-3 shadow-sm d-flex align-items-center gap-1">
                <i class="bi bi-file-earmark-pdf"></i> Export PDF
            </a>
            <button onclick="window.print()" class="btn btn-light border btn-sm rounded-pill px-3 shadow-sm d-flex align-items-center gap-1">
                <i class="bi bi-printer"></i> Print Laporan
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
            <h4 style="margin: 0; font-weight: bold; text-decoration: underline; text-transform: uppercase;">LAPORAN HISTORI KELUAR MASUK BARANG</h4>
            <div style="font-size: 9pt; color: #555; margin-top: 3px;">
                Periode:
                @if($start && $end)
                    <strong>{{ $start->format('d/m/Y') }}</strong> s/d <strong>{{ $end->format('d/m/Y') }}</strong>
                @else
                    <strong>Semua Periode</strong>
                @endif
            </div>
        </div>
    </div>

    <!-- Summary KPI Cards (Layar Web) -->
    <div class="row g-3 mb-4 d-print-none">
        <div class="col-6 col-xl-3">
            <div class="card card-custom p-3 bg-white border-start border-4 border-primary h-100">
                <small class="text-muted d-block">Total Aktivitas Mutasi</small>
                <h4 class="fw-bold text-dark mb-0">{{ number_format($summary['total_events'], 0, ',', '.') }}</h4>
                <small class="text-muted" style="font-size: 0.72rem;">Jumlah catatan keluar/masuk</small>
            </div>
        </div>
        <div class="col-6 col-xl-3">
            <div class="card card-custom p-3 bg-white border-start border-4 border-success h-100">
                <small class="text-success fw-semibold d-block">Total Barang Masuk (+)</small>
                <h4 class="fw-bold text-success mb-0">+{{ $fmtQty($summary['total_in']) }}</h4>
                <small class="text-muted" style="font-size: 0.72rem;">Unit masuk ke stok toko</small>
            </div>
        </div>
        <div class="col-6 col-xl-3">
            <div class="card card-custom p-3 bg-white border-start border-4 border-danger h-100">
                <small class="text-danger fw-semibold d-block">Total Barang Keluar (-)</small>
                <h4 class="fw-bold text-danger mb-0">-{{ $fmtQty($summary['total_out']) }}</h4>
                <small class="text-muted" style="font-size: 0.72rem;">Unit keluar / rusak / terjual</small>
            </div>
        </div>
        <div class="col-6 col-xl-3">
            <div class="card card-custom p-3 bg-white border-start border-4 border-info h-100">
                <small class="text-muted d-block">Selisih Bersih (Masuk - Keluar)</small>
                <h4 class="fw-bold mb-0 {{ $summary['net_movement'] > 0 ? 'text-success' : ($summary['net_movement'] < 0 ? 'text-danger' : 'text-secondary') }}">
                    {{ $summary['net_movement'] > 0 ? '+' : '' }}{{ $fmtQty($summary['net_movement']) }}
                </h4>
                <small class="text-muted" style="font-size: 0.72rem;">Pergerakan netto periode terpilih</small>
            </div>
        </div>
    </div>

    <!-- Ringkasan Cetak (Khusus Print) -->
    <div class="d-none d-print-block mb-3">
        <table>
            <thead>
                <tr>
                    <th style="width: 25%;">Total Aktivitas</th>
                    <th style="width: 25%;">Total Barang Masuk (+)</th>
                    <th style="width: 25%;">Total Barang Keluar (-)</th>
                    <th style="width: 25%;">Selisih Bersih</th>
                </tr>
            </thead>
            <tbody>
                <tr>
                    <td class="fw-bold">{{ number_format($summary['total_events'], 0, ',', '.') }} Catatan</td>
                    <td class="fw-bold text-success">+{{ $fmtQty($summary['total_in']) }} Unit</td>
                    <td class="fw-bold text-danger">-{{ $fmtQty($summary['total_out']) }} Unit</td>
                    <td class="fw-bold">{{ $summary['net_movement'] > 0 ? '+' : '' }}{{ $fmtQty($summary['net_movement']) }} Unit</td>
                </tr>
            </tbody>
        </table>
    </div>

    <!-- Filter Card (Layar Web) -->
    <div class="card card-custom p-3 mb-4 d-print-none">
        <form method="GET" action="{{ route('stocks.history') }}" class="row g-2 align-items-end">
            <div class="col-6 col-md-2">
                <label class="form-label small text-muted mb-1">Periode</label>
                <select name="period" class="form-select form-select-sm" onchange="if(this.value !== 'custom') this.form.submit()">
                    <option value="today" {{ $period === 'today' ? 'selected' : '' }}>Hari Ini</option>
                    <option value="yesterday" {{ $period === 'yesterday' ? 'selected' : '' }}>Kemarin</option>
                    <option value="this_week" {{ $period === 'this_week' ? 'selected' : '' }}>Minggu Ini</option>
                    <option value="this_month" {{ $period === 'this_month' ? 'selected' : '' }}>Bulan Ini</option>
                    <option value="this_year" {{ $period === 'this_year' ? 'selected' : '' }}>Tahun Ini</option>
                    <option value="all" {{ $period === 'all' ? 'selected' : '' }}>Semua Waktu</option>
                    <option value="custom" {{ $period === 'custom' ? 'selected' : '' }}>Kustom</option>
                </select>
            </div>
            <div class="col-6 col-md-2">
                <label class="form-label small text-muted mb-1">Dari Tanggal</label>
                <input type="date" name="start_date" class="form-control form-control-sm" value="{{ $start ? $start->format('Y-m-d') : '' }}">
            </div>
            <div class="col-6 col-md-2">
                <label class="form-label small text-muted mb-1">Sampai Tanggal</label>
                <input type="date" name="end_date" class="form-control form-control-sm" value="{{ $end ? $end->format('Y-m-d') : '' }}">
            </div>
            <div class="col-6 col-md-2">
                <label class="form-label small text-muted mb-1">Arah Mutasi</label>
                <select name="direction" class="form-select form-select-sm">
                    <option value="">Semua (Masuk & Keluar)</option>
                    <option value="in" {{ request('direction') === 'in' ? 'selected' : '' }}>Barang Masuk (+)</option>
                    <option value="out" {{ request('direction') === 'out' ? 'selected' : '' }}>Barang Keluar (-)</option>
                </select>
            </div>
            <div class="col-6 col-md-2">
                <label class="form-label small text-muted mb-1">Jenis Transaksi</label>
                <select name="type" class="form-select form-select-sm">
                    <option value="">Semua Jenis</option>
                    <option value="purchase" {{ request('type') === 'purchase' ? 'selected' : '' }}>Pengambilan Gudang / PO</option>
                    <option value="sale" {{ request('type') === 'sale' ? 'selected' : '' }}>Penjualan Kasir (POS)</option>
                    <option value="sale_return" {{ request('type') === 'sale_return' ? 'selected' : '' }}>Retur & Tukar Barang</option>
                    <option value="purchase_return" {{ request('type') === 'purchase_return' ? 'selected' : '' }}>Retur Supplier</option>
                    <option value="opname" {{ request('type') === 'opname' ? 'selected' : '' }}>Stok Opname</option>
                    <option value="adjustment" {{ request('type') === 'adjustment' ? 'selected' : '' }}>Manual / Retur Rusak</option>
                    <option value="initial" {{ request('type') === 'initial' ? 'selected' : '' }}>Stok Awal</option>
                </select>
            </div>
            <div class="col-6 col-md-2">
                <label class="form-label small text-muted mb-1">Kategori</label>
                <select name="category_id" class="form-select form-select-sm">
                    <option value="">Semua Kategori</option>
                    @foreach($categories as $cat)
                        <option value="{{ $cat->id }}" {{ request('category_id') == $cat->id ? 'selected' : '' }}>{{ $cat->name }}</option>
                    @endforeach
                </select>
            </div>

            <div class="col-12 col-md-5">
                <label class="form-label small text-muted mb-1">Cari Produk, SKU, No. Referensi, atau Catatan</label>
                <div class="input-group input-group-sm">
                    <span class="input-group-text bg-light border-end-0 text-muted"><i class="bi bi-search"></i></span>
                    <input type="text" name="search" class="form-control border-start-0" placeholder="Ketik nama produk, SKU, INV/PO/AMB, alasan..." value="{{ request('search') }}">
                </div>
            </div>
            <div class="col-6 col-md-3">
                <label class="form-label small text-muted mb-1">Filter Produk Spesifik</label>
                <select name="product_id" class="form-select form-select-sm">
                    <option value="">Semua Produk</option>
                    @foreach($products as $prod)
                        <option value="{{ $prod->id }}" {{ request('product_id') == $prod->id ? 'selected' : '' }}>
                            {{ $prod->name }} ({{ $prod->sku }})
                        </option>
                    @endforeach
                </select>
            </div>
            <div class="col-6 col-md-2">
                <label class="form-label small text-muted mb-1">Petugas</label>
                <select name="user_id" class="form-select form-select-sm">
                    <option value="">Semua Petugas</option>
                    @foreach($users as $usr)
                        <option value="{{ $usr->id }}" {{ request('user_id') == $usr->id ? 'selected' : '' }}>{{ $usr->name }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-12 col-md-2 d-flex gap-1">
                <button type="submit" class="btn btn-primary-custom btn-sm w-100">
                    <i class="bi bi-funnel me-1"></i> Terapkan
                </button>
                <a href="{{ route('stocks.history') }}" class="btn btn-light border btn-sm" title="Reset Filter">
                    <i class="bi bi-arrow-counterclockwise"></i>
                </a>
            </div>
        </form>
    </div>

    <!-- Movements Table -->
    <div class="card card-custom">
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0">
                <thead class="table-light small">
                    <tr>
                        <th style="width: 45px;">#</th>
                        <th style="width: 125px;">Tanggal & Jam</th>
                        <th>Produk</th>
                        <th style="width: 155px;">Jenis Transaksi</th>
                        <th class="text-center" style="width: 85px;">Saldo Awal</th>
                        <th class="text-center text-success" style="width: 90px;">Masuk (+)</th>
                        <th class="text-center text-danger" style="width: 95px;">Keluar (-)</th>
                        <th class="text-center fw-bold" style="width: 85px;">Saldo Akhir</th>
                        <th style="width: 115px;">Petugas</th>
                        <th>Keterangan / Referensi</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($movements as $idx => $m)
                        @php
                            $unitShort = $m->product?->unit?->short_name ?? 'pcs';
                            $refUrl = $m->reference_url;
                        @endphp
                        <tr>
                            <td>{{ $movements->firstItem() + $idx }}</td>
                            <td class="small">
                                <div class="fw-semibold text-dark">{{ $m->created_at->format('d/m/Y') }}</div>
                                <small class="text-muted">{{ $m->created_at->format('H:i:s') }}</small>
                            </td>
                            <td>
                                @if($m->product)
                                    <a href="{{ route('stocks.card', $m->product_id) }}" class="fw-bold text-dark text-decoration-none d-block" title="Lihat Kartu Stok Produk Ini">
                                        {{ $m->product->name }}
                                    </a>
                                    <small class="text-muted font-monospace">{{ $m->product->sku }}</small>
                                    @if($m->product->category)
                                        <small class="text-muted">&bull; {{ $m->product->category->name }}</small>
                                    @endif
                                @else
                                    <span class="text-muted fst-italic">Produk Dihapus</span>
                                @endif
                            </td>
                            <td>
                                <span class="badge {{ $m->type_badge_class }} px-2 py-1">{{ $m->type_label }}</span>
                            </td>
                            <td class="text-center text-muted">{{ $fmtQty($m->stock_before) }}</td>
                            <td class="text-center fw-bold text-success">
                                {{ $m->qty_in > 0 ? '+' . $fmtQty($m->qty_in) . ' ' . $unitShort : '-' }}
                            </td>
                            <td class="text-center fw-bold text-danger">
                                @if($m->is_damaged_return)
                                    <span class="badge bg-danger-subtle text-danger border border-danger-subtle" title="Barang rusak tidak masuk stok layak jual">
                                        Rusak: {{ $fmtQty($m->qty_out) }}
                                    </span>
                                @elseif($m->qty_out > 0)
                                    -{{ $fmtQty($m->qty_out) }} {{ $unitShort }}
                                @else
                                    -
                                @endif
                            </td>
                            <td class="text-center fw-bold text-dark">{{ $fmtQty($m->stock_after) }}</td>
                            <td class="small">{{ $m->user?->name ?? 'Sistem' }}</td>
                            <td class="small text-muted">
                                <div>{{ $m->notes ?? '-' }}</div>
                                @if($refUrl)
                                    <a href="{{ $refUrl }}" class="small text-primary text-decoration-none d-print-none">
                                        <i class="bi bi-box-arrow-up-right me-1"></i>Lihat Dokumen Asal
                                    </a>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="10" class="text-center py-5 text-muted">
                                <i class="bi bi-inbox fs-1 d-block mb-2 text-secondary"></i>
                                Tidak ada riwayat keluar masuk barang sesuai filter yang dipilih.
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if($movements->hasPages())
            <div class="p-3 border-top d-print-none">
                {{ $movements->links() }}
            </div>
        @endif
    </div>

    <!-- Blok Tanda Tangan (Khusus Print) -->
    <div class="d-none d-print-block mt-4">
        <table style="width: 100%; border: none;">
            <tr style="border: none;">
                <td style="width: 50%; border: none; text-align: center; padding-top: 20px;">
                    <p style="margin-bottom: 50px;">Petugas Gudang / Inventaris,</p>
                    <p class="fw-bold mb-0" style="text-decoration: underline;">{{ auth()->user()->name }}</p>
                </td>
                <td style="width: 50%; border: none; text-align: center; padding-top: 20px;">
                    <p style="margin-bottom: 50px;">Mengetahui (Owner / Manajer),</p>
                    <p class="fw-bold mb-0" style="text-decoration: underline;">( .................................................. )</p>
                </td>
            </tr>
        </table>
    </div>
</div>
@endsection

