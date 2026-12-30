@extends('layouts.app')

@section('title', 'Edit Produk')

@section('content')
<div class="container-fluid px-0" style="max-width: 900px;">
    <div class="d-flex justify-content-between align-items-center mb-4">
        <div>
            <h4 class="fw-bold mb-1">Edit Data Produk</h4>
            <p class="text-muted small mb-0">Ubah informasi produk, harga jual, dan kategori</p>
        </div>
        <a href="{{ route('products.index') }}" class="btn btn-outline-secondary btn-sm rounded-pill px-3">
            <i class="bi bi-arrow-left me-1"></i> Kembali
        </a>
    </div>

    <div class="card card-custom p-4">
        <form action="{{ route('products.update', $product->id) }}" method="POST" enctype="multipart/form-data">
            @csrf
            @method('PUT')

            <div class="row g-3">
                <div class="col-12 col-md-6">
                    <label class="form-label small fw-semibold">Kode SKU <span class="text-danger">*</span></label>
                    <input type="text" name="sku" class="form-control" value="{{ old('sku', $product->sku) }}" required>
                </div>

                <div class="col-12 col-md-6">
                    <label class="form-label small fw-semibold">Barcode (EAN-13 / Scanner)</label>
                    <div class="input-group">
                        <span class="input-group-text bg-light text-muted"><i class="bi bi-upc-scan"></i></span>
                        <input type="text" name="barcode" class="form-control" value="{{ old('barcode', $product->barcode) }}">
                    </div>
                </div>

                <div class="col-12">
                    <label class="form-label small fw-semibold">Nama Produk <span class="text-danger">*</span></label>
                    <input type="text" name="name" class="form-control" value="{{ old('name', $product->name) }}" required>
                </div>

                <div class="col-12 col-md-6">
                    <label class="form-label small fw-semibold">Kategori <span class="text-danger">*</span></label>
                    <select name="category_id" class="form-select" required>
                        @foreach($categories as $cat)
                            <option value="{{ $cat->id }}" {{ old('category_id', $product->category_id) == $cat->id ? 'selected' : '' }}>{{ $cat->name }}</option>
                        @endforeach
                    </select>
                </div>

                <div class="col-12 col-md-6">
                    <label class="form-label small fw-semibold">Satuan Unit <span class="text-danger">*</span></label>
                    <select name="unit_id" class="form-select" required>
                        @foreach($units as $u)
                            <option value="{{ $u->id }}" {{ old('unit_id', $product->unit_id) == $u->id ? 'selected' : '' }}>{{ $u->name }} ({{ $u->short_name }})</option>
                        @endforeach
                    </select>
                </div>

                <div class="col-12 col-md-6">
                    <label class="form-label small fw-semibold">Harga Modal / Beli (HPP) <span class="text-danger">*</span></label>
                    <div class="input-group">
                        <span class="input-group-text bg-light text-muted">Rp</span>
                        <input type="text" inputmode="numeric" name="cost_price" class="form-control input-rupiah" value="{{ old('cost_price', $product->cost_price) }}" required>
                    </div>
                </div>

                <div class="col-12 col-md-6">
                    <label class="form-label small fw-semibold">Harga Jual Konsumen <span class="text-danger">*</span></label>
                    <div class="input-group">
                        <span class="input-group-text bg-light text-muted">Rp</span>
                        <input type="text" inputmode="numeric" name="selling_price" class="form-control input-rupiah" value="{{ old('selling_price', $product->selling_price) }}" required>
                    </div>
                </div>

                <!-- Harga Khusus Member Tier -->
                <div class="col-12">
                    <div class="p-3 rounded-3 bg-light border">
                        <div class="d-flex align-items-center gap-2 mb-2">
                            <i class="bi bi-award-fill text-warning fs-5"></i>
                            <div>
                                <h6 class="fw-bold mb-0 text-dark">Harga Khusus Member (Tiered Pricing)</h6>
                                <small class="text-muted">Opsional &bull; Biarkan kosong jika produk ini memakai harga normal untuk level terkait.</small>
                            </div>
                        </div>
                        @php
                            $tierLevels = \App\Models\MemberLevel::tierPriceLevels();
                            $resolvedPrices = $product->resolved_member_prices;
                        @endphp
                        <div class="row g-2 pt-1">
                            @forelse($tierLevels as $lvl)
                                @php
                                    $existingTierPrice = $resolvedPrices[$lvl->slug] ?? null;
                                @endphp
                                <div class="col-12 col-md-6">
                                    <label class="form-label small fw-semibold mb-1">
                                        <span class="badge {{ $lvl->badge_class }} me-1">{{ $lvl->name }} ({{ $lvl->code_prefix }})</span> Harga {{ $lvl->name }}
                                    </label>
                                    <div class="input-group">
                                        <span class="input-group-text bg-white">Rp</span>
                                        <input type="text"
                                               inputmode="numeric"
                                               name="member_prices[{{ $lvl->slug }}]"
                                               class="form-control input-rupiah"
                                               value="{{ old('member_prices.' . $lvl->slug, $existingTierPrice > 0 ? (float) $existingTierPrice : '') }}"
                                               placeholder="Ikut harga normal">
                                    </div>
                                </div>
                            @empty
                                <div class="col-12 small text-muted">Belum ada level member dengan harga khusus.</div>
                            @endforelse
                        </div>
                    </div>
                </div>

                <div class="col-12 col-md-6">
                    <label class="form-label small fw-semibold">Diskon Promo Bawaan (Opsional)</label>
                    <div class="input-group">
                        <select name="discount_type" id="selectDiscountType" class="form-select @error('discount_type') is-invalid @enderror" style="max-width: 110px;" onchange="toggleDiscountFormat(this)">
                            <option value="fixed" {{ old('discount_type', $product->discount_type) === 'fixed' ? 'selected' : '' }}>Rp</option>
                            <option value="percentage" {{ old('discount_type', $product->discount_type) === 'percentage' ? 'selected' : '' }}>%</option>
                        </select>
                        <input type="text" inputmode="numeric" name="discount_value" id="inputDiscountValue" class="form-control input-rupiah @error('discount_value') is-invalid @enderror" value="{{ old('discount_value', (float) $product->discount_value) }}" placeholder="0">
                    </div>
                    <small class="text-muted" style="font-size: 0.75rem;">Diskon default per unit otomatis aktif di POS</small>
                </div>

                <div class="col-12 col-md-6">
                    <label class="form-label small fw-semibold">Stok Saat Ini <span class="text-danger">*</span></label>
                    <div class="input-group">
                        <input type="number" step="any" min="0" name="stock" class="form-control @error('stock') is-invalid @enderror" value="{{ old('stock', (float) $product->stock) }}" required>
                        @if($product->unit?->short_name)
                            <span class="input-group-text bg-light text-muted">{{ $product->unit->short_name }}</span>
                        @endif
                    </div>
                    @error('stock')
                        <div class="text-danger small mt-1">{{ $message }}</div>
                    @enderror
                    <small class="text-muted" style="font-size: 0.75rem;">Perubahan stok otomatis tercatat di <a href="{{ route('stocks.history') }}">Histori Keluar Masuk</a> sebagai penyesuaian (adjustment).</small>
                </div>

                <div class="col-12 col-md-6">
                    <label class="form-label small fw-semibold">Batas Minimum Stok Alert <span class="text-danger">*</span></label>
                    <input type="number" min="0" name="min_stock" class="form-control" value="{{ old('min_stock', $product->min_stock) }}" required>
                </div>

                <div class="col-12">
                    <label class="form-label small fw-semibold">Foto Produk</label>
                    @if($product->image)
                        <div class="mb-2">
                            <img src="{{ asset('storage/' . $product->image) }}" alt="Preview" class="rounded-3 shadow-sm" style="width: 80px; height: 80px; object-fit: cover;">
                        </div>
                    @endif
                    <input type="file" name="image" class="form-control" accept="image/*">
                </div>

                <div class="col-12">
                    <div class="form-check form-switch mt-2">
                        <input class="form-check-input" type="checkbox" name="status" value="1" id="productStatus" {{ $product->status ? 'checked' : '' }}>
                        <label class="form-check-label fw-semibold small" for="productStatus">Produk Aktif untuk Dijual</label>
                    </div>
                </div>

                <div class="col-12 mt-4 pt-3 border-top d-flex justify-content-end gap-2">
                    <a href="{{ route('products.index') }}" class="btn btn-light border rounded-pill px-4">Batal</a>
                    <button type="submit" class="btn btn-primary-custom px-4 shadow-sm">
                        <i class="bi bi-check2-circle me-1"></i> Simpan Perubahan
                    </button>
                </div>
            </div>
        </form>
    </div>
</div>
@endsection

@push('scripts')
<script>
    function toggleDiscountFormat(selectEl) {
        const input = document.getElementById('inputDiscountValue');
        if (!input) return;
        if (selectEl.value === 'fixed') {
            input.classList.add('input-rupiah');
            attachRupiahFormatter(input);
            if (input.value) input.value = formatRupiahString(input.value);
        } else {
            input.classList.remove('input-rupiah');
            input._hasRupiahFormatter = false;
            input.value = input.value.replace(/\./g, '');
        }
    }
    document.addEventListener('DOMContentLoaded', function () {
        const sel = document.getElementById('selectDiscountType');
        if (sel) toggleDiscountFormat(sel);
    });
</script>
@endpush
