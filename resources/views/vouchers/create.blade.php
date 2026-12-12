@extends('layouts.app')

@section('title', $mode === 'batch' ? 'Generate Banyak Voucher (Batch)' : 'Buat Voucher Baru')

@section('content')
<div class="container-fluid px-0" style="max-width: 960px;">
    <div class="d-flex justify-content-between align-items-center mb-4">
        <div>
            <h4 class="fw-bold mb-1">
                {{ $mode === 'batch' ? 'Generate Banyak Kode Voucher Unik (Batch)' : 'Buat Voucher Baru' }}
            </h4>
            <p class="text-muted small mb-0">
                Mendukung potongan Nominal (Rp), Diskon Persen (%), dan Tukar Produk Gratis — berlaku untuk semua produk, kategori, maupun produk tertentu
            </p>
        </div>
        <a href="{{ route('vouchers.index') }}" class="btn btn-outline-secondary btn-sm rounded-pill px-3">
            <i class="bi bi-arrow-left me-1"></i> Kembali
        </a>
    </div>

    <!-- Switcher Mode: Single vs Batch -->
    <ul class="nav nav-pills bg-white p-2 rounded-4 shadow-sm border mb-4 gap-2">
        <li class="nav-item">
            <a href="{{ route('vouchers.create', ['mode' => 'single']) }}" class="nav-link rounded-3 fw-semibold {{ $mode === 'single' ? 'active' : '' }}">
                <i class="bi bi-ticket-perforated me-1"></i> Buat 1 Kode Voucher
            </a>
        </li>
        <li class="nav-item">
            <a href="{{ route('vouchers.create', ['mode' => 'batch']) }}" class="nav-link rounded-3 fw-semibold {{ $mode === 'batch' ? 'active' : '' }}">
                <i class="bi bi-layers-fill me-1"></i> Generate Banyak Kode Unik + Cetak Barcode
            </a>
        </li>
    </ul>

    <form action="{{ $mode === 'batch' ? route('vouchers.generate-batch') : route('vouchers.store') }}" method="POST">
        @csrf

        <!-- 1. Identitas Kode Voucher -->
        <div class="card card-custom p-4 mb-4">
            <h6 class="fw-bold mb-3"><i class="bi bi-1-circle-fill text-primary me-1"></i> Identitas & Kode Voucher</h6>
            <div class="row g-3">
                @if($mode === 'batch')
                    <div class="col-12 col-md-4">
                        <label class="form-label small fw-semibold">Awalan Kode (Prefix) <span class="text-danger">*</span></label>
                        <input type="text" name="prefix" class="form-control font-monospace text-uppercase" value="{{ old('prefix', 'VCR') }}" maxlength="10" required placeholder="VCR">
                        <div class="form-text small">Contoh hasil: <code>VCR-8A92KF</code></div>
                    </div>
                    <div class="col-12 col-md-3">
                        <label class="form-label small fw-semibold">Jumlah Kupon <span class="text-danger">*</span></label>
                        <input type="number" name="quantity" class="form-control" value="{{ old('quantity', 20) }}" min="1" max="200" required>
                        <div class="form-text small">Maksimal 200 kode per batch</div>
                    </div>
                    <div class="col-12 col-md-5">
                        <label class="form-label small fw-semibold">Nama Program / Label Kupon <span class="text-danger">*</span></label>
                        <input type="text" name="name" class="form-control" value="{{ old('name') }}" required placeholder="Contoh: Kupon Hadiah Grand Opening">
                    </div>
                @else
                    <div class="col-12 col-md-5">
                        <label class="form-label small fw-semibold">Kode Voucher <span class="text-danger">*</span></label>
                        <div class="input-group">
                            <input type="text" name="code" id="voucherCodeInput" class="form-control font-monospace text-uppercase fw-bold" value="{{ old('code') }}" maxlength="60" required placeholder="Contoh: HEMAT20">
                            <button type="button" class="btn btn-outline-secondary" onclick="generateRandomSingleCode()" title="Buat kode acak">
                                <i class="bi bi-shuffle"></i> Acak
                            </button>
                        </div>
                    </div>
                    <div class="col-12 col-md-7">
                        <label class="form-label small fw-semibold">Nama Program / Keterangan Voucher <span class="text-danger">*</span></label>
                        <input type="text" name="name" class="form-control" value="{{ old('name') }}" required placeholder="Contoh: Promo Akhir Pekan Diskon 20%">
                    </div>
                @endif
            </div>
        </div>

        <!-- 2. Jenis Potongan & Cakupan Produk -->
        <div class="card card-custom p-4 mb-4">
            <h6 class="fw-bold mb-3"><i class="bi bi-2-circle-fill text-primary me-1"></i> Jenis Promo & Cakupan Produk</h6>
            <div class="row g-3">
                <div class="col-12 col-md-4">
                    <label class="form-label small fw-semibold">Tipe Voucher <span class="text-danger">*</span></label>
                    <select name="type" id="voucherTypeSelect" class="form-select" required onchange="onVoucherTypeChange()">
                        <option value="fixed" {{ old('type', 'fixed') === 'fixed' ? 'selected' : '' }}>Potongan Nominal (Rp)</option>
                        <option value="percentage" {{ old('type') === 'percentage' ? 'selected' : '' }}>Diskon Persentase (%)</option>
                        <option value="free_item" {{ old('type') === 'free_item' ? 'selected' : '' }}>Tukar Produk Gratis (100% Off)</option>
                    </select>
                </div>

                <div class="col-12 col-md-4" id="valueFieldGroup">
                    <label class="form-label small fw-semibold" id="valueFieldLabel">Nominal Potongan (Rp) <span class="text-danger">*</span></label>
                    <input type="number" name="value" id="voucherValueInput" class="form-control" min="0" step="any" value="{{ old('value', 10000) }}">
                </div>

                <div class="col-12 col-md-4 d-none" id="maxDiscountGroup">
                    <label class="form-label small fw-semibold">Maksimal Diskon (Rp) <span class="text-muted fw-normal">(Opsional)</span></label>
                    <input type="number" name="max_discount" class="form-control" min="0" step="any" value="{{ old('max_discount') }}" placeholder="Tanpa batas">
                </div>

                <div class="col-12 col-md-4 d-none" id="maxQtyGroup">
                    <label class="form-label small fw-semibold">Jumlah Produk Gratis (Qty) <span class="text-danger">*</span></label>
                    <input type="number" name="max_qty" class="form-control" min="1" max="100" value="{{ old('max_qty', 1) }}">
                    <div class="form-text small">Contoh: 1 = gratis 1 unit produk target</div>
                </div>

                <div class="col-12 col-md-4">
                    <label class="form-label small fw-semibold">Cakupan Berlaku <span class="text-danger">*</span></label>
                    <select name="scope_type" id="scopeTypeSelect" class="form-select" required onchange="onScopeTypeChange()">
                        <option value="all" {{ old('scope_type', 'all') === 'all' ? 'selected' : '' }}>Semua Produk (Seluruh Keranjang)</option>
                        <option value="category" {{ old('scope_type') === 'category' ? 'selected' : '' }}>Kategori Tertentu</option>
                        <option value="product" {{ old('scope_type') === 'product' ? 'selected' : '' }}>Produk Tertentu</option>
                    </select>
                </div>

                <div class="col-12 col-md-4">
                    <label class="form-label small fw-semibold">Minimal Belanja (Rp)</label>
                    <input type="number" name="min_purchase" class="form-control" min="0" step="any" value="{{ old('min_purchase', 0) }}" placeholder="0 = Tanpa minimal">
                </div>

                <!-- Pilihan Kategori Target -->
                <div class="col-12 d-none" id="categoryTargetBox">
                    <label class="form-label small fw-semibold">Pilih Kategori Produk Target <span class="text-danger">*</span></label>
                    <div class="border rounded-3 p-3 bg-light" style="max-height: 200px; overflow-y: auto;">
                        <div class="row g-2">
                            @foreach($categories as $cat)
                                <div class="col-6 col-md-4">
                                    <div class="form-check">
                                        <input class="form-check-input" type="checkbox" name="category_ids[]" value="{{ $cat->id }}" id="catTarget{{ $cat->id }}" {{ in_array($cat->id, (array) old('category_ids', [])) ? 'checked' : '' }}>
                                        <label class="form-check-label small" for="catTarget{{ $cat->id }}">{{ $cat->name }}</label>
                                    </div>
                                </div>
                            @endforeach
                        </div>
                    </div>
                </div>

                <!-- Pilihan Produk Target -->
                <div class="col-12 d-none" id="productTargetBox">
                    <div class="d-flex justify-content-between align-items-center mb-2">
                        <label class="form-label small fw-semibold mb-0">Pilih Produk Target <span class="text-danger">*</span></label>
                        <input type="text" id="filterTargetProductInput" class="form-control form-control-sm" style="max-width: 240px;" placeholder="Cari nama / SKU produk..." oninput="filterTargetProducts(this.value)">
                    </div>
                    <div class="border rounded-3 p-3 bg-light" style="max-height: 230px; overflow-y: auto;" id="targetProductList">
                        <div class="row g-2">
                            @foreach($products as $prod)
                                <div class="col-12 col-md-6 target-prod-item" data-search="{{ strtolower($prod->name . ' ' . $prod->sku) }}">
                                    <div class="form-check">
                                        <input class="form-check-input" type="checkbox" name="product_ids[]" value="{{ $prod->id }}" id="prodTarget{{ $prod->id }}" {{ in_array($prod->id, (array) old('product_ids', [])) ? 'checked' : '' }}>
                                        <label class="form-check-label small" for="prodTarget{{ $prod->id }}">
                                            <strong>{{ $prod->name }}</strong>
                                            <span class="text-muted font-monospace">({{ $prod->sku }})</span>
                                            — Rp {{ number_format($prod->selling_price, 0, ',', '.') }}
                                        </label>
                                    </div>
                                </div>
                            @endforeach
                        </div>
                    </div>
                    <div class="form-text small">Pada mode Semua Cabang, produk di cabang lain yang memiliki SKU sama otomatis ikut cocok dengan voucher ini.</div>
                </div>
            </div>
        </div>

        <!-- 3. Kuota, Masa Berlaku, Cabang & Target Pelanggan -->
        <div class="card card-custom p-4 mb-4">
            <h6 class="fw-bold mb-3"><i class="bi bi-3-circle-fill text-primary me-1"></i> Kuota, Masa Berlaku, Cabang & Pelanggan</h6>
            <div class="row g-3">
                <div class="col-6 col-md-3">
                    <label class="form-label small fw-semibold">Kuota per Kode</label>
                    <input type="number" name="usage_limit" class="form-control" min="1" value="{{ old('usage_limit', $mode === 'batch' ? 1 : '') }}" placeholder="{{ $mode === 'batch' ? '1 (sekali pakai)' : 'Kosong = Tanpa batas' }}">
                    <div class="form-text small">{{ $mode === 'batch' ? 'Default 1x pakai per kupon' : 'Kosongkan jika unlimited' }}</div>
                </div>
                <div class="col-6 col-md-3">
                    <label class="form-label small fw-semibold">Batas / Member</label>
                    <input type="number" name="per_customer_limit" class="form-control" min="1" value="{{ old('per_customer_limit') }}" placeholder="Opsional">
                </div>
                <div class="col-6 col-md-3">
                    <label class="form-label small fw-semibold">Berlaku Mulai</label>
                    <input type="datetime-local" name="valid_from" class="form-control" value="{{ old('valid_from') }}">
                </div>
                <div class="col-6 col-md-3">
                    <label class="form-label small fw-semibold">Berlaku Sampai</label>
                    <input type="datetime-local" name="valid_until" class="form-control" value="{{ old('valid_until') }}">
                </div>

                <div class="col-12 col-md-4">
                    <label class="form-label small fw-semibold">Berlaku di Cabang</label>
                    @if($canSelectBranch)
                        <select name="branch_id" class="form-select">
                            <option value="">Semua Cabang (Lintas Cabang)</option>
                            @foreach($branches as $br)
                                <option value="{{ $br->id }}" {{ old('branch_id') == $br->id ? 'selected' : '' }}>
                                    {{ $br->code }} - {{ $br->name }}
                                </option>
                            @endforeach
                        </select>
                    @else
                        @php $lockedBranch = $branches->firstWhere('id', $defaultBranchId); @endphp
                        <input type="hidden" name="branch_id" value="{{ $defaultBranchId }}">
                        <input type="text" class="form-control bg-light fw-semibold" value="{{ $lockedBranch ? $lockedBranch->code . ' - ' . $lockedBranch->name : 'Cabang Aktif' }}" readonly>
                    @endif
                </div>

                <div class="col-12 col-md-4">
                    <label class="form-label small fw-semibold">Level Member (Opsional)</label>
                    <select name="member_level" class="form-select">
                        <option value="">Semua Pelanggan (Termasuk Non-Member)</option>
                        @foreach($memberLevels as $lvl)
                            <option value="{{ $lvl->slug }}" {{ old('member_level') === $lvl->slug ? 'selected' : '' }}>
                                Khusus {{ $lvl->name }}
                            </option>
                        @endforeach
                    </select>
                </div>

                <div class="col-12 col-md-4 d-flex align-items-end">
                    <div class="form-check mb-2">
                        <input class="form-check-input" type="checkbox" name="member_only" value="1" id="chkMemberOnly" {{ old('member_only') ? 'checked' : '' }}>
                        <label class="form-check-label small fw-semibold" for="chkMemberOnly">
                            Wajib Member Terdaftar (Tidak untuk Umum)
                        </label>
                    </div>
                </div>

                <div class="col-12">
                    <label class="form-label small fw-semibold">Catatan Tambahan (Opsional)</label>
                    <input type="text" name="notes" class="form-control" value="{{ old('notes') }}" placeholder="Syarat tambahan yang ingin ditampilkan di kupon cetak...">
                </div>
            </div>
        </div>

        <div class="d-flex justify-content-end gap-2">
            <a href="{{ route('vouchers.index') }}" class="btn btn-light rounded-pill px-4">Batal</a>
            <button type="submit" class="btn btn-primary-custom px-4 shadow-sm">
                <i class="bi bi-check2-circle me-1"></i>
                {{ $mode === 'batch' ? 'Generate Batch Voucher Sekarang' : 'Simpan Voucher' }}
            </button>
        </div>
    </form>
</div>

@push('scripts')
<script>
    function generateRandomSingleCode() {
        const chars = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';
        let rand = '';
        for (let i = 0; i < 6; i++) {
            rand += chars.charAt(Math.floor(Math.random() * chars.length));
        }
        document.getElementById('voucherCodeInput').value = 'VCR-' + rand;
    }

    function onVoucherTypeChange() {
        const type = document.getElementById('voucherTypeSelect').value;
        const valGroup = document.getElementById('valueFieldGroup');
        const valLabel = document.getElementById('valueFieldLabel');
        const maxDiscGroup = document.getElementById('maxDiscountGroup');
        const maxQtyGroup = document.getElementById('maxQtyGroup');
        const scopeSelect = document.getElementById('scopeTypeSelect');

        if (type === 'percentage') {
            valGroup.classList.remove('d-none');
            valLabel.innerHTML = 'Persentase Diskon (%) <span class="text-danger">*</span>';
            maxDiscGroup.classList.remove('d-none');
            maxQtyGroup.classList.add('d-none');
        } else if (type === 'free_item') {
            valGroup.classList.add('d-none');
            maxDiscGroup.classList.add('d-none');
            maxQtyGroup.classList.remove('d-none');
            if (scopeSelect.value === 'all') {
                scopeSelect.value = 'product';
                onScopeTypeChange();
            }
        } else {
            valGroup.classList.remove('d-none');
            valLabel.innerHTML = 'Nominal Potongan (Rp) <span class="text-danger">*</span>';
            maxDiscGroup.classList.add('d-none');
            maxQtyGroup.classList.add('d-none');
        }
    }

    function onScopeTypeChange() {
        const scope = document.getElementById('scopeTypeSelect').value;
        document.getElementById('categoryTargetBox').classList.toggle('d-none', scope !== 'category');
        document.getElementById('productTargetBox').classList.toggle('d-none', scope !== 'product');
    }

    function filterTargetProducts(keyword) {
        const q = (keyword || '').trim().toLowerCase();
        document.querySelectorAll('.target-prod-item').forEach(el => {
            const hay = el.getAttribute('data-search') || '';
            el.classList.toggle('d-none', q !== '' && !hay.includes(q));
        });
    }

    document.addEventListener('DOMContentLoaded', function () {
        onVoucherTypeChange();
        onScopeTypeChange();
    });
</script>
@endpush
@endsection

