@extends('layouts.app')

@section('title', $package ? 'Edit Paket Sewa Grill' : 'Buat Paket Sewa Grill')

@section('content')
<div class="container-fluid px-0">
    <div class="d-flex justify-content-between align-items-center mb-4">
        <div>
            <h4 class="fw-bold mb-1">{{ $package ? 'Edit Paket Sewa Grill' : 'Buat Paket Sewa Grill Baru' }}</h4>
            <p class="text-muted small mb-0">Pisahkan komponen Bahan (masuk Penjualan), Sewa Alat, dan Jasa Pelayanan (terpisah dari Penjualan).</p>
        </div>
        <a href="{{ route('rental-packages.index') }}" class="btn btn-light border btn-sm rounded-pill px-3">
            <i class="bi bi-arrow-left me-1"></i> Kembali
        </a>
    </div>

    <form action="{{ $package ? route('rental-packages.update', $package->id) : route('rental-packages.store') }}" method="POST" id="rentalPackageForm">
        @csrf
        @if($package) @method('PUT') @endif

        <div class="row g-4">
            <div class="col-12 col-lg-8">
                <!-- Info Paket -->
                <div class="card card-custom p-4 mb-4">
                    <h6 class="fw-bold mb-3">1. Informasi Dasar Paket</h6>
                    <div class="row g-3">
                        <div class="col-12 col-md-4">
                            <label class="form-label small fw-semibold">Kode Paket <span class="text-danger">*</span></label>
                            <input type="text" name="code" class="form-control form-control-sm" value="{{ old('code', $package?->code ?? $suggestedCode) }}" required>
                        </div>
                        <div class="col-12 col-md-8">
                            <label class="form-label small fw-semibold">Nama Paket <span class="text-danger">*</span></label>
                            <input type="text" name="name" class="form-control form-control-sm" value="{{ old('name', $package?->name) }}" placeholder="Contoh: Paket Grill Keluarga 250K" required>
                        </div>
                        <div class="col-12">
                            <label class="form-label small fw-semibold">Deskripsi</label>
                            <textarea name="description" class="form-control form-control-sm" rows="2">{{ old('description', $package?->description) }}</textarea>
                        </div>
                        <div class="col-12">
                            <div class="form-check form-switch">
                                <input class="form-check-input" type="checkbox" name="is_active" value="1" id="chkPkgActive" {{ old('is_active', $package?->is_active ?? true) ? 'checked' : '' }}>
                                <label class="form-check-label small" for="chkPkgActive">Paket Aktif</label>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Komponen Alat Grill -->
                <div class="card card-custom p-4 mb-4">
                    <div class="d-flex justify-content-between align-items-center mb-3">
                        <div>
                            <h6 class="fw-bold mb-0"><i class="bi bi-fire text-primary me-1"></i> 2. Komponen Alat Grill (Wajib)</h6>
                            <small class="text-muted">Alat yang akan dipinjamkan saat paket ini disewa.</small>
                        </div>
                        <button type="button" class="btn btn-sm btn-outline-primary rounded-pill px-3" onclick="addPkgItemRow()">
                            <i class="bi bi-plus-circle me-1"></i> Tambah Alat
                        </button>
                    </div>
                    <div id="pkgItemsWrap"></div>
                </div>

                <!-- Komponen Bahan dari Produk Penjualan -->
                <div class="card card-custom p-4">
                    <div class="d-flex justify-content-between align-items-center mb-3">
                        <div>
                            <h6 class="fw-bold mb-0"><i class="bi bi-basket text-success me-1"></i> 3. Komponen Bahan (Dari Produk Penjualan)</h6>
                            <small class="text-muted">Hanya nilai bahan ini yang akan masuk ke Penjualan &amp; memotong stok produk.</small>
                        </div>
                        <button type="button" class="btn btn-sm btn-outline-success rounded-pill px-3" onclick="addPkgMaterialRow()">
                            <i class="bi bi-plus-circle me-1"></i> Tambah Bahan
                        </button>
                    </div>
                    <div id="pkgMaterialsWrap"></div>
                </div>
            </div>

            <!-- Ringkasan Harga -->
            <div class="col-12 col-lg-4">
                <div class="card card-custom p-4 sticky-top" style="top: 84px;">
                    <h6 class="fw-bold mb-3"><i class="bi bi-calculator text-primary me-1"></i> Rincian Harga Paket</h6>

                    <div class="mb-3">
                        <label class="form-label small fw-semibold text-success">Total Bahan (Otomatis dari baris)</label>
                        <input type="text" class="form-control form-control-sm bg-light fw-bold text-success" id="displayMatTotal" value="Rp 0" readonly>
                    </div>
                    <div class="mb-3">
                        <label class="form-label small fw-semibold text-primary">Biaya Sewa Alat Grill (Rp) <span class="text-danger">*</span></label>
                        <input type="number" name="rental_fee" id="inputRentalFee" class="form-control form-control-sm" min="0" value="{{ old('rental_fee', (int) ($package?->rental_fee ?? 0)) }}" oninput="recalcPkgTotals()" required>
                        <div class="form-text">Tidak masuk omset penjualan produk.</div>
                    </div>
                    <div class="mb-3">
                        <label class="form-label small fw-semibold text-secondary">Biaya Jasa Pelayanan (Rp) <span class="text-danger">*</span></label>
                        <input type="number" name="service_fee" id="inputServiceFee" class="form-control form-control-sm" min="0" value="{{ old('service_fee', (int) ($package?->service_fee ?? 0)) }}" oninput="recalcPkgTotals()" required>
                        <div class="form-text">Tidak masuk penjualan &amp; disembunyikan di nota pelanggan.</div>
                    </div>
                    <div class="mb-3">
                        <label class="form-label small fw-semibold">Deposit Jaminan Default (Rp)</label>
                        <input type="number" name="default_deposit" class="form-control form-control-sm" min="0" value="{{ old('default_deposit', (int) ($package?->default_deposit ?? 0)) }}">
                    </div>

                    <div class="p-3 rounded-3 bg-primary-subtle border border-primary-subtle text-center mb-3">
                        <div class="small text-muted">Total Harga Paket</div>
                        <div class="h4 fw-bold text-primary mb-0" id="displayGrandTotal">Rp 0</div>
                    </div>

                    <button type="submit" class="btn btn-primary-custom w-100 rounded-pill">
                        <i class="bi bi-save me-1"></i> {{ $package ? 'Simpan Perubahan Paket' : 'Simpan Paket Sewa' }}
                    </button>
                </div>
            </div>
        </div>
    </form>
</div>

@php
    $pkgRentalItemsData = $rentalItems->map(fn ($it) => [
        'id' => $it->id,
        'name' => $it->name,
        'available' => $it->available_qty,
        'rate' => (float) $it->daily_rate,
    ])->values()->all();

    $pkgProductsData = $products->map(fn ($p) => [
        'id' => $p->id,
        'name' => $p->name,
        'sku' => $p->sku,
        'stock' => (float) $p->stock,
        'unit' => $p->unit?->short_name ?? 'pcs',
        'price' => (float) $p->selling_price,
    ])->values()->all();

    $existingPkgItems = $package ? $package->items->map(fn ($pi) => [
        'rental_item_id' => $pi->rental_item_id,
        'qty' => (int) $pi->qty,
    ])->values()->all() : [];

    $existingPkgMaterials = $package ? $package->materials->map(fn ($pm) => [
        'product_id' => $pm->product_id,
        'qty' => (float) $pm->qty,
        'subtotal' => (float) $pm->subtotal,
    ])->values()->all() : [];
@endphp

@push('scripts')
<script>
const pkgRentalItems = @json($pkgRentalItemsData);
const pkgProducts = @json($pkgProductsData);
const initItems = @json($existingPkgItems);
const initMaterials = @json($existingPkgMaterials);

let itemSeq = 0;
let matSeq = 0;

function formatRpPkg(val) {
    return 'Rp ' + new Intl.NumberFormat('id-ID').format(Math.round(Number(val) || 0));
}

function addPkgItemRow(data = {}) {
    const idx = itemSeq++;
    const opts = pkgRentalItems.map(it =>
        `<option value="${it.id}" ${Number(data.rental_item_id) === Number(it.id) ? 'selected' : ''}>${it.name} (Tersedia: ${it.available})</option>`
    ).join('');

    const row = document.createElement('div');
    row.className = 'row g-2 align-items-end mb-2 pkg-item-row';
    row.innerHTML = `
        <div class="col-8 col-md-8">
            <label class="form-label small text-muted mb-1">Alat Grill</label>
            <select name="items[${idx}][rental_item_id]" class="form-select form-select-sm" required>
                <option value="">-- Pilih Alat --</option>
                ${opts}
            </select>
        </div>
        <div class="col-3 col-md-3">
            <label class="form-label small text-muted mb-1">Qty</label>
            <input type="number" name="items[${idx}][qty]" class="form-control form-control-sm" min="1" value="${data.qty || 1}" required>
        </div>
        <div class="col-1 col-md-1">
            <button type="button" class="btn btn-sm btn-light border text-danger w-100" onclick="this.closest('.pkg-item-row').remove()"><i class="bi bi-x"></i></button>
        </div>
    `;
    document.getElementById('pkgItemsWrap').appendChild(row);
}

function addPkgMaterialRow(data = {}) {
    const idx = matSeq++;
    const opts = pkgProducts.map(p =>
        `<option value="${p.id}" data-price="${p.price}" ${Number(data.product_id) === Number(p.id) ? 'selected' : ''}>${p.name} (${p.unit} • Rp ${new Intl.NumberFormat('id-ID').format(p.price)})</option>`
    ).join('');

    const row = document.createElement('div');
    row.className = 'row g-2 align-items-end mb-2 pkg-mat-row';
    row.innerHTML = `
        <div class="col-12 col-md-5">
            <label class="form-label small text-muted mb-1">Produk Bahan</label>
            <select name="materials[${idx}][product_id]" class="form-select form-select-sm mat-product" onchange="autoCalcMatRow(this)">
                <option value="">-- Pilih Produk --</option>
                ${opts}
            </select>
        </div>
        <div class="col-4 col-md-3">
            <label class="form-label small text-muted mb-1">Qty</label>
            <input type="number" name="materials[${idx}][qty]" class="form-control form-control-sm mat-qty" step="any" min="0.001" value="${data.qty || 1}" oninput="autoCalcMatRow(this)">
        </div>
        <div class="col-6 col-md-3">
            <label class="form-label small text-muted mb-1">Subtotal Bahan (Rp)</label>
            <input type="number" name="materials[${idx}][subtotal]" class="form-control form-control-sm mat-subtotal" min="0" value="${data.subtotal !== undefined ? Math.round(data.subtotal) : ''}" oninput="recalcPkgTotals()">
        </div>
        <div class="col-2 col-md-1">
            <button type="button" class="btn btn-sm btn-light border text-danger w-100" onclick="this.closest('.pkg-mat-row').remove(); recalcPkgTotals();"><i class="bi bi-x"></i></button>
        </div>
    `;
    document.getElementById('pkgMaterialsWrap').appendChild(row);
    recalcPkgTotals();
}

function autoCalcMatRow(el) {
    const row = el.closest('.pkg-mat-row');
    const sel = row.querySelector('.mat-product');
    const qty = Number(row.querySelector('.mat-qty').value) || 0;
    const price = Number(sel.options[sel.selectedIndex]?.getAttribute('data-price')) || 0;
    if (price > 0 && qty > 0) {
        row.querySelector('.mat-subtotal').value = Math.round(price * qty);
    }
    recalcPkgTotals();
}

function recalcPkgTotals() {
    let matTotal = 0;
    document.querySelectorAll('.mat-subtotal').forEach(inp => {
        matTotal += Number(inp.value) || 0;
    });
    const rentalFee = Number(document.getElementById('inputRentalFee').value) || 0;
    const serviceFee = Number(document.getElementById('inputServiceFee').value) || 0;
    document.getElementById('displayMatTotal').value = formatRpPkg(matTotal);
    document.getElementById('displayGrandTotal').textContent = formatRpPkg(matTotal + rentalFee + serviceFee);
}

document.addEventListener('DOMContentLoaded', function () {
    if (initItems.length > 0) {
        initItems.forEach(it => addPkgItemRow(it));
    } else {
        addPkgItemRow();
    }

    if (initMaterials.length > 0) {
        initMaterials.forEach(m => addPkgMaterialRow(m));
    } else {
        addPkgMaterialRow();
    }

    recalcPkgTotals();
});
</script>
@endpush
@endsection
