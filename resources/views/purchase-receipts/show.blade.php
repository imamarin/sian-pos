@extends('layouts.app')

@section('title', 'Bukti Pengambilan Gudang #' . $purchaseReceipt->receipt_number)

@section('content')
<div class="container-fluid px-0" style="max-width: 920px;">
    <div class="d-flex justify-content-between align-items-center mb-4 d-print-none">
        <div>
            <h4 class="fw-bold mb-1">Bukti Pengambilan Barang Gudang: {{ $purchaseReceipt->receipt_number }}</h4>
            <p class="text-muted small mb-0">Dokumen serah terima barang dari stok Owner ke stok toko / etalase POS</p>
        </div>
        <div class="d-flex gap-2">
            @if($purchaseReceipt->purchase && $purchaseReceipt->purchase->total_remaining_qty > 0)
                <a href="{{ route('purchase-receipts.create', $purchaseReceipt->purchase_id) }}" class="btn btn-outline-primary btn-sm rounded-pill px-3">
                    <i class="bi bi-plus-circle me-1"></i> Ambil Sisa PO Ini
                </a>
            @endif
            <button onclick="window.print()" class="btn btn-outline-secondary btn-sm rounded-pill px-3">
                <i class="bi bi-printer me-1"></i> Cetak Bukti
            </button>
            <a href="{{ route('purchase-receipts.index') }}" class="btn btn-primary-custom btn-sm rounded-pill px-3">
                <i class="bi bi-arrow-left me-1"></i> Kembali
            </a>
        </div>
    </div>

    <!-- Header Kop Print -->
    <div class="d-none d-print-block mb-3 border-bottom pb-2">
        <h4 class="fw-bold mb-0 text-uppercase">{{ \App\Models\Setting::get('store_name', 'Kasir POS') }}</h4>
        <div class="small text-muted">{{ \App\Models\Setting::get('store_address', '') }} &bull; Telp: {{ \App\Models\Setting::get('store_phone', '-') }}</div>
        <div class="text-center mt-2">
            <h5 class="fw-bold text-decoration-underline mb-0">BUKTI SERAH TERIMA / PENGAMBILAN BARANG GUDANG</h5>
            <div class="small">No. Dokumen: <strong>{{ $purchaseReceipt->receipt_number }}</strong></div>
        </div>
    </div>

    <!-- Header Summary -->
    <div class="card card-custom p-4 mb-4">
        <div class="row g-3">
            <div class="col-md-3">
                <small class="text-muted d-block">No. Pengambilan</small>
                <div class="fw-bold font-monospace text-primary">{{ $purchaseReceipt->receipt_number }}</div>
            </div>
            <div class="col-md-3">
                <small class="text-muted d-block">Tanggal Pengambilan</small>
                <div class="fw-bold">{{ $purchaseReceipt->receipt_date->format('d F Y, H:i') }}</div>
            </div>
            <div class="col-md-3">
                <small class="text-muted d-block">Referensi PO & Supplier</small>
                <a href="{{ route('purchases.show', $purchaseReceipt->purchase_id) }}" class="fw-bold font-monospace text-decoration-none">
                    {{ $purchaseReceipt->purchase?->purchase_number ?? '-' }}
                </a>
                <div class="small text-muted">{{ $purchaseReceipt->purchase?->supplier?->name ?? '-' }}</div>
            </div>
            <div class="col-md-3">
                <small class="text-muted d-block">Cabang & Petugas Penerima</small>
                <div class="fw-bold text-primary">{{ $purchaseReceipt->branch?->name ?? 'Cabang Pusat' }}</div>
                <small class="text-muted">{{ $purchaseReceipt->user?->name ?? 'Gudang' }}</small>
            </div>
        </div>
        @if($purchaseReceipt->notes)
            <div class="mt-3 pt-3 border-top small text-muted">
                <strong>Catatan Serah Terima:</strong> {{ $purchaseReceipt->notes }}
            </div>
        @endif
    </div>

    <!-- Details Table -->
    <div class="card card-custom p-4 mb-4">
        <h6 class="fw-bold mb-3"><i class="bi bi-boxes text-success me-2"></i> Rincian Barang yang Dimasukkan ke Stok Toko</h6>
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0">
                <thead class="table-light small">
                    <tr>
                        <th style="width: 45px;">#</th>
                        <th>Kode SKU</th>
                        <th>Nama Produk</th>
                        <th class="text-center">Qty Masuk Stok</th>
                        <th class="text-end">HPP Satuan</th>
                        <th class="text-center">Sisa di Owner (PO Ini)</th>
                        <th>Catatan Item</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach($purchaseReceipt->details as $idx => $det)
                        @php
                            $poDetail = $det->purchaseDetail;
                            $sisaNow = $poDetail ? $poDetail->remaining_qty : 0;
                        @endphp
                        <tr>
                            <td>{{ $idx + 1 }}</td>
                            <td><span class="badge bg-light text-dark border font-monospace">{{ $det->product?->sku ?? '-' }}</span></td>
                            <td class="fw-bold text-dark">{{ $det->product?->name ?? '-' }}</td>
                            <td class="text-center">
                                <span class="badge bg-success-subtle text-success border border-success-subtle px-3 py-1 fs-6">
                                    +{{ number_format($det->qty_received, 0, ',', '.') }} {{ $det->product?->unit?->short_name }}
                                </span>
                            </td>
                            <td class="text-end text-muted small">Rp {{ number_format($det->cost_price, 0, ',', '.') }}</td>
                            <td class="text-center">
                                @if($sisaNow > 0)
                                    <span class="badge bg-warning-subtle text-warning-emphasis border border-warning-subtle px-2 py-1">{{ $sisaNow }} {{ $det->product?->unit?->short_name }}</span>
                                @else
                                    <span class="badge bg-light text-muted border px-2 py-1">0 (Lunas Diambil)</span>
                                @endif
                            </td>
                            <td class="small text-muted">{{ $det->notes ?: '-' }}</td>
                        </tr>
                    @endforeach
                </tbody>
                <tfoot class="table-light fw-bold">
                    <tr>
                        <td colspan="3" class="text-end">Total Kuantitas Masuk ke Stok:</td>
                        <td class="text-center text-success fs-6">+{{ number_format($purchaseReceipt->total_qty_received, 0, ',', '.') }} Unit</td>
                        <td colspan="3"></td>
                    </tr>
                </tfoot>
            </table>
        </div>
    </div>

    <!-- Blok Tanda Tangan (Khusus Cetak) -->
    <div class="d-none d-print-block mt-4">
        <table style="width: 100%; border: none;">
            <tr style="border: none;">
                <td style="width: 50%; border: none; text-align: center; padding-top: 20px;">
                    <p style="margin-bottom: 50px;">Diserahkan Oleh (Owner / Pembelian),</p>
                    <p class="fw-bold mb-0" style="text-decoration: underline;">{{ $purchaseReceipt->purchase?->user?->name ?? '( ........................................ )' }}</p>
                </td>
                <td style="width: 50%; border: none; text-align: center; padding-top: 20px;">
                    <p style="margin-bottom: 50px;">Diambil & Diterima Oleh (Tim Gudang),</p>
                    <p class="fw-bold mb-0" style="text-decoration: underline;">{{ $purchaseReceipt->user?->name ?? 'Petugas Gudang' }}</p>
                </td>
            </tr>
        </table>
    </div>
</div>
@endsection

