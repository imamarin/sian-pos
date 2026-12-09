@extends('layouts.app')

@section('title', 'Detail Voucher ' . $voucher->code)

@section('content')
<div class="container-fluid px-0" style="max-width: 960px;">
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-4">
        <div>
            <h4 class="fw-bold mb-1">Detail Voucher: <span class="text-primary font-monospace">{{ $voucher->code }}</span></h4>
            <p class="text-muted small mb-0">{{ $voucher->name }}</p>
        </div>
        <div class="d-flex gap-2">
            <a href="{{ route('vouchers.print', ['id' => $voucher->id]) }}" target="_blank" class="btn btn-dark btn-sm rounded-pill px-3">
                <i class="bi bi-printer me-1"></i> Cetak Kupon Barcode
            </a>
            @if($voucher->batch_code)
                <a href="{{ route('vouchers.print', ['batch' => $voucher->batch_code]) }}" target="_blank" class="btn btn-outline-success btn-sm rounded-pill px-3">
                    <i class="bi bi-layers me-1"></i> Cetak Seluruh Batch
                </a>
            @endif
            <a href="{{ route('vouchers.index') }}" class="btn btn-outline-secondary btn-sm rounded-pill px-3">
                <i class="bi bi-arrow-left me-1"></i> Kembali
            </a>
        </div>
    </div>

    <div class="row g-4 mb-4">
        <!-- Kartu Kupon & Barcode Preview -->
        <div class="col-12 col-md-5">
            <div class="card card-custom p-4 h-100 text-center d-flex flex-column justify-content-center" style="border: 2px dashed #4f46e5;">
                <span class="badge bg-primary-subtle text-primary rounded-pill mx-auto mb-2 px-3 py-1">{{ $voucher->type_label }}</span>
                <h5 class="fw-bold text-dark mb-1">{{ $voucher->name }}</h5>
                <div class="display-6 fw-bold {{ $voucher->type === 'free_item' ? 'text-success' : 'text-primary' }} my-2">
                    {{ $voucher->value_display }}
                </div>
                <div class="my-3 d-flex justify-content-center">
                    {!! $barcodeSvg !!}
                </div>
                <div class="font-monospace fw-bold fs-5 tracking-wide text-dark">{{ $voucher->code }}</div>
                <small class="text-muted mt-2">
                    @if($voucher->valid_until)
                        Berlaku s/d {{ $voucher->valid_until->format('d/m/Y H:i') }}
                    @else
                        Tidak ada batas kedaluwarsa
                    @endif
                </small>
            </div>
        </div>

        <!-- Informasi Aturan Voucher -->
        <div class="col-12 col-md-7">
            <div class="card card-custom p-4 h-100">
                <h6 class="fw-bold mb-3"><i class="bi bi-info-circle text-primary me-1"></i> Pengaturan & Syarat Voucher</h6>
                <table class="table table-sm table-borderless small mb-0">
                    <tr>
                        <td class="text-muted" style="width: 40%;">Status</td>
                        <td class="fw-bold text-uppercase">{{ $voucher->computed_status }}</td>
                    </tr>
                    <tr>
                        <td class="text-muted">Cakupan Produk</td>
                        <td class="fw-semibold">{{ $voucher->scope_label }}</td>
                    </tr>
                    @if($voucher->scope_type !== 'all' && $voucher->targets->isNotEmpty())
                        <tr>
                            <td class="text-muted align-top">Target Berlaku</td>
                            <td>
                                @foreach($voucher->targets as $t)
                                    <span class="badge bg-light text-dark border mb-1">
                                        @if($t->category)
                                            {{ $t->category->name }}
                                        @else
                                            {{ $t->product_name ?: $t->product?->name }} ({{ $t->product_sku }})
                                        @endif
                                    </span>
                                @endforeach
                            </td>
                        </tr>
                    @endif
                    <tr>
                        <td class="text-muted">Minimal Belanja</td>
                        <td class="fw-semibold">{{ (float) $voucher->min_purchase > 0 ? 'Rp ' . number_format($voucher->min_purchase, 0, ',', '.') : 'Tanpa minimal' }}</td>
                    </tr>
                    <tr>
                        <td class="text-muted">Kuota Pemakaian</td>
                        <td class="fw-semibold">
                            Terpakai {{ $voucher->used_count }} / {{ is_null($voucher->usage_limit) ? 'Tanpa batas' : $voucher->usage_limit }}
                            @if($voucher->per_customer_limit)
                                <span class="text-muted">(Maks {{ $voucher->per_customer_limit }}x / member)</span>
                            @endif
                        </td>
                    </tr>
                    <tr>
                        <td class="text-muted">Cabang Berlaku</td>
                        <td class="fw-semibold">{{ $voucher->branch?->name ?? 'Semua Cabang (Lintas Cabang)' }}</td>
                    </tr>
                    <tr>
                        <td class="text-muted">Target Pelanggan</td>
                        <td class="fw-semibold">
                            @if($voucher->member_level)
                                Khusus Member Level {{ strtoupper($voucher->member_level) }}
                            @elseif($voucher->member_only)
                                Khusus Member Terdaftar
                            @else
                                Semua Pelanggan (Termasuk Non-Member / Umum)
                            @endif
                        </td>
                    </tr>
                    @if($voucher->batch_code)
                        <tr>
                            <td class="text-muted">Kode Batch</td>
                            <td class="font-monospace">{{ $voucher->batch_code }}</td>
                        </tr>
                    @endif
                    @if($voucher->notes)
                        <tr>
                            <td class="text-muted">Catatan</td>
                            <td>{{ $voucher->notes }}</td>
                        </tr>
                    @endif
                </table>
            </div>
        </div>
    </div>

    <!-- Riwayat Penukaran -->
    <div class="card card-custom">
        <div class="card-header bg-white border-bottom py-3">
            <h6 class="fw-bold mb-0"><i class="bi bi-clock-history text-primary me-1"></i> Riwayat Pemakaian Voucher Ini ({{ $voucher->usages->count() }})</h6>
        </div>
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0 small">
                <thead class="table-light">
                    <tr>
                        <th>#</th>
                        <th>Waktu</th>
                        <th>No. Invoice</th>
                        <th>Cabang</th>
                        <th>Pelanggan</th>
                        <th>Kasir</th>
                        <th class="text-end">Potongan Voucher</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($voucher->usages as $idx => $u)
                        <tr>
                            <td>{{ $idx + 1 }}</td>
                            <td>{{ $u->used_at?->format('d/m/Y H:i') ?? '-' }}</td>
                            <td>
                                <a href="{{ route('sales.show', $u->sale_id) }}" class="fw-bold font-monospace text-decoration-none">
                                    {{ $u->sale?->invoice_number ?? '#' . $u->sale_id }}
                                </a>
                            </td>
                            <td>{{ $u->branch?->name ?? '-' }}</td>
                            <td>{{ $u->customer?->name ?? 'Umum' }}</td>
                            <td>{{ $u->user?->name ?? 'Kasir' }}</td>
                            <td class="text-end fw-bold text-danger">-Rp {{ number_format($u->discount_amount, 0, ',', '.') }}</td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="7" class="text-center py-4 text-muted">Voucher ini belum pernah ditukarkan.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
</div>
@endsection

