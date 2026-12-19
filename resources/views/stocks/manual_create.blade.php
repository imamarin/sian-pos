@extends('layouts.app')

@section('title', 'Catat Barang Masuk / Keluar Manual')

@section('content')
@php
    $fmtQty = fn ($val) => rtrim(rtrim(number_format((float) $val, 3, ',', '.'), '0'), ',') ?: '0';
    $fmtRaw = fn ($val) => rtrim(rtrim(number_format((float) $val, 3, '.', ''), '0'), '.') ?: '0';
    $oldItems = old('items');
    if (!is_array($oldItems) || count($oldItems) === 0) {
        $oldItems = [[
            'product_id' => '',
            'direction' => 'out',
            'qty' => '1',
            'reason_category' => '',
            'notes' => '',
        ]];
    }
    $initialRowCount = count($oldItems);
@endphp

<div class="container-fluid px-0">
    <div class="d-flex justify-content-between align-items-center mb-4">
        <div>
            <h4 class="fw-bold mb-1">Catat Barang Masuk / Keluar Manual</h4>
            <p class="text-muted small mb-0">Catat penyesuaian stok manual sekaligus untuk satu atau beberapa produk di luar transaksi POS/PO (rusak, expired, bonus, pemakaian internal)</p>
        </div>
        <a href="{{ route('stocks.history') }}" class="btn btn-outline-secondary btn-sm rounded-pill px-3">
            <i class="bi bi-arrow-left me-1"></i> Kembali
        </a>
    </div>

    @if($errors->any())
        <div class="alert alert-danger border-0 rounded-3 shadow-xs mb-4">
            <div class="fw-bold small mb-1"><i class="bi bi-exclamation-triangle-fill me-1"></i> Mohon periksa kembali isian Anda:</div>
            <ul class="mb-0 small ps-3">
                @foreach($errors->all() as $err)
                    <li>{{ $err }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    <form action="{{ route('stocks.history.manual') }}" method="POST" id="manualMovementForm">
        @csrf

        <!-- Header Card: Default Jenis & Catatan Umum -->
        <div class="card card-custom p-4 mb-4">
            <div class="row g-3 align-items-end">
                <div class="col-12 col-md-4">
                    <label class="form-label small fw-semibold d-block">Default Jenis Mutasi Baris Baru</label>
                    <div class="btn-group w-100" role="group">
                        <input type="radio" class="btn-check" name="default_direction_ui" id="defaultDirOut" value="out" checked>
                        <label class="btn btn-outline-danger btn-sm fw-semibold py-2" for="defaultDirOut">
                            <i class="bi bi-box-arrow-up me-1"></i> Barang Keluar (-)
                        </label>
                        <input type="radio" class="btn-check" name="default_direction_ui" id="defaultDirIn" value="in">
                        <label class="btn btn-outline-success btn-sm fw-semibold py-2" for="defaultDirIn">
                            <i class="bi bi-box-arrow-in-down me-1"></i> Barang Masuk (+)
                        </label>
                    </div>
                </div>
                <div class="col-12 col-md-8">
                    <label class="form-label small fw-semibold">Catatan Umum / Referensi (Opsional)</label>
                    <input type="text" name="general_notes" class="form-control" value="{{ old('general_notes') }}" placeholder="Contoh: Barang rusak etalase / Bonus pembelian dari sales... (dipakai otomatis jika keterangan baris kosong)">
                </div>
            </div>
        </div>

        <!-- Multi-row Table Card -->
        <div class="card card-custom p-4">
            <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
                <div>
                    <h6 class="fw-bold mb-0"><i class="bi bi-plus-slash-minus text-primary me-2"></i> Daftar Produk Masuk / Keluar Manual</h6>
                    <small class="text-muted">Mendukung input jumlah desimal (mis. 0.5 / 2,25) dan kombinasi Masuk/Keluar dalam sekali simpan</small>
                </div>
                <button type="button" class="btn btn-outline-primary btn-sm rounded-pill px-3" onclick="addManualRow()">
                    <i class="bi bi-plus-circle me-1"></i> Tambah Baris Produk
                </button>
            </div>

            <div class="table-responsive">
                <table class="table table-bordered align-middle" id="manualMovementTable">
                    <thead class="table-light small">
                        <tr>
                            <th style="min-width: 240px;">Produk <span class="text-danger">*</span></th>
                            <th style="width: 145px;" class="text-center">Jenis <span class="text-danger">*</span></th>
                            <th style="width: 95px;" class="text-center">Stok Saat Ini</th>
                            <th style="width: 145px;" class="text-center">Jumlah (Qty) <span class="text-danger">*</span></th>
                            <th style="width: 115px;" class="text-center">Saldo Akhir</th>
                            <th style="min-width: 185px;">Kategori Alasan</th>
                            <th style="min-width: 190px;">Keterangan Baris</th>
                            <th style="width: 55px;" class="text-center">Aksi</th>
                        </tr>
                    </thead>
                    <tbody id="manualMovementBody">
                        @foreach($oldItems as $idx => $oldRow)
                            @php
                                $rowDir = ($oldRow['direction'] ?? 'out') === 'in' ? 'in' : 'out';
                                $rowProductId = $oldRow['product_id'] ?? '';
                                $rowQty = $oldRow['qty'] ?? '1';
                                $rowReason = $oldRow['reason_category'] ?? '';
                                $rowNotes = $oldRow['notes'] ?? '';
                            @endphp
                            <tr class="manual-row">
                                <td>
                                    <select name="items[{{ $idx }}][product_id]" class="form-select form-select-sm manual-product-select" required onchange="updateRowPreview(this.closest('tr'))">
                                        <option value="">Pilih Produk...</option>
                                        @foreach($products as $p)
                                            <option value="{{ $p->id }}"
                                                    data-stock="{{ $fmtRaw($p->stock) }}"
                                                    data-unit="{{ $p->unit?->short_name ?? 'pcs' }}"
                                                    {{ (string) $rowProductId === (string) $p->id ? 'selected' : '' }}>
                                                {{ $p->name }} (SKU: {{ $p->sku }}) - Stok: {{ $fmtQty($p->stock) }} {{ $p->unit?->short_name ?? 'pcs' }}
                                            </option>
                                        @endforeach
                                    </select>
                                </td>
                                <td>
                                    <select name="items[{{ $idx }}][direction]" class="form-select form-select-sm fw-semibold manual-direction-select {{ $rowDir === 'in' ? 'text-success border-success-subtle' : 'text-danger border-danger-subtle' }}" required onchange="handleRowDirectionChange(this.closest('tr'))">
                                        <option value="out" {{ $rowDir === 'out' ? 'selected' : '' }}>Keluar (-)</option>
                                        <option value="in" {{ $rowDir === 'in' ? 'selected' : '' }}>Masuk (+)</option>
                                    </select>
                                </td>
                                <td class="text-center">
                                    <span class="fw-bold small manual-stock-before">0</span>
                                    <div class="text-muted manual-unit-label" style="font-size: 0.7rem;">pcs</div>
                                </td>
                                <td>
                                    <div class="input-group input-group-sm">
                                        <input type="number" name="items[{{ $idx }}][qty]" class="form-control text-center fw-bold manual-qty-input" value="{{ $rowQty }}" min="0.001" step="any" inputmode="decimal" required oninput="updateRowPreview(this.closest('tr'))">
                                        <span class="input-group-text bg-light manual-unit-addon" style="font-size: 0.72rem;">pcs</span>
                                    </div>
                                </td>
                                <td class="text-center">
                                    <span class="badge bg-secondary manual-stock-after">0</span>
                                </td>
                                <td>
                                    <select name="items[{{ $idx }}][reason_category]" class="form-select form-select-sm manual-reason-select" data-selected="{{ $rowReason }}">
                                        <!-- Diisi via JS sesuai arah Masuk / Keluar -->
                                    </select>
                                </td>
                                <td>
                                    <input type="text" name="items[{{ $idx }}][notes]" class="form-control form-control-sm" value="{{ $rowNotes }}" maxlength="500" placeholder="Detail keterangan (opsional)...">
                                </td>
                                <td class="text-center">
                                    <button type="button" class="btn btn-light btn-sm text-danger border" onclick="removeManualRow(this)" title="Hapus baris">
                                        <i class="bi bi-trash"></i>
                                    </button>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>

            <div class="d-flex flex-column flex-md-row justify-content-between align-items-md-center gap-3 mt-4 pt-3 border-top">
                <div class="small text-muted">
                    <i class="bi bi-info-circle text-primary me-1"></i>
                    Barang <strong>Keluar (-)</strong> mengurangi stok &amp; otomatis tercatat di Laporan Penyusutan Stok. Barang <strong>Masuk (+)</strong> langsung menambah stok sistem.
                </div>
                <div class="d-flex justify-content-end gap-2 flex-shrink-0">
                    <a href="{{ route('stocks.history') }}" class="btn btn-light rounded-pill px-4">Batal</a>
                    <button type="submit" class="btn btn-primary-custom px-4 shadow-sm" onclick="return confirmManualSubmit()">
                        <i class="bi bi-check2-all me-1"></i> Simpan Semua Mutasi Stok
                    </button>
                </div>
            </div>
        </div>
    </form>
</div>

<!-- Template opsi produk untuk baris baru -->
<template id="manualProductOptionsTemplate">
    <option value="">Pilih Produk...</option>
    @foreach($products as $p)
        <option value="{{ $p->id }}" data-stock="{{ $fmtRaw($p->stock) }}" data-unit="{{ $p->unit?->short_name ?? 'pcs' }}">
            {{ $p->name }} (SKU: {{ $p->sku }}) - Stok: {{ $fmtQty($p->stock) }} {{ $p->unit?->short_name ?? 'pcs' }}
        </option>
    @endforeach
</template>

@push('scripts')
<script>
    let manualRowIndex = {{ $initialRowCount }};

    const manualReasonOptions = {
        out: [
            'Barang Rusak / Pecah',
            'Kadaluarsa (Expired)',
            'Pemakaian Internal Toko',
            'Sampel / Bonus Pelanggan',
            'Hilang / Selisih Gudang',
            'Lainnya'
        ],
        in: [
            'Bonus dari Supplier',
            'Temuan Fisik Gudang',
            'Koreksi Input Stok',
            'Pengembalian Internal',
            'Lainnya'
        ]
    };

    function formatManualQty(val) {
        const rounded = Math.round((Number(val) || 0) * 1000) / 1000;
        return rounded.toString().replace('.', ',');
    }

    function populateRowReasons(row, preserveSelected = false) {
        const dirSelect = row.querySelector('.manual-direction-select');
        const reasonSelect = row.querySelector('.manual-reason-select');
        if (!dirSelect || !reasonSelect) return;

        const dir = dirSelect.value === 'in' ? 'in' : 'out';
        const prevSelected = preserveSelected
            ? (reasonSelect.dataset.selected || reasonSelect.value || '')
            : '';

        reasonSelect.innerHTML = '';
        manualReasonOptions[dir].forEach(opt => {
            const el = document.createElement('option');
            el.value = opt;
            el.textContent = opt;
            if (prevSelected && prevSelected === opt) {
                el.selected = true;
            }
            reasonSelect.appendChild(el);
        });
        reasonSelect.dataset.selected = '';

        if (dir === 'in') {
            dirSelect.className = 'form-select form-select-sm fw-semibold manual-direction-select text-success border-success-subtle';
        } else {
            dirSelect.className = 'form-select form-select-sm fw-semibold manual-direction-select text-danger border-danger-subtle';
        }
    }

    function handleRowDirectionChange(row) {
        populateRowReasons(row, false);
        updateRowPreview(row);
    }

    function updateRowPreview(row) {
        const productSelect = row.querySelector('.manual-product-select');
        const dirSelect = row.querySelector('.manual-direction-select');
        const qtyInput = row.querySelector('.manual-qty-input');
        const stockBeforeEl = row.querySelector('.manual-stock-before');
        const unitLabelEl = row.querySelector('.manual-unit-label');
        const unitAddonEl = row.querySelector('.manual-unit-addon');
        const stockAfterEl = row.querySelector('.manual-stock-after');

        if (!productSelect || !dirSelect || !qtyInput) return;

        const opt = productSelect.options[productSelect.selectedIndex];
        const hasProduct = Boolean(opt && opt.value);
        const currentStock = hasProduct ? (parseFloat(opt.getAttribute('data-stock') || '0') || 0) : 0;
        const unit = hasProduct ? (opt.getAttribute('data-unit') || 'pcs') : 'pcs';
        const qtyRaw = (qtyInput.value || '0').toString().replace(',', '.');
        const qty = parseFloat(qtyRaw) || 0;
        const isIn = dirSelect.value === 'in';
        const afterStock = Math.round((isIn ? (currentStock + qty) : (currentStock - qty)) * 1000) / 1000;

        stockBeforeEl.textContent = formatManualQty(currentStock);
        if (unitLabelEl) unitLabelEl.textContent = unit;
        if (unitAddonEl) unitAddonEl.textContent = unit;

        stockAfterEl.textContent = formatManualQty(afterStock) + ' ' + unit;
        if (!hasProduct) {
            stockAfterEl.className = 'badge bg-secondary manual-stock-after';
        } else if (afterStock < 0) {
            stockAfterEl.className = 'badge bg-danger manual-stock-after';
        } else if (isIn) {
            stockAfterEl.className = 'badge bg-success manual-stock-after';
        } else {
            stockAfterEl.className = 'badge bg-primary manual-stock-after';
        }
    }

    function addManualRow() {
        const tbody = document.getElementById('manualMovementBody');
        const tr = document.createElement('tr');
        tr.className = 'manual-row';

        const productOptions = document.getElementById('manualProductOptionsTemplate').innerHTML;
        const defaultDir = document.getElementById('defaultDirIn')?.checked ? 'in' : 'out';

        tr.innerHTML = `
            <td>
                <select name="items[${manualRowIndex}][product_id]" class="form-select form-select-sm manual-product-select" required onchange="updateRowPreview(this.closest('tr'))">
                    ${productOptions}
                </select>
            </td>
            <td>
                <select name="items[${manualRowIndex}][direction]" class="form-select form-select-sm fw-semibold manual-direction-select" required onchange="handleRowDirectionChange(this.closest('tr'))">
                    <option value="out" ${defaultDir === 'out' ? 'selected' : ''}>Keluar (-)</option>
                    <option value="in" ${defaultDir === 'in' ? 'selected' : ''}>Masuk (+)</option>
                </select>
            </td>
            <td class="text-center">
                <span class="fw-bold small manual-stock-before">0</span>
                <div class="text-muted manual-unit-label" style="font-size: 0.7rem;">pcs</div>
            </td>
            <td>
                <div class="input-group input-group-sm">
                    <input type="number" name="items[${manualRowIndex}][qty]" class="form-control text-center fw-bold manual-qty-input" value="1" min="0.001" step="any" inputmode="decimal" required oninput="updateRowPreview(this.closest('tr'))">
                    <span class="input-group-text bg-light manual-unit-addon" style="font-size: 0.72rem;">pcs</span>
                </div>
            </td>
            <td class="text-center">
                <span class="badge bg-secondary manual-stock-after">0</span>
            </td>
            <td>
                <select name="items[${manualRowIndex}][reason_category]" class="form-select form-select-sm manual-reason-select"></select>
            </td>
            <td>
                <input type="text" name="items[${manualRowIndex}][notes]" class="form-control form-control-sm" maxlength="500" placeholder="Detail keterangan (opsional)...">
            </td>
            <td class="text-center">
                <button type="button" class="btn btn-light btn-sm text-danger border" onclick="removeManualRow(this)" title="Hapus baris">
                    <i class="bi bi-trash"></i>
                </button>
            </td>
        `;

        tbody.appendChild(tr);
        populateRowReasons(tr, false);
        updateRowPreview(tr);
        manualRowIndex++;
    }

    function removeManualRow(btn) {
        const rows = document.querySelectorAll('.manual-row');
        if (rows.length > 1) {
            btn.closest('tr').remove();
        } else {
            alert('Minimal harus ada satu baris produk.');
        }
    }

    function confirmManualSubmit() {
        const rows = document.querySelectorAll('.manual-row');
        return confirm(`Simpan ${rows.length} baris mutasi barang masuk/keluar manual dan perbarui stok sistem?`);
    }

    document.addEventListener('DOMContentLoaded', function () {
        document.querySelectorAll('.manual-row').forEach(row => {
            populateRowReasons(row, true);
            updateRowPreview(row);
        });
    });
</script>
@endpush
@endsection
