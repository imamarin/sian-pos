@extends('layouts.app')

@section('title', 'Kelola Cabang Toko')

@section('content')
<div class="container-fluid px-0">
    <div class="d-flex flex-column flex-md-row justify-content-between align-items-md-center gap-3 mb-4">
        <div>
            <h4 class="fw-bold mb-1">Manajemen Cabang Toko (Multi-Branch)</h4>
            <p class="text-muted small mb-0">Kelola daftar cabang toko, identitas struk per cabang, serta lihat ringkasan data setiap cabang</p>
        </div>
        <button type="button" class="btn btn-primary-custom shadow-sm" data-bs-toggle="modal" data-bs-target="#addBranchModal">
            <i class="bi bi-shop-window me-1"></i> Tambah Cabang Baru
        </button>
    </div>

    <div class="row g-3">
        @foreach($branches as $br)
            <div class="col-12 col-lg-6">
                <div class="card card-custom p-4 h-100 {{ $br->is_headquarters ? 'border-primary' : '' }}">
                    <div class="d-flex justify-content-between align-items-start gap-2 pb-3 border-bottom">
                        <div>
                            <div class="d-flex align-items-center gap-2 flex-wrap">
                                <span class="badge bg-dark text-white font-monospace px-2 py-1">{{ $br->code }}</span>
                                <h5 class="fw-bold text-dark mb-0">{{ $br->name }}</h5>
                                @if($br->is_headquarters)
                                    <span class="badge bg-primary-subtle text-primary border border-primary-subtle">Pusat</span>
                                @endif
                                @if($br->status)
                                    <span class="badge bg-success-subtle text-success">Aktif</span>
                                @else
                                    <span class="badge bg-secondary-subtle text-secondary">Nonaktif</span>
                                @endif
                            </div>
                            <div class="small text-muted mt-2">
                                <div><i class="bi bi-geo-alt me-1"></i>{{ $br->address ?: 'Alamat belum diisi' }}</div>
                                <div><i class="bi bi-telephone me-1"></i>{{ $br->phone ?: '-' }} @if($br->email) &bull; <i class="bi bi-envelope me-1"></i>{{ $br->email }} @endif</div>
                            </div>
                        </div>
                        <div class="btn-group btn-group-sm">
                            <button type="button" class="btn btn-light border" data-bs-toggle="modal" data-bs-target="#editBranchModal{{ $br->id }}" title="Edit Cabang">
                                <i class="bi bi-pencil-square text-primary"></i>
                            </button>
                            @if(!$br->is_headquarters)
                                <form action="{{ route('branches.destroy', $br->id) }}" method="POST" onsubmit="return confirm('Hapus / nonaktifkan cabang {{ $br->name }}?')">
                                    @csrf
                                    @method('DELETE')
                                    <button type="submit" class="btn btn-light border" title="Hapus / Nonaktifkan">
                                        <i class="bi bi-trash text-danger"></i>
                                    </button>
                                </form>
                            @endif
                        </div>
                    </div>

                    <div class="row g-2 mt-2 text-center">
                        <div class="col-4">
                            <div class="p-2 rounded-3 bg-light border">
                                <div class="fw-bold fs-5 text-dark">{{ $br->users_count }}</div>
                                <small class="text-muted">Staf Cabang</small>
                            </div>
                        </div>
                        <div class="col-4">
                            <div class="p-2 rounded-3 bg-light border">
                                <div class="fw-bold fs-5 text-primary">{{ $br->products_count }}</div>
                                <small class="text-muted">Produk</small>
                            </div>
                        </div>
                        <div class="col-4">
                            <div class="p-2 rounded-3 bg-light border">
                                <div class="fw-bold fs-5 text-success">{{ $br->sales_count }}</div>
                                <small class="text-muted">Transaksi</small>
                            </div>
                        </div>
                    </div>

                    @if($br->status)
                        <div class="mt-3 pt-2 border-top d-flex justify-content-end">
                            <form action="{{ route('branches.switch') }}" method="POST">
                                @csrf
                                <input type="hidden" name="branch_id" value="{{ $br->id }}">
                                <button type="submit" class="btn btn-outline-primary btn-sm rounded-pill px-3">
                                    <i class="bi bi-box-arrow-in-right me-1"></i> Masuk ke Cabang Ini
                                </button>
                            </form>
                        </div>
                    @endif
                </div>
            </div>

            <!-- Modal Edit Cabang -->
            <div class="modal fade" id="editBranchModal{{ $br->id }}" tabindex="-1" aria-hidden="true">
                <div class="modal-dialog modal-dialog-centered">
                    <div class="modal-content rounded-4 border-0 shadow">
                        <form action="{{ route('branches.update', $br->id) }}" method="POST">
                            @csrf
                            @method('PUT')
                            <div class="modal-header border-0">
                                <h5 class="modal-title fw-bold">Edit Cabang: {{ $br->name }}</h5>
                                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                            </div>
                            <div class="modal-body">
                                <div class="row g-2 mb-3">
                                    <div class="col-4">
                                        <label class="form-label small fw-semibold">Kode Cabang <span class="text-danger">*</span></label>
                                        <input type="text" name="code" class="form-control text-uppercase font-monospace fw-bold" value="{{ $br->code }}" required>
                                    </div>
                                    <div class="col-8">
                                        <label class="form-label small fw-semibold">Nama Cabang <span class="text-danger">*</span></label>
                                        <input type="text" name="name" class="form-control" value="{{ $br->name }}" required>
                                    </div>
                                </div>
                                <div class="row g-2 mb-3">
                                    <div class="col-6">
                                        <label class="form-label small fw-semibold">No. Telepon / WA</label>
                                        <input type="text" name="phone" class="form-control" value="{{ $br->phone }}">
                                    </div>
                                    <div class="col-6">
                                        <label class="form-label small fw-semibold">Email Cabang</label>
                                        <input type="email" name="email" class="form-control" value="{{ $br->email }}">
                                    </div>
                                </div>
                                <div class="mb-3">
                                    <label class="form-label small fw-semibold">Alamat Lengkap Cabang</label>
                                    <textarea name="address" class="form-control" rows="2">{{ $br->address }}</textarea>
                                </div>
                                <div class="mb-3">
                                    <label class="form-label small fw-semibold">Catatan Footer Struk Cabang</label>
                                    <textarea name="receipt_footer" class="form-control" rows="2">{{ $br->receipt_footer }}</textarea>
                                </div>
                                @if(!$br->is_headquarters)
                                    <div class="form-check form-switch">
                                        <input class="form-check-input" type="checkbox" name="status" value="1" id="brStatus{{ $br->id }}" {{ $br->status ? 'checked' : '' }}>
                                        <label class="form-check-label small fw-semibold" for="brStatus{{ $br->id }}">Cabang Aktif</label>
                                    </div>
                                @endif
                            </div>
                            <div class="modal-footer border-0">
                                <button type="button" class="btn btn-light rounded-pill px-4" data-bs-dismiss="modal">Batal</button>
                                <button type="submit" class="btn btn-primary-custom px-4">Simpan Perubahan</button>
                            </div>
                        </form>
                    </div>
                </div>
            </div>
        @endforeach
    </div>
</div>

<!-- Modal Tambah Cabang Baru -->
<div class="modal fade" id="addBranchModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content rounded-4 border-0 shadow">
            <form action="{{ route('branches.store') }}" method="POST">
                @csrf
                <div class="modal-header border-0">
                    <h5 class="modal-title fw-bold">Tambah Cabang Toko Baru</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <div class="row g-2 mb-3">
                        <div class="col-4">
                            <label class="form-label small fw-semibold">Kode Cabang <span class="text-danger">*</span></label>
                            <input type="text" name="code" class="form-control text-uppercase font-monospace fw-bold" value="{{ $suggestedCode }}" required>
                        </div>
                        <div class="col-8">
                            <label class="form-label small fw-semibold">Nama Cabang <span class="text-danger">*</span></label>
                            <input type="text" name="name" class="form-control" placeholder="Contoh: Cabang Ciawi" required>
                        </div>
                    </div>
                    <div class="row g-2 mb-3">
                        <div class="col-6">
                            <label class="form-label small fw-semibold">No. Telepon / WA</label>
                            <input type="text" name="phone" class="form-control" placeholder="08xxxxxxxx">
                        </div>
                        <div class="col-6">
                            <label class="form-label small fw-semibold">Email Cabang</label>
                            <input type="email" name="email" class="form-control" placeholder="cabang@toko.test">
                        </div>
                    </div>
                    <div class="mb-3">
                        <label class="form-label small fw-semibold">Alamat Lengkap Cabang</label>
                        <textarea name="address" class="form-control" rows="2" placeholder="Alamat toko cabang..."></textarea>
                    </div>
                    <div class="mb-3">
                        <label class="form-label small fw-semibold">Catatan Footer Struk Cabang</label>
                        <textarea name="receipt_footer" class="form-control" rows="2">Terima kasih atas kunjungan Anda!</textarea>
                    </div>
                </div>
                <div class="modal-footer border-0">
                    <button type="button" class="btn btn-light rounded-pill px-4" data-bs-dismiss="modal">Batal</button>
                    <button type="submit" class="btn btn-primary-custom px-4">Simpan Cabang Baru</button>
                </div>
            </form>
        </div>
    </div>
</div>
@endsection

