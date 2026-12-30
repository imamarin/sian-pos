@extends('layouts.app')

@section('title', 'Invoice Sewa Grill - ' . $rental->rental_number)

@section('content')
<div class="container-fluid px-0">
    <div class="d-flex justify-content-between align-items-center mb-3 d-print-none">
        <a href="{{ route('rentals.show', $rental->id) }}" class="btn btn-light border btn-sm rounded-pill px-3">
            <i class="bi bi-arrow-left me-1"></i> Kembali ke Detail
        </a>
        <button type="button" onclick="window.print()" class="btn btn-primary-custom btn-sm rounded-pill px-4">
            <i class="bi bi-printer me-1"></i> Cetak Invoice Pelanggan
        </button>
    </div>

    <div class="card card-custom p-4 mx-auto" style="max-width: 540px;">
        <div class="text-center border-bottom pb-3 mb-3">
            <h5 class="fw-bold text-uppercase mb-1">{{ $storeProfile['store_name'] }}</h5>
            <div class="small text-muted">{{ $storeProfile['store_address'] }}</div>
            <div class="small text-muted">Telp: {{ $storeProfile['store_phone'] }}</div>
            <div class="mt-2">
                <span class="badge bg-dark text-white px-3 py-1">INVOICE PENYEWAAN GRILL</span>
            </div>
        </div>

        <table class="table table-sm table-borderless small mb-3">
            <tr>
                <td class="text-muted" style="width: 38%;">No. Invoice</td>
                <td class="fw-bold font-monospace">: {{ $rental->rental_number }}</td>
            </tr>
            <tr>
                <td class="text-muted">Pelanggan</td>
                <td class="fw-semibold">: {{ $rental->customer_name }}{{ $rental->customer_phone ? ' (' . $rental->customer_phone . ')' : '' }}</td>
            </tr>
            @if($rental->type === 'package' && $rental->package_name)
                <tr>
                    <td class="text-muted">Paket</td>
                    <td class="fw-semibold">: {{ $rental->package_name }}</td>
                </tr>
            @endif
            <tr>
                <td class="text-muted">Tgl Sewa / Ambil</td>
                <td>: {{ $rental->rental_date->format('d/m/Y H:i') }}</td>
            </tr>
            <tr>
                <td class="text-muted">Jadwal Kembali</td>
                <td class="fw-semibold">: {{ $rental->due_date->format('d/m/Y H:i') }}</td>
            </tr>
        </table>

        <!-- Rincian Gabungan: Hanya Nama Bahan & Sewa Alat (TANPA harga per item & TANPA baris/nominal jasa pelayanan) -->
        <div class="border rounded-3 overflow-hidden mb-3">
            <table class="table table-sm mb-0 small">
                <thead class="table-light">
                    <tr>
                        <th style="width: 36px;" class="text-center">#</th>
                        <th>Rincian Item</th>
                        <th style="width: 90px;" class="text-center">Jumlah</th>
                    </tr>
                </thead>
                <tbody>
                    @php $rowNo = 1; @endphp
                    @foreach($rental->materialLines as $mat)
                        @php
                            $qtyFmt = fmod((float) $mat->qty, 1.0) == 0.0
                                ? number_format((float) $mat->qty, 0, ',', '.')
                                : rtrim(rtrim(number_format((float) $mat->qty, 3, ',', '.'), '0'), ',');
                        @endphp
                        <tr>
                            <td class="text-center text-muted">{{ $rowNo++ }}</td>
                            <td class="fw-semibold">{{ $mat->product_name }}</td>
                            <td class="text-center">{{ $qtyFmt }} {{ $mat->unit_name }}</td>
                        </tr>
                    @endforeach
                    @foreach($rental->equipmentLines as $eq)
                        <tr>
                            <td class="text-center text-muted">{{ $rowNo++ }}</td>
                            <td class="fw-semibold">Sewa {{ $eq->item_name }}</td>
                            <td class="text-center">{{ $eq->qty }} unit</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>

        <table class="table table-sm table-bordered small mb-3">
            <tr class="table-light">
                <td class="fw-bold fs-6">Total Tagihan</td>
                <td class="text-end fw-bold fs-6">Rp {{ number_format($rental->grand_total, 0, ',', '.') }}</td>
            </tr>
            @if((float) $rental->deposit_amount > 0)
                <tr>
                    <td>Deposit Jaminan ({{ strtoupper($rental->deposit_status) }})</td>
                    <td class="text-end">Rp {{ number_format($rental->deposit_amount, 0, ',', '.') }}</td>
                </tr>
            @endif
            <tr>
                <td>Dibayar ({{ strtoupper($rental->payment_method) }})</td>
                <td class="text-end">Rp {{ number_format($rental->paid_amount, 0, ',', '.') }}</td>
            </tr>
            @if($rental->remaining_payment > 0)
                <tr class="table-warning">
                    <td class="fw-semibold">Sisa Pembayaran</td>
                    <td class="text-end fw-bold">Rp {{ number_format($rental->remaining_payment, 0, ',', '.') }}</td>
                </tr>
            @endif
        </table>

        <div class="text-center small text-muted mt-3">
            Terima kasih telah menggunakan layanan kami.<br>
            Mohon mengembalikan alat tepat waktu dan dalam kondisi baik.
        </div>
    </div>
</div>
@endsection
