@extends('layouts.app')

@section('title', 'Daftar Produk')

@section('content')
<div class="container-fluid px-0">
    <div class="d-flex flex-column flex-md-row justify-content-between align-items-md-center gap-3 mb-4">
        <div>
            <h4 class="fw-bold mb-1">Katalog & Data Produk</h4>
            <p class="text-muted small mb-0">Kelola informasi produk, penetapan harga jual, SKU, barcode, dan batas stok minimum</p>
        </div>
        <div class="d-flex flex-wrap gap-2">
            @if(auth()->user()->hasPermission('products.manage'))
                <button type="button" id="btnDeleteSelectedProducts" class="btn btn-danger btn-sm rounded-pill px-3 d-none align-items-center gap-1 shadow-sm" onclick="submitSelectedDelete()">
                    <i class="bi bi-trash-fill"></i> Hapus Terpilih (<span id="selectedDeleteCount">0</span>)
                </button>
            @endif
            <button type="button" id="btnPrintSelectedBarcode" class="btn btn-dark btn-sm rounded-pill px-3 d-none align-items-center gap-1 shadow-sm" onclick="submitSelectedBarcodes()">
                <i class="bi bi-upc-scan"></i> Cetak Barcode Terpilih (<span id="selectedCount">0</span>)
            </button>
            <a href="{{ route('products.barcode') }}" class="btn btn-outline-dark btn-sm rounded-pill px-3 d-flex align-items-center gap-1 shadow-sm">
                <i class="bi bi-upc-scan"></i> Cetak Label Barcode
            </a>
            <a href="{{ route('products.export.excel') }}" class="btn btn-outline-success btn-sm rounded-pill px-3 d-flex align-items-center gap-1 shadow-sm">
                <i class="bi bi-file-earmark-spreadsheet"></i> Ekspor CSV / Excel
            </a>
            @if(auth()->user()->hasPermission('products.manage'))
                <button type="button" class="btn btn-success btn-sm rounded-pill px-3 d-flex align-items-center gap-1 shadow-sm" data-bs-toggle="modal" data-bs-target="#importProductsModal">
                    <i class="bi bi-file-earmark-arrow-up"></i> Import Excel
                </button>
            @endif
            <a href="{{ route('products.create') }}" class="btn btn-primary-custom d-flex align-items-center gap-1 shadow-sm">
                <i class="bi bi-plus-circle-fill"></i> Tambah Produk Baru
            </a>
        </div>
    </div>

    @if(session('import_result'))
        @php
            $imp = session('import_result');
            $impErrors = $imp['errors'] ?? [];
        @endphp
        <div class="alert alert-light border border-success-subtle shadow-sm rounded-3 mb-4 alert-dismissible fade show" role="alert">
            <div class="d-flex flex-wrap align-items-center gap-2 mb-1">
                <strong class="text-dark"><i class="bi bi-file-earmark-check text-success me-1"></i>Ringkasan Import Produk:</strong>
                <span class="badge bg-success-subtle text-success border border-success-subtle">{{ $imp['created'] ?? 0 }} Baru</span>
                <span class="badge bg-primary-subtle text-primary border border-primary-subtle">{{ $imp['updated'] ?? 0 }} Diperbarui</span>
                <span class="badge bg-warning-subtle text-warning-emphasis border border-warning-subtle">{{ $imp['skipped'] ?? 0 }} Dilewati</span>
                <span class="badge bg-danger-subtle text-danger border border-danger-subtle">{{ $imp['failed'] ?? 0 }} Gagal</span>
                @if(($imp['created_categories'] ?? 0) > 0 || ($imp['created_units'] ?? 0) > 0)
                    <span class="badge bg-info-subtle text-info-emphasis border border-info-subtle">
                        +{{ $imp['created_categories'] ?? 0 }} Kategori, +{{ $imp['created_units'] ?? 0 }} Satuan otomatis
                    </span>
                @endif
            </div>
            @if(!empty($impErrors))
                <details class="mt-2 small">
                    <summary class="text-danger fw-semibold" style="cursor: pointer;">Lihat detail baris dilewati / gagal ({{ count($impErrors) }})</summary>
                    <ul class="mb-0 mt-2 ps-3 text-muted" style="max-height: 180px; overflow-y: auto;">
                        @foreach($impErrors as $errLine)
                            <li>{{ $errLine }}</li>
                        @endforeach
                    </ul>
                </details>
            @endif
            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Tutup"></button>
        </div>
    @endif

    <!-- Filter & Search Toolbar Card -->
    <div class="card card-custom p-3 mb-4">
        <form method="GET" action="{{ route('products.index') }}" class="row g-2 align-items-center">
            <div class="col-12 col-md-4">
                <div class="input-group">
                    <span class="input-group-text bg-light border-end-0 text-muted"><i class="bi bi-search"></i></span>
                    <input type="text" name="search" class="form-control border-start-0" placeholder="Cari nama produk, SKU, barcode..." value="{{ request('search') }}">
                </div>
            </div>
            <div class="col-6 col-md-2">
                <select name="category_id" class="form-select" onchange="this.form.submit()">
                    <option value="">Semua Kategori</option>
                    @foreach($categories as $cat)
                        <option value="{{ $cat->id }}" {{ request('category_id') == $cat->id ? 'selected' : '' }}>{{ $cat->name }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-6 col-md-2">
                <select name="unit_id" class="form-select" onchange="this.form.submit()">
                    <option value="">Semua Satuan</option>
                    @foreach($units ?? [] as $u)
                        <option value="{{ $u->id }}" {{ request('unit_id') == $u->id ? 'selected' : '' }}>{{ $u->name }} {{ $u->short_name ? '(' . $u->short_name . ')' : '' }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-6 col-md-2">
                <select name="stock_status" class="form-select" onchange="this.form.submit()">
                    <option value="">Semua Status Stok</option>
                    <option value="low" {{ request('stock_status') === 'low' ? 'selected' : '' }}>Stok Menipis (&le; Min)</option>
                    <option value="empty" {{ request('stock_status') === 'empty' ? 'selected' : '' }}>Stok Habis (0)</option>
                </select>
            </div>
            <div class="col-6 col-md-2 d-flex gap-2">
                <button type="submit" class="btn btn-primary-custom w-100">Filter</button>
                @if(request()->hasAny(['search', 'category_id', 'unit_id', 'stock_status']))
                    <a href="{{ route('products.index') }}" class="btn btn-light border" title="Reset"><i class="bi bi-arrow-counterclockwise"></i></a>
                @endif
            </div>
        </form>
    </div>

    <!-- Form tersembunyi untuk cetak barcode massal & hapus produk massal -->
    <form id="bulkBarcodeForm" action="{{ route('products.barcode') }}" method="GET" class="d-none"></form>
    <form id="bulkDeleteForm" action="{{ route('products.bulk-destroy') }}" method="POST" class="d-none">
        @csrf
        @method('DELETE')
    </form>

    <!-- Banner Aksi Massal (muncul saat ada item terpilih) -->
    <div id="bulkActionBanner" class="alert alert-primary border border-primary-subtle rounded-3 py-2 px-3 mb-3 d-none d-flex flex-wrap justify-content-between align-items-center gap-2 small">
        <div>
            <i class="bi bi-check2-square me-1"></i>
            <strong id="bulkBannerText">0 produk dipilih</strong>
            @if($products->total() > $products->count())
                <span id="selectAllPagesPrompt" class="d-none ms-2">
                    &bull;
                    <button type="button" class="btn btn-link btn-sm p-0 fw-bold text-decoration-underline align-baseline" onclick="toggleSelectAllPages(true)">
                        Pilih semua {{ $products->total() }} produk di semua halaman?
                    </button>
                </span>
                <span id="allPagesSelectedNotice" class="d-none ms-2 text-primary-emphasis">
                    &bull; Semua <strong>{{ $products->total() }}</strong> produk sesuai filter aktif terpilih.
                    <button type="button" class="btn btn-link btn-sm p-0 fw-semibold text-decoration-underline align-baseline ms-1" onclick="toggleSelectAllPages(false)">
                        Hanya halaman ini
                    </button>
                </span>
            @endif
        </div>
        <div class="d-flex align-items-center gap-2">
            <button type="button" class="btn btn-sm btn-light border rounded-pill px-3" onclick="clearProductSelection()">
                Batal Pilih
            </button>
            @if(auth()->user()->hasPermission('products.manage'))
                <button type="button" class="btn btn-sm btn-danger rounded-pill px-3 fw-semibold" onclick="submitSelectedDelete()">
                    <i class="bi bi-trash-fill me-1"></i> Hapus (<span id="bannerDeleteCount">0</span>)
                </button>
            @endif
        </div>
    </div>

    <!-- Products Data Table -->
    <div class="card card-custom">
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0">
                <thead class="table-light">
                    <tr>
                        <th class="text-center" style="width: 40px;">
                            <input type="checkbox" class="form-check-input" id="selectAllProducts" title="Pilih Semua Produk di Halaman Ini">
                        </th>
                        <th style="width: 50px;">#</th>
                        <th>Foto</th>
                        <th>SKU / Barcode</th>
                        <th>Nama Produk</th>
                        <th>Kategori</th>
                        <th class="text-end">Harga Modal</th>
                        <th class="text-end">Harga Jual</th>
                        <th class="text-center">Stok</th>
                        <th class="text-center">Status</th>
                        <th class="text-center" style="width: 170px;">Aksi</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($products as $index => $prod)
                        <tr>
                            <td class="text-center">
                                <input type="checkbox" class="form-check-input product-checkbox" value="{{ $prod->id }}">
                            </td>
                            <td>{{ $products->firstItem() + $index }}</td>
                            <td>
                                @if($prod->image)
                                    <img src="{{ asset('storage/' . $prod->image) }}" alt="{{ $prod->name }}" class="rounded-3 object-fit-cover shadow-sm" style="width: 44px; height: 44px;">
                                @else
                                    <div class="rounded-3 bg-light text-muted d-flex align-items-center justify-content-center" style="width: 44px; height: 44px;">
                                        <i class="bi bi-box-seam fs-5"></i>
                                    </div>
                                @endif
                            </td>
                            <td>
                                <div class="fw-bold text-dark font-monospace" style="font-size: 0.85rem;">{{ $prod->sku }}</div>
                                @if($prod->barcode)
                                    <small class="text-muted d-block font-monospace"><i class="bi bi-upc-scan me-1"></i>{{ $prod->barcode }}</small>
                                @endif
                            </td>
                            <td>
                                <div class="fw-semibold text-dark">{{ $prod->name }}</div>
                                <small class="text-muted">
                                    {{ $prod->unit?->name ?? '-' }}
                                    @if(\App\Support\BranchContext::isAllBranchesMode() && $prod->branch)
                                        &bull; <span class="badge bg-info-subtle text-info-emphasis border border-info-subtle">{{ $prod->branch->name }}</span>
                                    @endif
                                </small>
                            </td>
                            <td>
                                <span class="badge bg-light text-dark border">{{ $prod->category?->name ?? 'Uncategorized' }}</span>
                            </td>
                            <td class="text-end text-muted small">
                                Rp {{ number_format($prod->cost_price, 0, ',', '.') }}
                            </td>
                            <td class="text-end">
                                @if($prod->has_discount)
                                    <div class="fw-bold text-danger">
                                        Rp {{ number_format($prod->final_price, 0, ',', '.') }}
                                    </div>
                                    <div class="text-decoration-line-through text-muted" style="font-size: 0.72rem;">
                                        Rp {{ number_format($prod->selling_price, 0, ',', '.') }}
                                    </div>
                                    <span class="badge bg-danger-subtle text-danger border border-danger-subtle" style="font-size: 0.65rem;">
                                        Disc: {{ $prod->discount_type === 'percentage' ? rtrim(rtrim(number_format((float)$prod->discount_value, 2, ',', '.'), '0'), ',') . '%' : 'Rp ' . number_format($prod->discount_value, 0, ',', '.') }}
                                    </span>
                                @else
                                    <div class="fw-bold text-primary">
                                        Rp {{ number_format($prod->selling_price, 0, ',', '.') }}
                                    </div>
                                @endif
                                @if($prod->hasAnyMemberPrice())
                                    <div class="mt-1">
                                        <span class="badge bg-warning-subtle text-warning-emphasis border border-warning-subtle" style="font-size: 0.65rem;" title="Memiliki Harga Khusus Member">
                                            <i class="bi bi-award-fill me-1"></i>Tier Member
                                        </span>
                                    </div>
                                @endif
                            </td>
                            <td class="text-center">
                                @if($prod->stock <= 0)
                                    <span class="badge bg-danger px-3 py-1 rounded-pill">Habis (0)</span>
                                @elseif($prod->stock <= $prod->min_stock)
                                    <span class="badge bg-warning text-dark px-3 py-1 rounded-pill" title="Mendekati batas minimum ({{ $prod->min_stock }})">
                                        {{ $prod->stock }} (Menipis)
                                    </span>
                                @else
                                    <span class="badge bg-success-subtle text-success border border-success-subtle px-3 py-1 rounded-pill">
                                        {{ $prod->stock }} {{ $prod->unit?->short_name }}
                                    </span>
                                @endif
                            </td>
                            <td class="text-center">
                                @if($prod->status)
                                    <span class="badge bg-success-subtle text-success">Aktif</span>
                                @else
                                    <span class="badge bg-secondary-subtle text-secondary">Nonaktif</span>
                                @endif
                            </td>
                            <td class="text-center">
                                <div class="btn-group btn-group-sm">
                                    <a href="{{ route('products.barcode', ['product_id' => $prod->id]) }}" class="btn btn-light border" title="Cetak Barcode Produk Ini">
                                        <i class="bi bi-upc-scan text-dark"></i>
                                    </a>
                                    <a href="{{ route('products.show', $prod->id) }}" class="btn btn-light border" title="Kartu Stok & Riwayat">
                                        <i class="bi bi-clock-history text-secondary"></i>
                                    </a>
                                    <a href="{{ route('products.edit', $prod->id) }}" class="btn btn-light border" title="Edit Produk">
                                        <i class="bi bi-pencil-square text-primary"></i>
                                    </a>
                                    <form action="{{ route('products.destroy', $prod->id) }}" method="POST" onsubmit="return confirm('Hapus produk {{ $prod->name }}?')">
                                        @csrf
                                        @method('DELETE')
                                        <button type="submit" class="btn btn-light border" title="Hapus">
                                            <i class="bi bi-trash text-danger"></i>
                                        </button>
                                    </form>
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="11" class="text-center py-5 text-muted">
                                <i class="bi bi-search fs-1 d-block mb-2 text-secondary"></i>
                                Tidak ada produk yang sesuai dengan kriteria pencarian.
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        @if($products->hasPages())
            <div class="p-3 border-top">
                {{ $products->links() }}
            </div>
        @endif
    </div>
</div>

@if(auth()->user()->hasPermission('products.manage'))
    @php
        $importTargetBranch = \App\Support\BranchContext::operationalBranch();
    @endphp
    <!-- Modal Import Produk dari Excel -->
    <div class="modal fade" id="importProductsModal" tabindex="-1" aria-labelledby="importProductsModalLabel" aria-hidden="true">
        <div class="modal-dialog modal-lg modal-dialog-centered">
            <form action="{{ route('products.import') }}" method="POST" enctype="multipart/form-data" class="modal-content rounded-4 border-0 shadow" id="importProductsForm">
                @csrf
                <div class="modal-header border-bottom">
                    <div>
                        <h6 class="modal-title fw-bold mb-0" id="importProductsModalLabel">
                            <i class="bi bi-file-earmark-arrow-up text-success me-1"></i> Import Data Produk dari Excel
                        </h6>
                        <small class="text-muted">Unggah file <code>.xlsx</code> atau <code>.csv</code> untuk menambah atau memperbarui produk secara massal</small>
                    </div>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
                </div>
                <div class="modal-body">
                    <div class="alert alert-success-subtle bg-success-subtle border border-success-subtle rounded-3 py-2 px-3 d-flex flex-column flex-sm-row justify-content-between align-items-sm-center gap-2 mb-3">
                        <div class="small text-dark">
                            <strong><i class="bi bi-1-circle-fill text-success me-1"></i>Belum punya format file?</strong><br>
                            <span class="text-muted">Unduh template Excel (.xlsx) lengkap dengan petunjuk &amp; referensi kategori/satuan.</span>
                        </div>
                        <a href="{{ route('products.import.template') }}" class="btn btn-sm btn-success rounded-pill px-3 flex-shrink-0">
                            <i class="bi bi-download me-1"></i> Unduh Template (.xlsx)
                        </a>
                    </div>

                    @if($importTargetBranch)
                        <div class="small text-muted mb-3">
                            <i class="bi bi-shop me-1 text-primary"></i>
                            Target Cabang Import: <strong class="text-dark">{{ $importTargetBranch->name }}</strong>
                        </div>
                    @endif

                    <div class="mb-3">
                        <label for="importExcelFile" class="form-label fw-semibold small">
                            <i class="bi bi-2-circle-fill text-primary me-1"></i>Pilih File Excel / CSV <span class="text-danger">*</span>
                        </label>
                        <input
                            type="file"
                            class="form-control"
                            id="importExcelFile"
                            name="file"
                            accept=".xlsx,.csv"
                            required
                        >
                        <div class="form-text">
                            Format didukung: <strong>.xlsx</strong> (disarankan) atau <strong>.csv</strong> (koma / titik koma). Maksimal 5 MB.
                            Kolom wajib: <strong>Nama Produk</strong> dan <strong>Harga Jual</strong>.
                        </div>
                    </div>

                    <div class="row g-3">
                        <div class="col-12 col-md-6">
                            <label for="importDuplicateMode" class="form-label fw-semibold small">Jika SKU / Barcode Sudah Ada</label>
                            <select name="duplicate_mode" id="importDuplicateMode" class="form-select form-select-sm">
                                <option value="skip" selected>Lewati baris duplikat (Aman)</option>
                                <option value="update">Perbarui data produk yang sudah ada</option>
                            </select>
                        </div>
                        <div class="col-12 col-md-6 d-flex flex-column justify-content-center gap-2">
                            <div class="form-check">
                                <input class="form-check-input" type="checkbox" name="auto_create_master" value="1" id="chkAutoCreateMaster" checked>
                                <label class="form-check-label small" for="chkAutoCreateMaster">
                                    Otomatis buat Kategori &amp; Satuan jika belum ada
                                </label>
                            </div>
                            <div class="form-check d-none" id="wrapUpdateStockOnExisting">
                                <input class="form-check-input" type="checkbox" name="update_stock_on_existing" value="1" id="chkUpdateStockOnExisting">
                                <label class="form-check-label small text-warning-emphasis" for="chkUpdateStockOnExisting">
                                    Ikut sesuaikan stok produk lama (via Stock Adjustment)
                                </label>
                            </div>
                        </div>
                    </div>
                </div>
                <div class="modal-footer border-top py-2">
                    <button type="button" class="btn btn-sm btn-light border rounded-pill px-4" data-bs-dismiss="modal">Batal</button>
                    <button type="submit" class="btn btn-sm btn-success rounded-pill px-4 fw-semibold" id="btnSubmitImportProducts">
                        <i class="bi bi-cloud-upload me-1"></i> Mulai Import
                    </button>
                </div>
            </form>
        </div>
    </div>
@endif

@php
    $activeFilterParams = request()->only(['search', 'category_id', 'unit_id', 'status', 'stock_status']);
@endphp

@push('scripts')
<script>
    const selectAllCheckbox = document.getElementById('selectAllProducts');
    const productCheckboxes = Array.from(document.querySelectorAll('.product-checkbox'));
    const btnPrintSelected = document.getElementById('btnPrintSelectedBarcode');
    const btnDeleteSelected = document.getElementById('btnDeleteSelectedProducts');
    const selectedCountSpan = document.getElementById('selectedCount');
    const selectedDeleteCountSpan = document.getElementById('selectedDeleteCount');
    const bannerDeleteCountSpan = document.getElementById('bannerDeleteCount');
    const bulkActionBanner = document.getElementById('bulkActionBanner');
    const bulkBannerText = document.getElementById('bulkBannerText');
    const selectAllPagesPrompt = document.getElementById('selectAllPagesPrompt');
    const allPagesSelectedNotice = document.getElementById('allPagesSelectedNotice');
    const bulkForm = document.getElementById('bulkBarcodeForm');
    const bulkDeleteForm = document.getElementById('bulkDeleteForm');

    const totalMatchingProducts = {{ (int) $products->total() }};
    const currentPageProductsCount = {{ (int) $products->count() }};
    const activeFilterParams = @json($activeFilterParams);
    let selectAllMatchingPages = false;

    function updateSelectedCount() {
        const checked = productCheckboxes.filter(cb => cb.checked);
        const countOnPage = checked.length;

        // Highlight baris yang dipilih
        productCheckboxes.forEach(cb => {
            const tr = cb.closest('tr');
            if (tr) tr.classList.toggle('table-active', cb.checked);
        });

        // Sinkronkan status checkbox Select All (checked / indeterminate)
        if (selectAllCheckbox) {
            if (countOnPage === 0) {
                selectAllCheckbox.checked = false;
                selectAllCheckbox.indeterminate = false;
                selectAllMatchingPages = false;
            } else if (countOnPage === currentPageProductsCount && currentPageProductsCount > 0) {
                selectAllCheckbox.checked = true;
                selectAllCheckbox.indeterminate = false;
            } else {
                selectAllCheckbox.checked = false;
                selectAllCheckbox.indeterminate = true;
                selectAllMatchingPages = false;
            }
        }

        const effectiveDeleteCount = selectAllMatchingPages ? totalMatchingProducts : countOnPage;

        if (selectedCountSpan) selectedCountSpan.textContent = countOnPage;
        if (selectedDeleteCountSpan) selectedDeleteCountSpan.textContent = effectiveDeleteCount;
        if (bannerDeleteCountSpan) bannerDeleteCountSpan.textContent = effectiveDeleteCount;

        const hasSelection = countOnPage > 0;

        if (btnPrintSelected) {
            btnPrintSelected.classList.toggle('d-none', !hasSelection);
            btnPrintSelected.classList.toggle('d-flex', hasSelection);
        }
        if (btnDeleteSelected) {
            btnDeleteSelected.classList.toggle('d-none', !hasSelection);
            btnDeleteSelected.classList.toggle('d-flex', hasSelection);
        }
        if (bulkActionBanner) {
            bulkActionBanner.classList.toggle('d-none', !hasSelection);
            if (bulkBannerText) {
                bulkBannerText.textContent = selectAllMatchingPages
                    ? `${totalMatchingProducts} produk dipilih (semua halaman)`
                    : `${countOnPage} produk dipilih`;
            }
        }

        if (selectAllPagesPrompt && allPagesSelectedNotice) {
            const allOnPageChecked = countOnPage === currentPageProductsCount && totalMatchingProducts > currentPageProductsCount;
            selectAllPagesPrompt.classList.toggle('d-none', !allOnPageChecked || selectAllMatchingPages);
            allPagesSelectedNotice.classList.toggle('d-none', !selectAllMatchingPages);
        }
    }

    function toggleSelectAllPages(enable) {
        selectAllMatchingPages = Boolean(enable);
        updateSelectedCount();
    }

    function clearProductSelection() {
        selectAllMatchingPages = false;
        productCheckboxes.forEach(cb => cb.checked = false);
        updateSelectedCount();
    }

    if (selectAllCheckbox) {
        selectAllCheckbox.addEventListener('change', function () {
            selectAllMatchingPages = false;
            productCheckboxes.forEach(cb => {
                cb.checked = selectAllCheckbox.checked;
            });
            updateSelectedCount();
        });
    }

    productCheckboxes.forEach(cb => {
        cb.addEventListener('change', updateSelectedCount);
    });

    function submitSelectedBarcodes() {
        const checked = productCheckboxes.filter(cb => cb.checked);
        if (checked.length === 0) return;

        bulkForm.innerHTML = '';
        checked.forEach(cb => {
            const input = document.createElement('input');
            input.type = 'hidden';
            input.name = 'product_ids[]';
            input.value = cb.value;
            bulkForm.appendChild(input);
        });
        bulkForm.submit();
    }

    function submitSelectedDelete() {
        const checked = productCheckboxes.filter(cb => cb.checked);
        if (checked.length === 0 && !selectAllMatchingPages) return;

        const targetCount = selectAllMatchingPages ? totalMatchingProducts : checked.length;
        const msg = selectAllMatchingPages
            ? `Yakin ingin menghapus SEMUA ${targetCount} produk yang sesuai filter di semua halaman?`
            : `Yakin ingin menghapus ${targetCount} produk terpilih?`;

        if (!confirm(msg)) return;

        // Bersihkan input dinamis sebelumnya, pertahankan _token dan _method
        bulkDeleteForm.querySelectorAll('.bulk-dyn-input').forEach(el => el.remove());

        const addHidden = (name, value) => {
            const inp = document.createElement('input');
            inp.type = 'hidden';
            inp.className = 'bulk-dyn-input';
            inp.name = name;
            inp.value = value;
            bulkDeleteForm.appendChild(inp);
        };

        if (selectAllMatchingPages) {
            addHidden('select_all_matching', '1');
            Object.entries(activeFilterParams || {}).forEach(([k, v]) => {
                if (v !== null && v !== undefined && v !== '') {
                    addHidden(k, v);
                }
            });
        } else {
            checked.forEach(cb => addHidden('product_ids[]', cb.value));
        }

        bulkDeleteForm.submit();
    }

    // Modal Import Excel controls
    const importDuplicateModeEl = document.getElementById('importDuplicateMode');
    const wrapUpdateStockEl = document.getElementById('wrapUpdateStockOnExisting');
    const chkUpdateStockEl = document.getElementById('chkUpdateStockOnExisting');
    const importProductsForm = document.getElementById('importProductsForm');
    const btnSubmitImport = document.getElementById('btnSubmitImportProducts');

    if (importDuplicateModeEl && wrapUpdateStockEl) {
        const syncImportStockOption = () => {
            const isUpdate = importDuplicateModeEl.value === 'update';
            wrapUpdateStockEl.classList.toggle('d-none', !isUpdate);
            if (!isUpdate && chkUpdateStockEl) {
                chkUpdateStockEl.checked = false;
            }
        };
        importDuplicateModeEl.addEventListener('change', syncImportStockOption);
        syncImportStockOption();
    }

    if (importProductsForm && btnSubmitImport) {
        importProductsForm.addEventListener('submit', function () {
            btnSubmitImport.disabled = true;
            btnSubmitImport.innerHTML = '<span class="spinner-border spinner-border-sm me-1"></span> Mengimpor...';
        });
    }
</script>
@endpush
@endsection
