@extends('layouts.app')

@section('title', 'Detail Stok Opname #' . $stockOpname->opname_number)

@section('content')
<div class="container-fluid px-0">
    <div class="d-flex justify-content-between align-items-center mb-4">
        <div>
            <h4 class="fw-bold mb-1">Dokumen Stok Opname: {{ $stockOpname->opname_number }}</h4>
            <p class="text-muted small mb-0">Rincian perbandingan persediaan fisik dan hasil rekonsiliasi stok</p>
        </div>
        <div class="d-flex gap-2">
            <button onclick="window.print()" class="btn btn-outline-secondary btn-sm rounded-pill px-3">
                <i class="bi bi-printer me-1"></i> Cetak Hasil Opname
            </button>
            <a href="{{ route('stock-opnames.index') }}" class="btn btn-primary-custom btn-sm rounded-pill px-3">
                <i class="bi bi-arrow-left me-1"></i> Kembali
            </a>
        </div>
    </div>

    <!-- Header Summary Card -->
    <div class="card card-custom p-4 mb-4">
        <div class="row g-3">
            <div class="col-md-3">
                <small class="text-muted d-block">Tanggal Pelaksanaan</small>
                <div class="fw-bold">{{ $stockOpname->opname_date->format('d F Y') }}</div>
            </div>
            <div class="col-md-3">
                <small class="text-muted d-block">Petugas Pelaksana</small>
                <div class="fw-bold">{{ $stockOpname->user?->name ?? 'Admin' }}</div>
            </div>
            <div class="col-md-3">
                <small class="text-muted d-block">Status Penyesuaian</small>
                <span class="badge bg-success-subtle text-success border border-success-subtle px-3 py-1 rounded-pill">
                    Telah Disesuaikan ke Stok Fisik
                </span>
            </div>
            <div class="col-md-3">
                <small class="text-muted d-block">Catatan Dokumen</small>
                <div class="text-secondary small">{{ $stockOpname->notes ?? '-' }}</div>
            </div>
        </div>
    </div>

    <!-- Details Table -->
    <div class="card card-custom">
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0">
                <thead class="table-light">
                    <tr>
                        <th style="width: 50px;">#</th>
                        <th>Kode SKU</th>
                        <th>Nama Produk</th>
                        <th class="text-center">Stok Sistem</th>
                        <th class="text-center">Stok Fisik Nyata</th>
                        <th class="text-center">Selisih Unit</th>
                        <th class="text-center">% Selisih</th>
                        <th class="text-end">Harga Modal (HPP)</th>
                        <th class="text-end">Estimasi Nilai Selisih</th>
                        <th>Keterangan</th>
                    </tr>
                </thead>
                <tbody>
                    @php
                        $totalDiffValue = 0.0;
                        $totalSystemStock = 0.0;
                        $totalPhysicalStock = 0.0;
                        $totalDiffUnit = 0.0;
                        $fmtQty = fn ($v) => rtrim(rtrim(number_format((float) $v, 3, ',', '.'), '0'), ',');
                    @endphp
                    @foreach($stockOpname->details as $index => $det)
                        @php
                            $sysQty = (float) $det->system_stock;
                            $physQty = (float) $det->physical_stock;
                            $diffQty = (float) $det->difference;
                            $diffValue = $diffQty * (float) $det->cost_price;
                            $totalDiffValue += $diffValue;
                            $totalSystemStock += $sysQty;
                            $totalPhysicalStock += $physQty;
                            $totalDiffUnit += $diffQty;
                        @endphp
                        <tr>
                            <td>{{ $index + 1 }}</td>
                            <td><span class="badge bg-light text-dark border font-monospace">{{ $det->product?->sku }}</span></td>
                            <td class="fw-semibold text-dark">{{ $det->product?->name }}</td>
                            <td class="text-center">{{ $fmtQty($sysQty) }}</td>
                            <td class="text-center fw-bold">{{ $fmtQty($physQty) }}</td>
                            <td class="text-center">
                                @if($diffQty > 0)
                                    <span class="badge bg-success px-3 py-1">+{{ $fmtQty($diffQty) }}</span>
                                @elseif($diffQty < 0)
                                    <span class="badge bg-danger px-3 py-1">-{{ $fmtQty(abs($diffQty)) }}</span>
                                @else
                                    <span class="badge bg-secondary px-3 py-1">Cocok (0)</span>
                                @endif
                            </td>
                            <td class="text-center">
                                @if($det->difference > 0)
                                    <span class="badge bg-success-subtle text-success border border-success-subtle px-2 py-1">{{ $det->formatted_difference_percentage }}</span>
                                @elseif($det->difference < 0)
                                    <span class="badge bg-danger-subtle text-danger border border-danger-subtle px-2 py-1">{{ $det->formatted_difference_percentage }}</span>
                                @else
                                    <span class="badge bg-secondary-subtle text-secondary border border-secondary-subtle px-2 py-1">0%</span>
                                @endif
                            </td>
                            <td class="text-end text-muted small">Rp {{ number_format($det->cost_price, 0, ',', '.') }}</td>
                            <td class="text-end fw-bold {{ $diffValue < 0 ? 'text-danger' : ($diffValue > 0 ? 'text-success' : 'text-muted') }}">
                                {{ $diffValue > 0 ? '+' : '' }}Rp {{ number_format($diffValue, 0, ',', '.') }}
                            </td>
                            <td class="small text-muted">
                                @if(!empty($det->notes))
                                    <a href="{{ route('stock-opnames.index', ['reason' => $det->notes]) }}#filtered-opname-history" class="badge bg-light text-primary border text-decoration-none" title="Lihat semua riwayat opname dengan alasan ini">
                                        {{ $det->notes }}
                                    </a>
                                @else
                                    -
                                @endif
                            </td>
                        </tr>
                    @endforeach
                </tbody>
                @php
                    $totalSystemStock = round($totalSystemStock, 3);
                    $totalPhysicalStock = round($totalPhysicalStock, 3);
                    $totalDiffUnit = round($totalDiffUnit, 3);
                    if ($totalSystemStock > 0) {
                        $totalDiffPct = round(($totalDiffUnit / $totalSystemStock) * 100, 2);
                    } else {
                        $totalDiffPct = $totalPhysicalStock > 0 ? 100.0 : 0.0;
                    }
                    $formattedTotalDiffPct = $totalDiffPct == 0
                        ? '0%'
                        : ($totalDiffPct > 0 ? '+' : '-') . rtrim(rtrim(number_format(abs($totalDiffPct), 2, ',', '.'), '0'), ',') . '%';
                @endphp
                <tfoot class="table-light fw-bold">
                    <tr>
                        <td colspan="3" class="text-end">Total Keseluruhan:</td>
                        <td class="text-center">{{ $fmtQty($totalSystemStock) }}</td>
                        <td class="text-center">{{ $fmtQty($totalPhysicalStock) }}</td>
                        <td class="text-center {{ $totalDiffUnit < 0 ? 'text-danger' : ($totalDiffUnit > 0 ? 'text-success' : 'text-dark') }}">
                            {{ $totalDiffUnit > 0 ? '+' . $fmtQty($totalDiffUnit) : ($totalDiffUnit < 0 ? '-' . $fmtQty(abs($totalDiffUnit)) : '0') }}
                        </td>
                        <td class="text-center {{ $totalDiffPct < 0 ? 'text-danger' : ($totalDiffPct > 0 ? 'text-success' : 'text-dark') }}">
                            {{ $formattedTotalDiffPct }}
                        </td>
                        <td class="text-end">Total Dampak Nilai Selisih:</td>
                        <td class="text-end {{ $totalDiffValue < 0 ? 'text-danger' : ($totalDiffValue > 0 ? 'text-success' : 'text-dark') }}">
                            {{ $totalDiffValue > 0 ? '+' : '' }}Rp {{ number_format($totalDiffValue, 0, ',', '.') }}
                        </td>
                        <td></td>
                    </tr>
                </tfoot>
            </table>
        </div>
    </div>
</div>
@endsection
