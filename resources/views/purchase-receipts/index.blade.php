@extends('layouts.app')

@section('title', 'Pengambilan Barang Gudang dari Owner')

@section('content')
<div class="container-fluid px-0">
    <div class="d-flex flex-column flex-md-row justify-content-between align-items-md-center gap-3 mb-4">
        <div>
            <h4 class="fw-bold mb-1">Pengambilan Barang Gudang (Dari Stok Owner)</h4>
            <p class="text-muted small mb-0">Pendataan dan pengambilan bertahap barang hasil pembelian Owner ke stok toko / etalase POS</p>
        </div>
        <div class="d-flex gap-2">
            @if(auth()->user()->hasPermission('purchases.manage'))
                <a href="{{ route('purchases.index') }}" class="btn btn-outline-secondary btn-sm rounded-pill px-3 d-flex align-items-center gap-1">
                    <i class="bi bi-bag-check"></i> Daftar Pembelian (PO)
                </a>
            @endif
        </div>
    </div>

    <!-- KPI Summary Cards -->
    <div class="row g-3 mb-4">
        <div class="col-12 col-md-4">
            <div class="card card-custom p-3 border-start border-4 border-warning">
                <div class="d-flex justify-content-between align-items-center">
                    <div>
                        <small class="text-muted d-block">PO Memiliki Sisa di Owner</small>
                        <h4 class="fw-bold text-dark mb-0">{{ number_format($summary['pending_po_count'], 0, ',', '.') }} <small class="fs-6 fw-normal text-muted">PO</small></h4>
                    </div>
                    <div class="rounded-circle bg-warning-subtle text-warning p-3">
                        <i class="bi bi-hourglass-split fs-4"></i>
                    </div>
                </div>
            </div>
        </div>
        <div class="col-12 col-md-4">
            <div class="card card-custom p-3 border-start border-4 border-primary">
                <div class="d-flex justify-content-between align-items-center">
                    <div>
                        <small class="text-muted d-block">Total Sisa Barang di Owner</small>
                        <h4 class="fw-bold text-primary mb-0">
                            {{ number_format($summary['total_owner_units'], 0, ',', '.') }}
                            <small class="fs-6 fw-normal text-muted">Unit ({{ $summary['total_owner_products'] }} Produk)</small>
                        </h4>
                    </div>
                    <div class="rounded-circle bg-primary-subtle text-primary p-3">
                        <i class="bi bi-boxes fs-4"></i>
                    </div>
                </div>
            </div>
        </div>
        <div class="col-12 col-md-4">
            <div class="card card-custom p-3 border-start border-4 border-success">
                <div class="d-flex justify-content-between align-items-center">
                    <div>
                        <small class="text-muted d-block">Total Transaksi Pengambilan Gudang</small>
                        <h4 class="fw-bold text-success mb-0">{{ number_format($summary['total_receipts_count'], 0, ',', '.') }} <small class="fs-6 fw-normal text-muted">Dokumen</small></h4>
                    </div>
                    <div class="rounded-circle bg-success-subtle text-success p-3">
                        <i class="bi bi-box-arrow-in-down fs-4"></i>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Navigation Tabs -->
    <ul class="nav nav-pills mb-3 gap-2">
        <li class="nav-item">
            <a class="nav-link rounded-pill px-4 {{ $tab === 'queue' ? 'active bg-primary text-white shadow-sm' : 'bg-white text-dark border' }}"
               href="{{ route('purchase-receipts.index', ['tab' => 'queue']) }}">
                <i class="bi bi-list-check me-1"></i> Antrean PO di Owner
                @if($summary['pending_po_count'] > 0)
                    <span class="badge {{ $tab === 'queue' ? 'bg-warning text-dark' : 'bg-warning-subtle text-warning-emphasis' }} ms-1 rounded-pill">{{ $summary['pending_po_count'] }}</span>
                @endif
            </a>
        </li>
        <li class="nav-item">
            <a class="nav-link rounded-pill px-4 {{ $tab === 'owner_stock' ? 'active bg-primary text-white shadow-sm' : 'bg-white text-dark border' }}"
               href="{{ route('purchase-receipts.index', ['tab' => 'owner_stock']) }}">
                <i class="bi bi-box-seam me-1"></i> Rekap Sisa di Owner per Produk
                <span class="badge {{ $tab === 'owner_stock' ? 'bg-light text-primary' : 'bg-light text-secondary border' }} ms-1 rounded-pill">{{ $summary['total_owner_products'] }}</span>
            </a>
        </li>
        <li class="nav-item">
            <a class="nav-link rounded-pill px-4 {{ $tab === 'history' ? 'active bg-primary text-white shadow-sm' : 'bg-white text-dark border' }}"
               href="{{ route('purchase-receipts.index', ['tab' => 'history']) }}">
                <i class="bi bi-clock-history me-1"></i> Riwayat Pengambilan Gudang
            </a>
        </li>
    </ul>

    <!-- TAB 1: ANTREAN PO DI OWNER -->
    @if($tab === 'queue')
        <div class="card card-custom p-3 mb-3">
            <form method="GET" action="{{ route('purchase-receipts.index') }}" class="row g-2 align-items-center">
                <input type="hidden" name="tab" value="queue">
                <div class="col-12 col-md-5">
                    <div class="input-group">
                        <span class="input-group-text bg-light border-end-0 text-muted"><i class="bi bi-search"></i></span>
                        <input type="text" name="search" class="form-control border-start-0" placeholder="Cari no. PO, nama supplier, atau nama produk..." value="{{ request('search') }}">
                    </div>
                </div>
                <div class="col-12 col-md-4">
                    <select name="supplier_id" class="form-select">
                        <option value="">Semua Supplier</option>
                        @foreach($suppliers as $sup)
                            <option value="{{ $sup->id }}" {{ request('supplier_id') == $sup->id ? 'selected' : '' }}>{{ $sup->name }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-12 col-md-3 d-flex gap-2">
                    <button type="submit" class="btn btn-primary-custom w-100">Filter</button>
                    @if(request()->hasAny(['search', 'supplier_id']))
                        <a href="{{ route('purchase-receipts.index', ['tab' => 'queue']) }}" class="btn btn-light border"><i class="bi bi-arrow-counterclockwise"></i></a>
                    @endif
                </div>
            </form>
        </div>

        <div class="card card-custom">
            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0">
                    <thead class="table-light">
                        <tr>
                            <th style="width: 45px;">#</th>
                            <th>No. Pembelian (PO)</th>
                            <th>Tanggal PO</th>
                            <th>Supplier & Pembeli</th>
                            <th class="text-center">Qty Beli</th>
                            <th class="text-center">Sudah Diambil</th>
                            <th class="text-center">Sisa di Owner</th>
                            <th class="text-center">Status Pengambilan</th>
                            <th class="text-center" style="width: 170px;">Aksi Gudang</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($pendingPurchases as $idx => $po)
                            @php
                                $ordered = $po->total_ordered_qty;
                                $received = $po->total_received_qty;
                                $remaining = $po->total_remaining_qty;
                                $pct = $ordered > 0 ? round(($received / $ordered) * 100) : 0;
                            @endphp
                            <tr>
                                <td>{{ $pendingPurchases->firstItem() + $idx }}</td>
                                <td>
                                    <a href="{{ route('purchases.show', $po->id) }}" class="fw-bold text-primary font-monospace text-decoration-none">
                                        {{ $po->purchase_number }}
                                    </a>
                                    <div class="small text-muted">{{ $po->details->count() }} jenis barang</div>
                                </td>
                                <td>{{ $po->purchase_date->format('d/m/Y') }}</td>
                                <td>
                                    <div class="fw-semibold text-dark">{{ $po->supplier?->name ?? '-' }}</div>
                                    <small class="text-muted">Dicatat: {{ $po->user?->name ?? 'Owner' }}</small>
                                </td>
                                <td class="text-center fw-semibold">{{ number_format($ordered, 0, ',', '.') }}</td>
                                <td class="text-center text-success fw-semibold">{{ number_format($received, 0, ',', '.') }}</td>
                                <td class="text-center">
                                    <span class="badge bg-primary-subtle text-primary border border-primary-subtle fs-6 px-3 py-1">
                                        {{ number_format($remaining, 0, ',', '.') }}
                                    </span>
                                </td>
                                <td class="text-center">
                                    @if($po->receive_status === 'partial')
                                        <span class="badge bg-info-subtle text-info border border-info-subtle px-3 py-1 rounded-pill">
                                            Diambil Sebagian ({{ $pct }}%)
                                        </span>
                                    @else
                                        <span class="badge bg-warning-subtle text-warning-emphasis border border-warning-subtle px-3 py-1 rounded-pill">
                                            Belum Diambil
                                        </span>
                                    @endif
                                </td>
                                <td class="text-center">
                                    <a href="{{ route('purchase-receipts.create', $po->id) }}" class="btn btn-primary-custom btn-sm rounded-pill px-3 shadow-sm">
                                        <i class="bi bi-box-arrow-in-down me-1"></i> Ambil Barang
                                    </a>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="9" class="text-center py-5 text-muted">
                                    <i class="bi bi-check2-circle fs-1 text-success d-block mb-2"></i>
                                    Semua barang hasil pembelian Owner sudah diambil ke stok gudang!
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            @if($pendingPurchases->hasPages())
                <div class="p-3 border-top">
                    {{ $pendingPurchases->links() }}
                </div>
            @endif
        </div>

    <!-- TAB 2: REKAP SISA DI OWNER PER PRODUK -->
    @elseif($tab === 'owner_stock')
        <div class="card card-custom">
            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0">
                    <thead class="table-light">
                        <tr>
                            <th style="width: 45px;">#</th>
                            <th>Kode SKU</th>
                            <th>Nama Produk</th>
                            <th class="text-center">Stok Toko/POS Saat Ini</th>
                            <th class="text-center">Sisa Tersimpan di Owner</th>
                            <th class="text-end">Estimasi Nilai HPP di Owner</th>
                            <th>Asal Dokumen PO (Klik untuk Ambil)</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($ownerStockByProduct as $idx => $row)
                            <tr>
                                <td>{{ $idx + 1 }}</td>
                                <td><span class="badge bg-light text-dark border font-monospace">{{ $row->product?->sku ?? '-' }}</span></td>
                                <td>
                                    <div class="fw-bold text-dark">{{ $row->product?->name ?? 'Produk' }}</div>
                                    <small class="text-muted">{{ $row->product?->category?->name ?? '-' }}</small>
                                </td>
                                <td class="text-center fw-semibold text-secondary">
                                    {{ number_format((float) ($row->product?->stock ?? 0), 0, ',', '.') }} {{ $row->product?->unit?->short_name }}
                                </td>
                                <td class="text-center">
                                    <span class="badge bg-warning-subtle text-warning-emphasis border border-warning-subtle fs-6 px-3 py-1">
                                        {{ number_format($row->total_remaining, 0, ',', '.') }} {{ $row->product?->unit?->short_name }}
                                    </span>
                                </td>
                                <td class="text-end fw-bold text-dark">
                                    Rp {{ number_format($row->estimated_value, 0, ',', '.') }}
                                </td>
                                <td>
                                    <div class="d-flex flex-wrap gap-1">
                                        @foreach($row->purchases as $refPo)
                                            <a href="{{ route('purchase-receipts.create', $refPo->purchase_id) }}"
                                               class="badge bg-primary-subtle text-primary border border-primary-subtle text-decoration-none px-2 py-1"
                                               title="Klik untuk proses pengambilan dari PO ini">
                                                {{ $refPo->purchase_number }} (Sisa: {{ $refPo->remaining }})
                                            </a>
                                        @endforeach
                                    </div>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="7" class="text-center py-5 text-muted">
                                    Tidak ada sisa stok barang yang tersimpan di Owner saat ini.
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>

    <!-- TAB 3: RIWAYAT PENGAMBILAN GUDANG -->
    @else
        <div class="card card-custom">
            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0">
                    <thead class="table-light">
                        <tr>
                            <th style="width: 45px;">#</th>
                            <th>No. Pengambilan</th>
                            <th>Tanggal Pengambilan</th>
                            <th>Referensi PO & Supplier</th>
                            <th>Cabang & Petugas Gudang</th>
                            <th class="text-center">Jumlah Masuk Stok</th>
                            <th>Catatan</th>
                            <th class="text-center" style="width: 110px;">Bukti</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($receipts as $idx => $rec)
                            <tr>
                                <td>{{ $receipts->firstItem() + $idx }}</td>
                                <td>
                                    <a href="{{ route('purchase-receipts.show', $rec->id) }}" class="fw-bold text-primary font-monospace text-decoration-none">
                                        {{ $rec->receipt_number }}
                                    </a>
                                </td>
                                <td>{{ $rec->receipt_date->format('d/m/Y H:i') }}</td>
                                <td>
                                    <a href="{{ route('purchases.show', $rec->purchase_id) }}" class="fw-semibold font-monospace text-dark text-decoration-none">
                                        {{ $rec->purchase?->purchase_number ?? '-' }}
                                    </a>
                                    <div class="small text-muted">{{ $rec->purchase?->supplier?->name ?? '-' }}</div>
                                </td>
                                <td>
                                    <div class="fw-semibold text-dark">{{ $rec->branch?->name ?? 'Pusat' }}</div>
                                    <small class="text-muted">{{ $rec->user?->name ?? 'Gudang' }}</small>
                                </td>
                                <td class="text-center">
                                    <span class="badge bg-success-subtle text-success border border-success-subtle px-3 py-1 rounded-pill">
                                        +{{ number_format($rec->total_qty_received, 0, ',', '.') }} Unit ({{ $rec->details->count() }} Item)
                                    </span>
                                </td>
                                <td class="small text-muted">{{ $rec->notes ?: '-' }}</td>
                                <td class="text-center">
                                    <a href="{{ route('purchase-receipts.show', $rec->id) }}" class="btn btn-sm btn-light border" title="Lihat & Cetak Bukti Serah Terima">
                                        <i class="bi bi-eye text-primary"></i>
                                    </a>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="8" class="text-center py-5 text-muted">Belum ada riwayat pengambilan barang oleh tim gudang.</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            @if($receipts->hasPages())
                <div class="p-3 border-top">
                    {{ $receipts->links() }}
                </div>
            @endif
        </div>
    @endif
</div>
@endsection

