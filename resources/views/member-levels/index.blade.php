@extends('layouts.app')

@section('title', 'Kelola Level Member Pelanggan')

@section('content')
<div class="container-fluid px-0">
    <div class="d-flex flex-column flex-md-row justify-content-between align-items-md-center gap-3 mb-4">
        <div>
            <h4 class="fw-bold mb-1">Data Level Member Pelanggan</h4>
            <p class="text-muted small mb-0">Kelola tingkatan member, kode awalan pelanggan (contoh: REG-001, RSL-001, DPR-001), dan status harga khusus produk</p>
        </div>
        <button type="button" class="btn btn-primary-custom shadow-sm" data-bs-toggle="modal" data-bs-target="#addLevelModal">
            <i class="bi bi-plus-circle-fill me-1"></i> Tambah Level Member Baru
        </button>
    </div>

    <div class="card card-custom">
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0">
                <thead class="table-light">
                    <tr>
                        <th style="width: 55px;">#</th>
                        <th>Nama Level Member</th>
                        <th class="text-center">Kode Level (Prefix)</th>
                        <th class="text-center">Contoh Kode Pelanggan</th>
                        <th class="text-center">Harga Khusus Produk</th>
                        <th class="text-center">Jumlah Pelanggan</th>
                        <th>Keterangan</th>
                        <th class="text-center" style="width: 120px;">Aksi</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($levels as $idx => $lvl)
                        <tr>
                            <td>{{ $idx + 1 }}</td>
                            <td>
                                <div class="d-flex align-items-center gap-2">
                                    <span class="badge {{ $lvl->badge_class }} px-3 py-1 fs-6">{{ $lvl->name }}</span>
                                    @if($lvl->is_default)
                                        <span class="badge bg-light text-secondary border" style="font-size: 0.7rem;">Default</span>
                                    @endif
                                </div>
                                <small class="text-muted font-monospace" style="font-size: 0.72rem;">slug: {{ $lvl->slug }}</small>
                            </td>
                            <td class="text-center">
                                <span class="badge bg-dark text-white font-monospace px-3 py-1 fs-6">{{ $lvl->code_prefix }}</span>
                            </td>
                            <td class="text-center font-monospace text-primary fw-bold">
                                {{ $lvl->code_prefix }}-001, {{ $lvl->code_prefix }}-002
                            </td>
                            <td class="text-center">
                                @if($lvl->can_have_special_price)
                                    <span class="badge bg-success-subtle text-success border border-success-subtle px-3 py-1">
                                        <i class="bi bi-tag-fill me-1"></i>Aktif di Form Produk
                                    </span>
                                @else
                                    <span class="badge bg-light text-muted border px-3 py-1">
                                        Ikut Harga Jual Normal
                                    </span>
                                @endif
                            </td>
                            <td class="text-center">
                                <a href="{{ route('customers.index', ['member_level' => $lvl->slug]) }}"
                                   class="badge bg-primary-subtle text-primary border border-primary-subtle rounded-pill px-3 py-1 text-decoration-none d-inline-flex align-items-center gap-1"
                                   title="Klik untuk melihat daftar pelanggan dengan level {{ $lvl->name }}">
                                    {{ $lvl->customers_count }} Pelanggan <i class="bi bi-arrow-right-short"></i>
                                </a>
                            </td>
                            <td class="small text-muted">{{ $lvl->description ?: '-' }}</td>
                            <td class="text-center">
                                <div class="btn-group btn-group-sm">
                                    <button type="button" class="btn btn-light border" data-bs-toggle="modal" data-bs-target="#editLevelModal{{ $lvl->id }}" title="Edit Level">
                                        <i class="bi bi-pencil-square text-primary"></i>
                                    </button>
                                    @if(!$lvl->is_default && $lvl->slug !== 'regular')
                                        <form action="{{ route('member-levels.destroy', $lvl->id) }}" method="POST" onsubmit="return confirm('Apakah Anda yakin ingin menghapus level {{ $lvl->name }}?')">
                                            @csrf
                                            @method('DELETE')
                                            <button type="submit" class="btn btn-light border" title="Hapus Level" {{ $lvl->customers_count > 0 ? 'disabled' : '' }}>
                                                <i class="bi bi-trash text-danger"></i>
                                            </button>
                                        </form>
                                    @endif
                                </div>

                                <!-- Modal Edit Level Member -->
                                <div class="modal fade text-start" id="editLevelModal{{ $lvl->id }}" tabindex="-1" aria-hidden="true">
                                    <div class="modal-dialog modal-dialog-centered">
                                        <div class="modal-content rounded-4 border-0 shadow">
                                            <form action="{{ route('member-levels.update', $lvl->id) }}" method="POST">
                                                @csrf
                                                @method('PUT')
                                                <div class="modal-header border-0">
                                                    <h5 class="modal-title fw-bold">Edit Level Member: {{ $lvl->name }}</h5>
                                                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                                                </div>
                                                <div class="modal-body">
                                                    <div class="row g-3 mb-3">
                                                        <div class="col-7">
                                                            <label class="form-label small fw-semibold">Nama Level <span class="text-danger">*</span></label>
                                                            <input type="text" name="name" class="form-control" value="{{ $lvl->name }}" required>
                                                        </div>
                                                        <div class="col-5">
                                                            <label class="form-label small fw-semibold">Kode Level (Prefix) <span class="text-danger">*</span></label>
                                                            <input type="text" name="code_prefix" class="form-control text-uppercase font-monospace fw-bold" value="{{ $lvl->code_prefix }}" maxlength="15" required>
                                                        </div>
                                                    </div>
                                                    <div class="mb-3">
                                                        <label class="form-label small fw-semibold">Warna Badge</label>
                                                        <select name="badge_color" class="form-select">
                                                            @foreach($badgeColors as $colorKey => $colorMeta)
                                                                <option value="{{ $colorKey }}" {{ $lvl->badge_color === $colorKey ? 'selected' : '' }}>
                                                                    {{ $colorMeta['label'] }}
                                                                </option>
                                                            @endforeach
                                                        </select>
                                                    </div>
                                                    <div class="mb-3">
                                                        <label class="form-label small fw-semibold">Keterangan</label>
                                                        <input type="text" name="description" class="form-control" value="{{ $lvl->description }}" placeholder="Deskripsi singkat level...">
                                                    </div>
                                                    @if(!$lvl->is_default)
                                                        <div class="form-check form-switch">
                                                            <input class="form-check-input" type="checkbox" name="can_have_special_price" value="1" id="specialPriceEdit{{ $lvl->id }}" {{ $lvl->can_have_special_price ? 'checked' : '' }}>
                                                            <label class="form-check-label small fw-semibold" for="specialPriceEdit{{ $lvl->id }}">
                                                                Sediakan kolom Harga Khusus ({{ $lvl->name }}) pada Form Produk
                                                            </label>
                                                        </div>
                                                    @endif
                                                    <div class="alert alert-light border small text-muted mt-3 mb-0">
                                                        <i class="bi bi-info-circle text-primary me-1"></i>
                                                        Jika Kode Level diubah, seluruh kode pelanggan pada level <strong>{{ $lvl->name }}</strong> akan otomatis diperbarui mengikuti kode baru (misal: <code>{{ $lvl->code_prefix }}-001</code>).
                                                    </div>
                                                </div>
                                                <div class="modal-footer border-0">
                                                    <button type="button" class="btn btn-light rounded-pill px-4" data-bs-dismiss="modal">Batal</button>
                                                    <button type="submit" class="btn btn-primary-custom px-4">Simpan Perubahan</button>
                                                </div>
                                            </form>
                                        </div>
                                    </div>
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="8" class="text-center py-5 text-muted">Belum ada data level member.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
</div>

<!-- Modal Tambah Level Member Baru -->
<div class="modal fade" id="addLevelModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content rounded-4 border-0 shadow">
            <form action="{{ route('member-levels.store') }}" method="POST">
                @csrf
                <div class="modal-header border-0">
                    <h5 class="modal-title fw-bold">Tambah Level Member Baru</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <div class="row g-3 mb-3">
                        <div class="col-7">
                            <label class="form-label small fw-semibold">Nama Level <span class="text-danger">*</span></label>
                            <input type="text" name="name" class="form-control" placeholder="Contoh: Agen / Grosir" required>
                        </div>
                        <div class="col-5">
                            <label class="form-label small fw-semibold">Kode Level (Prefix) <span class="text-danger">*</span></label>
                            <input type="text" name="code_prefix" class="form-control text-uppercase font-monospace fw-bold" placeholder="AGN" maxlength="15" required>
                        </div>
                    </div>
                    <div class="mb-3">
                        <label class="form-label small fw-semibold">Warna Badge</label>
                        <select name="badge_color" class="form-select">
                            @foreach($badgeColors as $colorKey => $colorMeta)
                                <option value="{{ $colorKey }}" {{ $colorKey === 'success' ? 'selected' : '' }}>
                                    {{ $colorMeta['label'] }}
                                </option>
                            @endforeach
                        </select>
                    </div>
                    <div class="mb-3">
                        <label class="form-label small fw-semibold">Keterangan</label>
                        <input type="text" name="description" class="form-control" placeholder="Contoh: Mitra pembelian grosir...">
                    </div>
                    <div class="form-check form-switch">
                        <input class="form-check-input" type="checkbox" name="can_have_special_price" value="1" id="specialPriceAdd" checked>
                        <label class="form-check-label small fw-semibold" for="specialPriceAdd">
                            Sediakan kolom Harga Khusus level ini pada Form Produk (Tiered Pricing)
                        </label>
                    </div>
                </div>
                <div class="modal-footer border-0">
                    <button type="button" class="btn btn-light rounded-pill px-4" data-bs-dismiss="modal">Batal</button>
                    <button type="submit" class="btn btn-primary-custom px-4">Simpan Level Baru</button>
                </div>
            </form>
        </div>
    </div>
</div>
@endsection

