@extends('layouts.app')

@section('title', 'Paket Sewa Grill')

@section('content')
<div class="container-fluid px-0">
    <div class="d-flex flex-column flex-md-row justify-content-between align-items-md-center gap-3 mb-4">
        <div>
            <h4 class="fw-bold mb-1"><i class="bi bi-box2-heart text-primary me-2"></i>Master Paket Sewa Grill</h4>
            <p class="text-muted small mb-0">Atur paket gabungan (Bahan dari produk penjualan + Alat grill + Jasa pelayanan). Saat transaksi sewa, isi paket dikunci persis sesuai master.</p>
        </div>
        <div class="d-flex flex-wrap gap-2">
            <a href="{{ route('rental-items.index') }}" class="btn btn-outline-secondary btn-sm rounded-pill px-3">
                <i class="bi bi-fire me-1"></i> Data Alat Grill
            </a>
            <a href="{{ route('rentals.index') }}" class="btn btn-outline-secondary btn-sm rounded-pill px-3">
                <i class="bi bi-list-check me-1"></i> Transaksi Sewa
            </a>
            <a href="{{ route('rental-packages.create') }}" class="btn btn-primary-custom btn-sm rounded-pill px-3">
                <i class="bi bi-plus-circle me-1"></i> Buat Paket Baru
            </a>
        </div>
    </div>

    <div class="row g-3">
        @forelse($packages as $pkg)
            <div class="col-12 col-md-6 col-xl-4">
                <div class="card card-custom h-100 p-3 d-flex flex-column justify-content-between {{ !$pkg->is_active ? 'opacity-75' : '' }}">
                    <div>
                        <div class="d-flex justify-content-between align-items-start gap-2 mb-2">
                            <div>
                                <span class="badge bg-light text-dark border font-monospace mb-1">{{ $pkg->code }}</span>
                                <h6 class="fw-bold text-dark mb-0">{{ $pkg->name }}</h6>
                            </div>
                            <span class="badge bg-primary text-white rounded-pill px-3 py-1 fw-bold fs-6">
                                Rp {{ number_format($pkg->total_price, 0, ',', '.') }}
                            </span>
                        </div>
                        @if($pkg->description)
                            <p class="small text-muted mb-2">{{ $pkg->description }}</p>
                        @endif

                        <div class="border rounded-3 p-2 bg-light small mb-2">
                            <div class="d-flex justify-content-between">
                                <span class="text-success fw-semibold"><i class="bi bi-basket me-1"></i>Bahan (Masuk Penjualan)</span>
                                <strong class="text-success">Rp {{ number_format($pkg->material_total, 0, ',', '.') }}</strong>
                            </div>
                            <div class="d-flex justify-content-between">
                                <span class="text-primary"><i class="bi bi-fire me-1"></i>Sewa Alat (Terpisah)</span>
                                <strong>Rp {{ number_format($pkg->rental_fee, 0, ',', '.') }}</strong>
                            </div>
                            <div class="d-flex justify-content-between">
                                <span class="text-secondary"><i class="bi bi-tools me-1"></i>Jasa Pelayanan (Terpisah)</span>
                                <strong>Rp {{ number_format($pkg->service_fee, 0, ',', '.') }}</strong>
                            </div>
                            @if($pkg->default_deposit > 0)
                                <div class="d-flex justify-content-between border-top mt-1 pt-1 text-muted">
                                    <span>Deposit Default</span>
                                    <span>Rp {{ number_format($pkg->default_deposit, 0, ',', '.') }}</span>
                                </div>
                            @endif
                        </div>

                        <div class="small mb-2">
                            <div class="fw-semibold text-dark mb-1">Alat Grill:</div>
                            <ul class="mb-2 ps-3 text-muted">
                                @foreach($pkg->items as $pi)
                                    <li>{{ $pi->item?->name ?? '-' }} <strong>({{ $pi->qty }}x)</strong></li>
                                @endforeach
                            </ul>

                            @if($pkg->materials->isNotEmpty())
                                <div class="fw-semibold text-dark mb-1">Bahan (Produk Jual):</div>
                                <ul class="mb-0 ps-3 text-muted">
                                    @foreach($pkg->materials as $pm)
                                        <li>
                                            {{ $pm->product?->name ?? '-' }}
                                            <strong>({{ rtrim(rtrim(number_format((float) $pm->qty, 3, ',', '.'), '0'), ',') }} {{ $pm->product?->unit?->short_name ?? 'pcs' }})</strong>
                                        </li>
                                    @endforeach
                                </ul>
                            @endif
                        </div>
                    </div>

                    <div class="d-flex justify-content-between align-items-center pt-2 mt-2 border-top">
                        @if($pkg->is_active)
                            <span class="badge bg-success-subtle text-success">Aktif</span>
                        @else
                            <span class="badge bg-secondary-subtle text-secondary">Nonaktif</span>
                        @endif
                        <div class="btn-group btn-group-sm">
                            <a href="{{ route('rental-packages.edit', $pkg->id) }}" class="btn btn-light border" title="Edit Paket">
                                <i class="bi bi-pencil-square text-primary"></i>
                            </a>
                            <form action="{{ route('rental-packages.destroy', $pkg->id) }}" method="POST" onsubmit="return confirm('Hapus paket {{ $pkg->name }}?')">
                                @csrf
                                @method('DELETE')
                                <button type="submit" class="btn btn-light border" title="Hapus">
                                    <i class="bi bi-trash text-danger"></i>
                                </button>
                            </form>
                        </div>
                    </div>
                </div>
            </div>
        @empty
            <div class="col-12">
                <div class="card card-custom p-5 text-center text-muted">
                    <i class="bi bi-box2-heart fs-1 d-block mb-2 text-secondary"></i>
                    Belum ada paket sewa grill.
                    <div class="mt-2">
                        <a href="{{ route('rental-packages.create') }}" class="btn btn-primary-custom btn-sm rounded-pill px-4">
                            <i class="bi bi-plus-circle me-1"></i> Buat Paket Pertama
                        </a>
                    </div>
                </div>
            </div>
        @endforelse
    </div>
</div>
@endsection
