@extends('layouts.app')

@section('title', 'Riwayat Stok Opname')

@section('content')
<div class="container-fluid px-0">
    <div class="d-flex flex-column flex-md-row justify-content-between align-items-md-center gap-3 mb-4">
        <div>
            <h4 class="fw-bold mb-1">Riwayat Stok Opname</h4>
            <p class="text-muted small mb-0">Daftar pemeriksaan fisik inventori, rekap per alasan selisih, dan penyesuaian stok sistem</p>
        </div>
        <div class="d-flex align-items-center gap-2">
            @if($selectedReason !== null)
                <a href="{{ route('stock-opnames.index') }}" class="btn btn-outline-secondary btn-sm rounded-pill px-3">
                    <i class="bi bi-arrow-counterclockwise me-1"></i> Reset Filter Alasan
                </a>
            @endif
            <a href="{{ route('stock-opnames.create') }}" class="btn btn-primary-custom d-flex align-items-center gap-1 shadow-sm">
                <i class="bi bi-plus-circle-fill"></i> Buat Stok Opname Baru
            </a>
        </div>
    </div>

    <!-- Navigasi Tab Utama -->
    <ul class="nav nav-pills bg-white p-2 rounded-4 shadow-sm border mb-4 gap-2" id="opnameTabs" role="tablist">
        <li class="nav-item" role="presentation">
            <button class="nav-link rounded-3 fw-semibold d-flex align-items-center gap-2 {{ $activeTab === 'documents' ? 'active' : '' }}"
                    id="tab-documents-btn"
                    data-bs-toggle="tab"
                    data-bs-target="#tab-documents"
                    type="button"
                    role="tab"
                    aria-controls="tab-documents"
                    aria-selected="{{ $activeTab === 'documents' ? 'true' : 'false' }}">
                <i class="bi bi-clipboard2-check"></i>
                <span>Daftar Dokumen Stok Opname</span>
                <span class="badge {{ $activeTab === 'documents' ? 'bg-white text-primary' : 'bg-light text-secondary border' }} rounded-pill">
                    {{ $opnames->total() }}
                </span>
            </button>
        </li>
        <li class="nav-item" role="presentation">
            <button class="nav-link rounded-3 fw-semibold d-flex align-items-center gap-2 {{ $activeTab === 'reasons' ? 'active' : '' }}"
                    id="tab-reasons-btn"
                    data-bs-toggle="tab"
                    data-bs-target="#tab-reasons"
                    type="button"
                    role="tab"
                    aria-controls="tab-reasons"
                    aria-selected="{{ $activeTab === 'reasons' ? 'true' : 'false' }}">
                <i class="bi bi-tags-fill"></i>
                <span>Rekap Jumlah Produk per Alasan Opname</span>
                <span class="badge {{ $activeTab === 'reasons' ? 'bg-white text-primary' : 'bg-light text-secondary border' }} rounded-pill">
                    {{ $reasonSummary->count() }}
                </span>
            </button>
        </li>
    </ul>

    <div class="tab-content" id="opnameTabsContent">
        <!-- TAB 1 (DEFAULT): Daftar Dokumen Stok Opname -->
        <div class="tab-pane fade {{ $activeTab === 'documents' ? 'show active' : '' }}" id="tab-documents" role="tabpanel" aria-labelledby="tab-documents-btn">
            <!-- Riwayat Stok Opname Per Produk untuk Alasan yang Dipilih -->
            @if($selectedReason !== null && $filteredDetails !== null)
                <div class="card card-custom border-primary mb-4" id="filtered-opname-history">
                    <div class="card-header bg-primary-subtle border-bottom py-3 d-flex flex-wrap justify-content-between align-items-center gap-2">
                        <div>
                            <h6 class="fw-bold mb-0 text-primary">
                                <i class="bi bi-funnel-fill me-1"></i> Riwayat Stok Opname Produk — Alasan: "{{ $selectedReasonLabel }}"
                            </h6>
                            <small class="text-primary-emphasis">
                                Menampilkan {{ $filteredDetails->total() }} catatan opname produk yang menggunakan alasan ini
                            </small>
                        </div>
                        <div class="d-flex align-items-center gap-2">
                            <a href="{{ route('stock-opnames.index', ['tab' => 'reasons']) }}" class="btn btn-sm btn-outline-primary rounded-pill px-3">
                                <i class="bi bi-tags me-1"></i> Pilih Alasan Lain
                            </a>
                            <a href="{{ route('stock-opnames.index') }}" class="btn btn-sm btn-light border rounded-pill px-3">
                                <i class="bi bi-x-circle me-1"></i> Tutup Filter
                            </a>
                        </div>
                    </div>
                    <div class="table-responsive">
                        <table class="table table-hover align-middle mb-0 small">
                            <thead class="table-light">
                                <tr>
                                    <th style="width: 45px;">#</th>
                                    <th>No. Dokumen & Tanggal</th>
                                    <th>Produk (SKU)</th>
                                    <th class="text-center">Stok Sistem</th>
                                    <th class="text-center">Stok Fisik</th>
                                    <th class="text-center">Selisih</th>
                                    <th class="text-center">% Selisih</th>
                                    <th class="text-end">Estimasi Nilai</th>
                                    <th>Petugas</th>
                                    <th class="text-center" style="width: 110px;">Aksi</th>
                                </tr>
                            </thead>
                            <tbody>
                                @forelse($filteredDetails as $idx => $det)
                                    @php
                                        $detDiffVal = (float) $det->difference * (float) $det->cost_price;
                                        $fmtQty = fn ($v) => rtrim(rtrim(number_format((float) $v, 3, ',', '.'), '0'), ',');
                                    @endphp
                                    <tr>
                                        <td>{{ $filteredDetails->firstItem() + $idx }}</td>
                                        <td>
                                            <a href="{{ route('stock-opnames.show', $det->stock_opname_id) }}" class="badge bg-light text-primary border font-monospace text-decoration-none">
                                                {{ $det->stockOpname?->opname_number ?? '#' . $det->stock_opname_id }}
                                            </a>
                                            <div class="text-muted mt-1" style="font-size: 0.72rem;">
                                                {{ $det->stockOpname?->opname_date?->format('d/m/Y') ?? '-' }}
                                                @if(\App\Support\BranchContext::isAllBranchesMode() && $det->stockOpname?->branch)
                                                    &bull; <span class="text-info-emphasis">{{ $det->stockOpname->branch->name }}</span>
                                                @endif
                                            </div>
                                        </td>
                                        <td>
                                            @if($det->product)
                                                <a href="{{ route('stocks.card', $det->product_id) }}" class="fw-semibold text-dark text-decoration-none" title="Buka Kartu Stok Produk">
                                                    {{ $det->product->name }}
                                                </a>
                                                <div class="text-muted font-monospace" style="font-size: 0.72rem;">
                                                    SKU: {{ $det->product->sku }}
                                                </div>
                                            @else
                                                <span class="text-muted">Produk Dihapus</span>
                                            @endif
                                        </td>
                                        <td class="text-center">{{ $fmtQty($det->system_stock) }}</td>
                                        <td class="text-center fw-bold">{{ $fmtQty($det->physical_stock) }}</td>
                                        <td class="text-center">
                                            @if((float) $det->difference > 0)
                                                <span class="badge bg-success px-2">+{{ $fmtQty($det->difference) }}</span>
                                            @elseif((float) $det->difference < 0)
                                                <span class="badge bg-danger px-2">-{{ $fmtQty(abs((float) $det->difference)) }}</span>
                                            @else
                                                <span class="badge bg-secondary px-2">0</span>
                                            @endif
                                        </td>
                                        <td class="text-center">
                                            @if($det->difference > 0)
                                                <span class="badge bg-success-subtle text-success border border-success-subtle">{{ $det->formatted_difference_percentage }}</span>
                                            @elseif($det->difference < 0)
                                                <span class="badge bg-danger-subtle text-danger border border-danger-subtle">{{ $det->formatted_difference_percentage }}</span>
                                            @else
                                                <span class="badge bg-secondary-subtle text-secondary border border-secondary-subtle">0%</span>
                                            @endif
                                        </td>
                                        <td class="text-end fw-semibold {{ $detDiffVal < 0 ? 'text-danger' : ($detDiffVal > 0 ? 'text-success' : 'text-muted') }}">
                                            {{ $detDiffVal > 0 ? '+' : '' }}Rp {{ number_format($detDiffVal, 0, ',', '.') }}
                                        </td>
                                        <td class="text-muted">{{ $det->stockOpname?->user?->name ?? 'Admin' }}</td>
                                        <td class="text-center">
                                            <div class="d-inline-flex gap-1">
                                                <a href="{{ route('stock-opnames.show', $det->stock_opname_id) }}" class="btn btn-sm btn-light border py-0 px-2" title="Lihat Dokumen Opname">
                                                    <i class="bi bi-eye text-primary"></i>
                                                </a>
                                                @if($det->product_id)
                                                    <a href="{{ route('stocks.card', $det->product_id) }}" class="btn btn-sm btn-light border py-0 px-2" title="Lihat Kartu Stok Produk">
                                                        <i class="bi bi-clock-history text-secondary"></i>
                                                    </a>
                                                @endif
                                            </div>
                                        </td>
                                    </tr>
                                @empty
                                    <tr>
                                        <td colspan="10" class="text-center py-4 text-muted">
                                            Belum ada riwayat stok opname produk dengan alasan <strong>"{{ $selectedReasonLabel }}"</strong>.
                                        </td>
                                    </tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                    @if($filteredDetails->hasPages())
                        <div class="p-3 border-top">
                            {{ $filteredDetails->links() }}
                        </div>
                    @endif
                </div>
            @endif

            <!-- Daftar Dokumen Riwayat Stok Opname -->
            <div class="card card-custom">
                <div class="card-header bg-white border-bottom py-3 d-flex justify-content-between align-items-center">
                    <h6 class="fw-bold mb-0">
                        <i class="bi bi-clipboard2-check text-primary me-1"></i>
                        {{ $selectedReason !== null ? 'Dokumen Stok Opname Terkait Alasan "' . $selectedReasonLabel . '"' : 'Daftar Dokumen Stok Opname' }}
                    </h6>
                    <span class="small text-muted">{{ $opnames->total() }} Dokumen</span>
                </div>
                <div class="table-responsive">
                    <table class="table table-hover align-middle mb-0">
                        <thead class="table-light">
                            <tr>
                                <th style="width: 50px;">#</th>
                                <th>No. Dokumen Opname</th>
                                <th>Tanggal Opname</th>
                                <th>Petugas Pelaksana</th>
                                <th class="text-center">Jumlah Item Diperiksa</th>
                                <th class="text-center">Total Selisih</th>
                                <th class="text-center">% Selisih</th>
                                <th>Catatan</th>
                                <th class="text-center" style="width: 100px;">Aksi</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse($opnames as $index => $op)
                                @php
                                    $opSysStock = round((float) $op->details->sum('system_stock'), 3);
                                    $opPhysStock = round((float) $op->details->sum('physical_stock'), 3);
                                    $opDiff = round((float) $op->details->sum('difference'), 3);
                                    $opDiffFmt = rtrim(rtrim(number_format(abs($opDiff), 3, ',', '.'), '0'), ',');
                                    $opPct = $opSysStock > 0 ? round(($opDiff / $opSysStock) * 100, 2) : ($opPhysStock > 0 ? 100.0 : 0.0);
                                    $opPctText = $opPct == 0
                                        ? '0%'
                                        : ($opPct > 0 ? '+' : '-') . rtrim(rtrim(number_format(abs($opPct), 2, ',', '.'), '0'), ',') . '%';
                                @endphp
                                <tr>
                                    <td>{{ $opnames->firstItem() + $index }}</td>
                                    <td>
                                        <span class="badge bg-light text-primary border font-monospace fs-6">{{ $op->opname_number }}</span>
                                        @if(\App\Support\BranchContext::isAllBranchesMode() && $op->branch)
                                            <div class="small text-info-emphasis mt-1" style="font-size: 0.72rem;">{{ $op->branch->name }}</div>
                                        @endif
                                    </td>
                                    <td>{{ $op->opname_date->format('d/m/Y') }}</td>
                                    <td>{{ $op->user?->name ?? 'Admin' }}</td>
                                    <td class="text-center">
                                        <span class="badge bg-secondary-subtle text-secondary px-3 py-1 rounded-pill">
                                            {{ $op->details->count() }} Produk
                                        </span>
                                    </td>
                                    <td class="text-center">
                                        @if($opDiff > 0)
                                            <span class="badge bg-success px-2 py-1">+{{ $opDiffFmt }}</span>
                                        @elseif($opDiff < 0)
                                            <span class="badge bg-danger px-2 py-1">-{{ $opDiffFmt }}</span>
                                        @else
                                            <span class="badge bg-secondary px-2 py-1">0</span>
                                        @endif
                                    </td>
                                    <td class="text-center">
                                        @if($opDiff > 0)
                                            <span class="badge bg-success-subtle text-success border border-success-subtle px-2 py-1">{{ $opPctText }}</span>
                                        @elseif($opDiff < 0)
                                            <span class="badge bg-danger-subtle text-danger border border-danger-subtle px-2 py-1">{{ $opPctText }}</span>
                                        @else
                                            <span class="badge bg-secondary-subtle text-secondary border border-secondary-subtle px-2 py-1">0%</span>
                                        @endif
                                    </td>
                                    <td class="small text-muted">{{ $op->notes ?? '-' }}</td>
                                    <td class="text-center">
                                        <a href="{{ route('stock-opnames.show', $op->id) }}" class="btn btn-sm btn-light border" title="Lihat Rincian Selisih">
                                            <i class="bi bi-eye text-primary"></i>
                                        </a>
                                    </td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="9" class="text-center py-5 text-muted">Belum ada riwayat pelaksanaan stok opname.</td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
                @if($opnames->hasPages())
                    <div class="p-3 border-top">
                        {{ $opnames->links() }}
                    </div>
                @endif
            </div>
        </div>

        <!-- TAB 2: Rekap Jumlah Produk per Alasan Opname -->
        <div class="tab-pane fade {{ $activeTab === 'reasons' ? 'show active' : '' }}" id="tab-reasons" role="tabpanel" aria-labelledby="tab-reasons-btn">
            <div class="card card-custom">
                <div class="card-header bg-white border-bottom py-3 d-flex flex-wrap justify-content-between align-items-center gap-2">
                    <div>
                        <h6 class="fw-bold mb-0">
                            <i class="bi bi-tags-fill text-primary me-1"></i> Rekap Jumlah Produk per Alasan Opname
                        </h6>
                        <small class="text-muted">Klik angka pada kolom <strong>Jumlah Produk</strong> untuk masuk ke riwayat stok opname produk terkait</small>
                    </div>
                    <div class="d-flex align-items-center gap-2">
                        <span class="badge bg-light text-secondary border px-2 py-1">
                            {{ $reasonSummary->count() }} Pilihan Alasan
                        </span>
                        <button type="button" class="btn btn-sm btn-primary-custom rounded-pill px-3" data-bs-toggle="modal" data-bs-target="#addOpnameReasonModal">
                            <i class="bi bi-plus-lg me-1"></i> Tambah Alasan
                        </button>
                    </div>
                </div>
                <div class="table-responsive">
                    <table class="table table-hover align-middle mb-0 small">
                        <thead class="table-light">
                            <tr>
                                <th style="width: 45px;">#</th>
                                <th>Keterangan / Alasan Opname</th>
                                <th class="text-center" style="width: 170px;">Jumlah Produk</th>
                                <th class="text-center" style="width: 140px;">Total Kejadian</th>
                                <th class="text-center" style="width: 130px;">Total Selisih Unit</th>
                                <th class="text-end" style="width: 180px;">Estimasi Nilai Selisih</th>
                                <th class="text-center" style="width: 110px;">Aksi</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse($reasonSummary as $rIdx => $r)
                                @php
                                    $isActiveReason = $selectedReason !== null && $selectedReason === $r->key;
                                @endphp
                                <tr class="{{ $isActiveReason ? 'table-primary bg-opacity-10' : '' }}">
                                    <td class="text-muted">{{ $rIdx + 1 }}</td>
                                    <td>
                                        <span class="fw-semibold text-dark">{{ $r->label }}</span>
                                        @if(!$r->is_master && $r->key !== '__empty__')
                                            <span class="badge bg-light text-muted border ms-1" style="font-size: 0.65rem;">Historis</span>
                                        @endif
                                        @if($isActiveReason)
                                            <span class="badge bg-primary ms-1" style="font-size: 0.65rem;">Filter Aktif</span>
                                        @endif
                                    </td>
                                    <td class="text-center">
                                        <a href="{{ route('stock-opnames.index', ['reason' => $r->key]) }}#filtered-opname-history"
                                           class="badge {{ $isActiveReason ? 'bg-primary text-white' : ($r->products_count > 0 ? 'bg-primary-subtle text-primary border border-primary-subtle' : 'bg-light text-secondary border') }} text-decoration-none px-3 py-2 rounded-pill d-inline-flex align-items-center gap-1"
                                           title="Klik untuk melihat riwayat stok opname produk dengan alasan: {{ $r->label }}">
                                            <i class="bi bi-box-seam"></i>
                                            <span>{{ $r->products_count }} Produk</span>
                                            <i class="bi bi-arrow-right-short"></i>
                                        </a>
                                    </td>
                                    <td class="text-center text-muted">
                                        {{ $r->records_count }} kali opname
                                    </td>
                                    <td class="text-center">
                                        @php $rDiffFmt = rtrim(rtrim(number_format(abs((float) $r->total_difference), 3, ',', '.'), '0'), ','); @endphp
                                        @if((float) $r->total_difference > 0)
                                            <span class="badge bg-success-subtle text-success border border-success-subtle px-2">+{{ $rDiffFmt }}</span>
                                        @elseif((float) $r->total_difference < 0)
                                            <span class="badge bg-danger-subtle text-danger border border-danger-subtle px-2">-{{ $rDiffFmt }}</span>
                                        @else
                                            <span class="text-muted">0</span>
                                        @endif
                                    </td>
                                    <td class="text-end fw-semibold {{ $r->total_diff_value < 0 ? 'text-danger' : ($r->total_diff_value > 0 ? 'text-success' : 'text-muted') }}">
                                        {{ $r->total_diff_value > 0 ? '+' : '' }}Rp {{ number_format($r->total_diff_value, 0, ',', '.') }}
                                    </td>
                                    <td class="text-center">
                                        @if($r->is_master && $r->id)
                                            <div class="d-inline-flex gap-1">
                                                <button type="button"
                                                        class="btn btn-sm btn-light border text-primary py-0 px-2"
                                                        title="Edit Alasan"
                                                        data-reason-id="{{ $r->id }}"
                                                        data-reason-name="{{ $r->label }}"
                                                        onclick="openEditReasonModal(this)">
                                                    <i class="bi bi-pencil-square"></i>
                                                </button>
                                                <form action="{{ route('stock-opname-reasons.destroy', $r->id) }}" method="POST" class="d-inline" onsubmit="return confirm('Hapus pilihan alasan &quot;{{ addslashes($r->label) }}&quot; dari daftar dropdown? Riwayat opname lama tetap tersimpan.')">
                                                    @csrf
                                                    @method('DELETE')
                                                    <button type="submit" class="btn btn-sm btn-light border text-danger py-0 px-2" title="Hapus Alasan">
                                                        <i class="bi bi-trash"></i>
                                                    </button>
                                                </form>
                                            </div>
                                        @else
                                            <span class="text-muted">-</span>
                                        @endif
                                    </td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="7" class="text-center py-5 text-muted">Belum ada pilihan alasan opname.</td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- Modal: Tambah Alasan Opname -->
<div class="modal fade" id="addOpnameReasonModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-sm">
        <form action="{{ route('stock-opname-reasons.store') }}" method="POST" class="modal-content border-0 shadow">
            @csrf
            <div class="modal-header border-bottom">
                <h6 class="modal-title fw-bold"><i class="bi bi-plus-circle text-primary me-1"></i> Tambah Alasan Opname</h6>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
            </div>
            <div class="modal-body">
                <label class="form-label small fw-semibold">Nama Keterangan / Alasan <span class="text-danger">*</span></label>
                <input type="text" name="name" class="form-control" maxlength="150" required placeholder="Contoh: Kemasan bocor">
            </div>
            <div class="modal-footer border-top py-2">
                <button type="button" class="btn btn-sm btn-light rounded-pill px-3" data-bs-dismiss="modal">Batal</button>
                <button type="submit" class="btn btn-sm btn-primary-custom rounded-pill px-3">
                    <i class="bi bi-check2 me-1"></i> Simpan
                </button>
            </div>
        </form>
    </div>
</div>

<!-- Modal: Edit Alasan Opname -->
<div class="modal fade" id="editOpnameReasonModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-sm">
        <form id="editOpnameReasonForm" action="" method="POST" class="modal-content border-0 shadow">
            @csrf
            @method('PUT')
            <div class="modal-header border-bottom">
                <h6 class="modal-title fw-bold"><i class="bi bi-pencil-square text-primary me-1"></i> Edit Alasan Opname</h6>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
            </div>
            <div class="modal-body">
                <label for="editOpnameReasonInput" class="form-label small fw-semibold">Nama Keterangan / Alasan <span class="text-danger">*</span></label>
                <input type="text" name="name" id="editOpnameReasonInput" class="form-control" maxlength="150" required>
                <div class="form-text small">Riwayat stok opname yang memakai alasan ini akan ikut diperbarui secara otomatis.</div>
            </div>
            <div class="modal-footer border-top py-2">
                <button type="button" class="btn btn-sm btn-light rounded-pill px-3" data-bs-dismiss="modal">Batal</button>
                <button type="submit" class="btn btn-sm btn-primary-custom rounded-pill px-3">
                    <i class="bi bi-check2 me-1"></i> Simpan Perubahan
                </button>
            </div>
        </form>
    </div>
</div>
@endsection

@push('scripts')
<script>
    const updateReasonBaseUrl = @json(url('/stock-opname-reasons'));

    function openEditReasonModal(btn) {
        const id = btn.getAttribute('data-reason-id');
        const name = btn.getAttribute('data-reason-name') || '';
        const form = document.getElementById('editOpnameReasonForm');
        const input = document.getElementById('editOpnameReasonInput');

        form.action = `${updateReasonBaseUrl}/${id}`;
        input.value = name;

        const modalEl = document.getElementById('editOpnameReasonModal');
        bootstrap.Modal.getOrCreateInstance(modalEl).show();
        setTimeout(() => {
            input.focus();
            input.select();
        }, 200);
    }

    document.addEventListener('DOMContentLoaded', function () {
        // Sinkronkan styling badge counter saat berpindah tab Bootstrap
        document.querySelectorAll('#opnameTabs button[data-bs-toggle="tab"]').forEach(btn => {
            btn.addEventListener('shown.bs.tab', function () {
                document.querySelectorAll('#opnameTabs button[data-bs-toggle="tab"]').forEach(b => {
                    const badge = b.querySelector('.badge');
                    if (!badge) return;
                    if (b.classList.contains('active')) {
                        badge.className = 'badge bg-white text-primary rounded-pill';
                    } else {
                        badge.className = 'badge bg-light text-secondary border rounded-pill';
                    }
                });
            });
        });
    });
</script>
@endpush
