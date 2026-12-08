@extends('layouts.app')

@section('title', 'Bukti Transfer Stok #' . $stockTransfer->transfer_number)

@section('content')
@php
    $fmtQty = fn ($v) => rtrim(rtrim(number_format((float) $v, 3, ',', '.'), '0'), ',') ?: '0';
@endphp
<div class="container-fluid px-0" style="max-width: 920px;">
    <div class="d-flex justify-content-between align-items-center mb-4 d-print-none">
        <div>
            <h4 class="fw-bold mb-1">Bukti Transfer Stok: {{ $stockTransfer->transfer_number }}</h4>
            <p class="text-muted small mb-0">Surat jalan & bukti serah terima pemindahan stok antar cabang</p>
        </div>
        <div class="d-flex gap-2">
            <button onclick="window.print()" class="btn btn-outline-secondary btn-sm rounded-pill px-3">
                <i class="bi bi-printer me-1"></i> Cetak Surat Jalan
            </button>
            <a href="{{ route('stock-transfers.index') }}" class="btn btn-primary-custom btn-sm rounded-pill px-3">
                <i class="bi bi-arrow-left me-1"></i> Kembali
            </a>
        </div>
    </div>

    <div class="card card-custom p-4 mb-4">
        <div class="row g-3">
            <div class="col-md-3">
                <small class="text-muted d-block">No. Transfer</small>
                <div class="fw-bold font-monospace text-primary">{{ $stockTransfer->transfer_number }}</div>
            </div>
            <div class="col-md-3">
                <small class="text-muted d-block">Tanggal Transfer</small>
                <div class="fw-bold">{{ $stockTransfer->transfer_date->format('d F Y, H:i') }}</div>
            </div>
            <div class="col-md-3">
                <small class="text-muted d-block">Dari Cabang Asal</small>
                <div class="fw-bold text-danger">{{ $stockTransfer->fromBranch?->name ?? '-' }}</div>
            </div>
            <div class="col-md-3">
                <small class="text-muted d-block">Ke Cabang Tujuan</small>
                <div class="fw-bold text-success">{{ $stockTransfer->toBranch?->name ?? '-' }}</div>
            </div>
        </div>
        @if($stockTransfer->notes)
            <div class="mt-3 pt-3 border-top small text-muted">
                <strong>Catatan:</strong> {{ $stockTransfer->notes }}
            </div>
        @endif
    </div>

    <div class="card card-custom p-4">
        <h6 class="fw-bold mb-3"><i class="bi bi-truck-flatbed text-primary me-2"></i> Rincian Barang yang Ditransfer</h6>
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0">
                <thead class="table-light small">
                    <tr>
                        <th style="width: 45px;">#</th>
                        <th>SKU</th>
                        <th>Nama Produk</th>
                        <th class="text-center">Kuantitas Transfer</th>
                        <th class="text-end">HPP Satuan</th>
                        <th>Catatan</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach($stockTransfer->details as $idx => $det)
                        <tr>
                            <td>{{ $idx + 1 }}</td>
                            <td><span class="badge bg-light text-dark border font-monospace">{{ $det->sourceProduct?->sku ?? '-' }}</span></td>
                            <td class="fw-bold text-dark">{{ $det->sourceProduct?->name ?? '-' }}</td>
                            <td class="text-center fw-bold text-primary">{{ $fmtQty($det->qty) }} {{ $det->sourceProduct?->unit?->short_name ?? 'pcs' }}</td>
                            <td class="text-end text-muted small">Rp {{ number_format((float) $det->cost_price, 0, ',', '.') }}</td>
                            <td class="small text-muted">{{ $det->notes ?: '-' }}</td>
                        </tr>
                    @endforeach
                </tbody>
                <tfoot class="table-light fw-bold">
                    <tr>
                        <td colspan="3" class="text-end">Total Kuantitas Ditransfer:</td>
                        <td class="text-center text-primary">{{ $fmtQty($stockTransfer->total_qty) }} Unit</td>
                        <td colspan="2"></td>
                    </tr>
                </tfoot>
            </table>
        </div>
    </div>

    <!-- Blok Tanda Tangan (Print) -->
    <div class="d-none d-print-block mt-4">
        <table style="width: 100%; border: none;">
            <tr style="border: none;">
                <td style="width: 50%; border: none; text-align: center; padding-top: 20px;">
                    <p style="margin-bottom: 50px;">Pengirim ({{ $stockTransfer->fromBranch?->name }}),</p>
                    <p class="fw-bold mb-0" style="text-decoration: underline;">{{ $stockTransfer->user?->name ?? 'Petugas' }}</p>
                </td>
                <td style="width: 50%; border: none; text-align: center; padding-top: 20px;">
                    <p style="margin-bottom: 50px;">Penerima ({{ $stockTransfer->toBranch?->name }}),</p>
                    <p class="fw-bold mb-0" style="text-decoration: underline;">( ........................................ )</p>
                </td>
            </tr>
        </table>
    </div>
</div>
@endsection

