@extends('layouts.app')

@section('title', 'Data Alat Grill')

@section('content')
<div class="container-fluid px-0">
    <div class="d-flex flex-column flex-md-row justify-content-between align-items-md-center gap-3 mb-4">
        <div>
            <h4 class="fw-bold mb-1"><i class="bi bi-fire text-danger me-2"></i>Data Alat Grill</h4>
            <p class="text-muted small mb-0">Kelola stok unit alat sewa (terpisah dari produk penjualan), tarif harian, dan kondisi peralatan</p>
        </div>
        <div class="d-flex flex-wrap gap-2">
            <a href="{{ route('rental-packages.index') }}" class="btn btn-outline-primary btn-sm rounded-pill px-3">
                <i class="bi bi-box2-heart me-1"></i> Paket Sewa
            </a>
            <a href="{{ route('rentals.index') }}" class="btn btn-outline-secondary btn-sm rounded-pill px-3">
                <i class="bi bi-list-check me-1"></i> Transaksi Sewa
            </a>
            <button type="button" class="btn btn-primary-custom btn-sm rounded-pill px-3" data-bs-toggle="modal" data-bs-target="#addRentalItemModal">
                <i class="bi bi-plus-circle me-1"></i> Tambah Alat Baru
            </button>
        </div>
    </div>

    <div class="row g-3 mb-4">
        <div class="col-6 col-md-3">
            <div class="card card-custom p-3 bg-white border-start border-4 border-primary">
                <small class="text-muted d-block">Total Unit Dimiliki</small>
                <h4 class="fw-bold text-dark mb-0">{{ number_format($stats['total_qty']) }} Unit</h4>
                <small class="text-muted">{{ $stats['total_sku'] }} jenis alat</small>
            </div>
        </div>
        <div class="col-6 col-md-3">
            <div class="card card-custom p-3 bg-white border-start border-4 border-success">
                <small class="text-muted d-block">Tersedia Siap Sewa</small>
                <h4 class="fw-bold text-success mb-0">{{ number_format($stats['available_qty']) }} Unit</h4>
            </div>
        </div>
        <div class="col-6 col-md-3">
            <div class="card card-custom p-3 bg-white border-start border-4 border-warning">
                <small class="text-muted d-block">Sedang Disewa</small>
                <h4 class="fw-bold text-warning-emphasis mb-0">{{ number_format($stats['rented_qty']) }} Unit</h4>
            </div>
        </div>
        <div class="col-6 col-md-3">
            <div class="card card-custom p-3 bg-white border-start border-4 border-danger">
                <small class="text-muted d-block">Rusak / Servis</small>
                <h4 class="fw-bold text-danger mb-0">{{ number_format($stats['damaged_qty']) }} Unit</h4>
            </div>
        </div>
    </div>

    <div class="card card-custom p-3 mb-4">
        <form method="GET" action="{{ route('rental-items.index') }}" class="row g-2">
            <div class="col-12 col-md-9">
                <input type="text" name="search" class="form-control form-control-sm" placeholder="Cari kode, nama alat grill, atau kategori..." value="{{ request('search') }}">
            </div>
            <div class="col-12 col-md-3 d-flex gap-2">
                <button type="submit" class="btn btn-primary-custom btn-sm w-100"><i class="bi bi-search me-1"></i> Cari</button>
                @if(request('search'))
                    <a href="{{ route('rental-items.index') }}" class="btn btn-light border btn-sm"><i class="bi bi-arrow-counterclockwise"></i></a>
                @endif
            </div>
        </form>
    </div>

    <div class="card card-custom">
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0 small">
                <thead class="table-light">
                    <tr>
                        <th style="width: 45px;" class="text-center">#</th>
                        <th style="width: 100px;">Kode</th>
                        <th>Nama Alat</th>
                        <th class="text-center">Total</th>
                        <th class="text-center">Tersedia</th>
                        <th class="text-center">Disewa</th>
                        <th class="text-center">Rusak</th>
                        <th class="text-end">Tarif / Hari</th>
                        <th class="text-end">Ganti Rugi</th>
                        <th class="text-center">Status</th>
                        <th class="text-center" style="width: 100px;">Aksi</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($items as $idx => $item)
                        <tr>
                            <td class="text-center">{{ $items->firstItem() + $idx }}</td>
                            <td><span class="badge bg-light text-dark border font-monospace">{{ $item->code }}</span></td>
                            <td>
                                <div class="fw-bold text-dark">{{ $item->name }}</div>
                                @if($item->category || $item->description)
                                    <small class="text-muted">{{ $item->category }}{{ $item->category && $item->description ? ' • ' : '' }}{{ Str::limit($item->description, 45) }}</small>
                                @endif
                            </td>
                            <td class="text-center fw-semibold">{{ $item->total_qty }}</td>
                            <td class="text-center"><span class="badge bg-success-subtle text-success">{{ $item->available_qty }}</span></td>
                            <td class="text-center"><span class="badge bg-warning-subtle text-warning-emphasis">{{ $item->rented_qty }}</span></td>
                            <td class="text-center"><span class="badge bg-danger-subtle text-danger">{{ $item->damaged_qty }}</span></td>
                            <td class="text-end fw-semibold">Rp {{ number_format($item->daily_rate, 0, ',', '.') }}</td>
                            <td class="text-end text-muted">Rp {{ number_format($item->replacement_fee, 0, ',', '.') }}</td>
                            <td class="text-center">
                                @if($item->is_active)
                                    <span class="badge bg-success-subtle text-success">Aktif</span>
                                @else
                                    <span class="badge bg-secondary-subtle text-secondary">Nonaktif</span>
                                @endif
                            </td>
                            <td class="text-center">
                                <div class="btn-group btn-group-sm">
                                    <button type="button" class="btn btn-light border" title="Edit"
                                            data-url="{{ route('rental-items.update', $item->id) }}"
                                            data-code="{{ $item->code }}"
                                            data-name="{{ $item->name }}"
                                            data-category="{{ $item->category }}"
                                            data-total="{{ $item->total_qty }}"
                                            data-damaged="{{ $item->damaged_qty }}"
                                            data-rate="{{ (int) $item->daily_rate }}"
                                            data-replacement="{{ (int) $item->replacement_fee }}"
                                            data-desc="{{ $item->description }}"
                                            data-active="{{ $item->is_active ? '1' : '0' }}"
                                            onclick="openEditRentalItem(this)">
                                        <i class="bi bi-pencil-square text-primary"></i>
                                    </button>
                                    <form action="{{ route('rental-items.destroy', $item->id) }}" method="POST" onsubmit="return confirm('Hapus alat {{ $item->name }}?')">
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
                            <td colspan="11" class="text-center py-5 text-muted">Belum ada data alat grill.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if($items->hasPages())
            <div class="p-3 border-top">{{ $items->links() }}</div>
        @endif
    </div>
</div>

<!-- Modal Tambah Alat -->
<div class="modal fade" id="addRentalItemModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <form action="{{ route('rental-items.store') }}" method="POST" class="modal-content rounded-4 border-0 shadow">
            @csrf
            <div class="modal-header border-bottom">
                <h6 class="modal-title fw-bold mb-0"><i class="bi bi-plus-circle text-primary me-1"></i> Tambah Alat Grill Baru</h6>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <div class="row g-2 mb-3">
                    <div class="col-4">
                        <label class="form-label small fw-semibold">Kode <span class="text-danger">*</span></label>
                        <input type="text" name="code" class="form-control form-control-sm" value="{{ $suggestedCode }}" required>
                    </div>
                    <div class="col-8">
                        <label class="form-label small fw-semibold">Nama Alat <span class="text-danger">*</span></label>
                        <input type="text" name="name" class="form-control form-control-sm" placeholder="Contoh: Grill Pan Premium" required>
                    </div>
                </div>
                <div class="row g-2 mb-3">
                    <div class="col-6">
                        <label class="form-label small fw-semibold">Kategori</label>
                        <input type="text" name="category" class="form-control form-control-sm" placeholder="Contoh: Kompor / Pan">
                    </div>
                    <div class="col-6">
                        <label class="form-label small fw-semibold">Total Unit Dimiliki <span class="text-danger">*</span></label>
                        <input type="number" name="total_qty" class="form-control form-control-sm" min="0" value="1" required>
                    </div>
                </div>
                <div class="row g-2 mb-3">
                    <div class="col-6">
                        <label class="form-label small fw-semibold">Tarif Sewa / Hari (Rp) <span class="text-danger">*</span></label>
                        <input type="number" name="daily_rate" class="form-control form-control-sm" min="0" value="50000" required>
                    </div>
                    <div class="col-6">
                        <label class="form-label small fw-semibold">Nilai Ganti Rugi (Rp)</label>
                        <input type="number" name="replacement_fee" class="form-control form-control-sm" min="0" value="0">
                    </div>
                </div>
                <div class="mb-3">
                    <label class="form-label small fw-semibold">Keterangan</label>
                    <textarea name="description" class="form-control form-control-sm" rows="2"></textarea>
                </div>
                <div class="form-check form-switch">
                    <input class="form-check-input" type="checkbox" name="is_active" value="1" checked>
                    <label class="form-check-label small">Aktif (tersedia untuk disewa)</label>
                </div>
            </div>
            <div class="modal-footer border-top py-2">
                <button type="button" class="btn btn-sm btn-light border rounded-pill px-4" data-bs-dismiss="modal">Batal</button>
                <button type="submit" class="btn btn-sm btn-primary-custom rounded-pill px-4">Simpan Alat</button>
            </div>
        </form>
    </div>
</div>

<!-- Modal Edit Alat -->
<div class="modal fade" id="editRentalItemModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <form action="#" method="POST" id="editRentalItemForm" class="modal-content rounded-4 border-0 shadow">
            @csrf
            @method('PUT')
            <div class="modal-header border-bottom">
                <h6 class="modal-title fw-bold mb-0"><i class="bi bi-pencil-square text-primary me-1"></i> Edit Alat Grill</h6>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <div class="row g-2 mb-3">
                    <div class="col-4">
                        <label class="form-label small fw-semibold">Kode <span class="text-danger">*</span></label>
                        <input type="text" name="code" id="erCode" class="form-control form-control-sm" required>
                    </div>
                    <div class="col-8">
                        <label class="form-label small fw-semibold">Nama Alat <span class="text-danger">*</span></label>
                        <input type="text" name="name" id="erName" class="form-control form-control-sm" required>
                    </div>
                </div>
                <div class="row g-2 mb-3">
                    <div class="col-4">
                        <label class="form-label small fw-semibold">Kategori</label>
                        <input type="text" name="category" id="erCat" class="form-control form-control-sm">
                    </div>
                    <div class="col-4">
                        <label class="form-label small fw-semibold">Total Unit <span class="text-danger">*</span></label>
                        <input type="number" name="total_qty" id="erTotal" class="form-control form-control-sm" min="0" required>
                    </div>
                    <div class="col-4">
                        <label class="form-label small fw-semibold">Unit Rusak</label>
                        <input type="number" name="damaged_qty" id="erDamaged" class="form-control form-control-sm" min="0">
                    </div>
                </div>
                <div class="row g-2 mb-3">
                    <div class="col-6">
                        <label class="form-label small fw-semibold">Tarif Sewa / Hari (Rp)</label>
                        <input type="number" name="daily_rate" id="erRate" class="form-control form-control-sm" min="0" required>
                    </div>
                    <div class="col-6">
                        <label class="form-label small fw-semibold">Nilai Ganti Rugi (Rp)</label>
                        <input type="number" name="replacement_fee" id="erReplace" class="form-control form-control-sm" min="0">
                    </div>
                </div>
                <div class="mb-3">
                    <label class="form-label small fw-semibold">Keterangan</label>
                    <textarea name="description" id="erDesc" class="form-control form-control-sm" rows="2"></textarea>
                </div>
                <div class="form-check form-switch">
                    <input class="form-check-input" type="checkbox" name="is_active" id="erActive" value="1">
                    <label class="form-check-label small" for="erActive">Aktif</label>
                </div>
            </div>
            <div class="modal-footer border-top py-2">
                <button type="button" class="btn btn-sm btn-light border rounded-pill px-4" data-bs-dismiss="modal">Batal</button>
                <button type="submit" class="btn btn-sm btn-primary-custom rounded-pill px-4">Simpan Perubahan</button>
            </div>
        </form>
    </div>
</div>

@push('scripts')
<script>
function openEditRentalItem(btn) {
    document.getElementById('editRentalItemForm').action = btn.getAttribute('data-url');
    document.getElementById('erCode').value = btn.getAttribute('data-code') || '';
    document.getElementById('erName').value = btn.getAttribute('data-name') || '';
    document.getElementById('erCat').value = btn.getAttribute('data-category') || '';
    document.getElementById('erTotal').value = btn.getAttribute('data-total') || 0;
    document.getElementById('erDamaged').value = btn.getAttribute('data-damaged') || 0;
    document.getElementById('erRate').value = btn.getAttribute('data-rate') || 0;
    document.getElementById('erReplace').value = btn.getAttribute('data-replacement') || 0;
    document.getElementById('erDesc').value = btn.getAttribute('data-desc') || '';
    document.getElementById('erActive').checked = btn.getAttribute('data-active') === '1';
    bootstrap.Modal.getOrCreateInstance(document.getElementById('editRentalItemModal')).show();
}
</script>
@endpush
@endsection
