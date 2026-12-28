@extends('layouts.app')

@section('title', 'Bukti Penukaran Poin - ' . $redemption->redemption_number)

@section('content')
<div class="container-fluid px-0">
    <div class="d-flex justify-content-between align-items-center mb-3 d-print-none">
        <a href="{{ url()->previous() !== url()->current() ? url()->previous() : route('loyalty-points.index', ['tab' => 'history']) }}" class="btn btn-light border btn-sm rounded-pill px-3">
            <i class="bi bi-arrow-left me-1"></i> Kembali
        </a>
        <button type="button" onclick="window.print()" class="btn btn-primary-custom btn-sm rounded-pill px-4">
            <i class="bi bi-printer me-1"></i> Cetak Bukti
        </button>
    </div>

    <div class="card card-custom p-4 mx-auto" style="max-width: 520px;">
        <div class="text-center border-bottom pb-3 mb-3">
            <h5 class="fw-bold text-uppercase mb-1">{{ $storeProfile['store_name'] }}</h5>
            <div class="small text-muted">{{ $storeProfile['store_address'] }}</div>
            <div class="small text-muted">Telp: {{ $storeProfile['store_phone'] }}</div>
            <div class="mt-2">
                <span class="badge bg-warning-subtle text-warning-emphasis border border-warning-subtle px-3 py-1">
                    BUKTI PENUKARAN POIN LOYALITAS
                </span>
            </div>
        </div>

        <table class="table table-sm table-borderless small mb-3">
            <tr>
                <td class="text-muted" style="width: 42%;">No. Bukti</td>
                <td class="fw-bold font-monospace">: {{ $redemption->redemption_number }}</td>
            </tr>
            <tr>
                <td class="text-muted">Tanggal &amp; Jam</td>
                <td>: {{ $redemption->redeemed_at->format('d/m/Y H:i') }}</td>
            </tr>
            <tr>
                <td class="text-muted">Pelanggan</td>
                <td class="fw-semibold">: {{ $redemption->customer?->name ?? '-' }} ({{ $redemption->customer?->code ?? '-' }})</td>
            </tr>
            <tr>
                <td class="text-muted">Petugas</td>
                <td>: {{ $redemption->user?->name ?? 'Sistem' }}</td>
            </tr>
        </table>

        <div class="border rounded-3 p-3 bg-light mb-3">
            <div class="small text-muted mb-1">Hadiah / Reward Ditukar</div>
            <div class="fw-bold fs-6 text-dark">{{ $redemption->reward_name }}</div>
            <div class="small text-muted mt-1">Jumlah Penukaran: <strong>{{ $redemption->quantity }}x</strong></div>
            @if($redemption->product && (float) $redemption->product_qty > 0)
                @php
                    $qtyText = fmod((float) $redemption->product_qty, 1.0) == 0.0
                        ? number_format((float) $redemption->product_qty, 0, ',', '.')
                        : rtrim(rtrim(number_format((float) $redemption->product_qty, 3, ',', '.'), '0'), ',');
                @endphp
                <div class="small text-muted">
                    Produk Keluar (Stok): <strong>{{ $redemption->product->name }}</strong> ({{ $qtyText }} {{ $redemption->product->unit?->short_name ?? 'pcs' }})
                </div>
            @endif
            @if($redemption->notes)
                <div class="small text-muted mt-1">Catatan: {{ $redemption->notes }}</div>
            @endif
        </div>

        <table class="table table-sm table-bordered small mb-3">
            <tr class="table-light">
                <td>Saldo Poin Sebelum</td>
                <td class="text-end fw-semibold">{{ number_format($redemption->history?->balance_before ?? (($redemption->customer?->points ?? 0) + $redemption->points_used)) }} Poin</td>
            </tr>
            <tr>
                <td class="text-danger fw-semibold">Poin Ditukar</td>
                <td class="text-end text-danger fw-bold">-{{ number_format($redemption->points_used) }} Poin</td>
            </tr>
            <tr class="table-warning">
                <td class="fw-bold">Sisa Saldo Poin</td>
                <td class="text-end fw-bold">{{ number_format($redemption->history?->balance_after ?? ($redemption->customer?->points ?? 0)) }} Poin</td>
            </tr>
        </table>

        <div class="row text-center small mt-4 pt-2">
            <div class="col-6">
                <div class="text-muted mb-4">Petugas,</div>
                <div class="fw-bold text-decoration-underline">{{ $redemption->user?->name ?? 'Kasir' }}</div>
            </div>
            <div class="col-6">
                <div class="text-muted mb-4">Penerima,</div>
                <div class="fw-bold text-decoration-underline">{{ $redemption->customer?->name ?? 'Pelanggan' }}</div>
            </div>
        </div>
    </div>
</div>
@endsection
