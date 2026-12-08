@extends('layouts.app')

@section('title', 'Transfer Stok Antar Cabang')

@section('content')
@php
    $fmtQty = fn ($v) => rtrim(rtrim(number_format((float) $v, 3, ',', '.'), '0'), ',') ?: '0';
@endphp
<div class="container-fluid px-0">
    <div class="d-flex flex-column flex-md-row justify-content-between align-items-md-center gap-3 mb-4">
        <div>
            <h4 class="fw-bold mb-1">Transfer Stok Antar Cabang</h4>
            <p class="text-muted small mb-0">Pemindahan stok fisik barang dari satu cabang ke cabang lain beserta pencatatan mutasi kartu stok otomatis</p>
        </div>
        <a href="{{ route('stock-transfers.create') }}" class="btn btn-primary-custom shadow-sm d-flex align-items-center gap-1">
            <i class="bi bi-plus-circle-fill"></i> Buat Transfer Stok Baru
        </a>
    </div>

    <div class="card card-custom">
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0">
                <thead class="table-light">
                    <tr>
                        <th style="width: 45px;">#</th>
                        <th>No. Transfer</th>
                        <th>Tanggal</th>
                        <th>Dari Cabang</th>
                        <th>Ke Cabang Tujuan</th>
                        <th>Petugas</th>
                        <th class="text-center">Total Unit</th>
                        <th>Catatan</th>
                        <th class="text-center" style="width: 90px;">Bukti</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($transfers as $idx => $trf)
                        <tr>
                            <td>{{ $transfers->firstItem() + $idx }}</td>
                            <td>
                                <a href="{{ route('stock-transfers.show', $trf->id) }}" class="fw-bold text-primary font-monospace text-decoration-none">
                                    {{ $trf->transfer_number }}
                                </a>
                            </td>
                            <td class="small">{{ $trf->transfer_date->format('d/m/Y H:i') }}</td>
                            <td>
                                <span class="badge bg-danger-subtle text-danger border border-danger-subtle px-2 py-1">
                                    <i class="bi bi-box-arrow-up me-1"></i>{{ $trf->fromBranch?->name ?? '-' }}
                                </span>
                            </td>
                            <td>
                                <span class="badge bg-success-subtle text-success border border-success-subtle px-2 py-1">
                                    <i class="bi bi-box-arrow-in-down me-1"></i>{{ $trf->toBranch?->name ?? '-' }}
                                </span>
                            </td>
                            <td class="small">{{ $trf->user?->name ?? '-' }}</td>
                            <td class="text-center fw-bold">{{ $fmtQty($trf->total_qty) }} Unit ({{ $trf->details->count() }} Item)</td>
                            <td class="small text-muted">{{ $trf->notes ?: '-' }}</td>
                            <td class="text-center">
                                <a href="{{ route('stock-transfers.show', $trf->id) }}" class="btn btn-sm btn-light border" title="Lihat & Cetak Surat Jalan">
                                    <i class="bi bi-eye text-primary"></i>
                                </a>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="9" class="text-center py-5 text-muted">Belum ada riwayat transfer stok antar cabang.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if($transfers->hasPages())
            <div class="p-3 border-top">
                {{ $transfers->links() }}
            </div>
        @endif
    </div>
</div>
@endsection

