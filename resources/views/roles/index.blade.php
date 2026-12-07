@extends('layouts.app')

@section('title', 'Kelola Peran & Hak Akses (Role)')

@section('content')
<div class="container-fluid px-0">
    <div class="d-flex flex-column flex-md-row justify-content-between align-items-md-center gap-3 mb-4">
        <div>
            <h4 class="fw-bold mb-1">Manajemen Peran & Hak Akses (Role)</h4>
            <p class="text-muted small mb-0">Atur peran pengguna secara fleksibel dan tentukan fitur atau menu apa saja yang dapat diakses oleh setiap peran</p>
        </div>
        <button type="button" class="btn btn-primary-custom shadow-sm" data-bs-toggle="modal" data-bs-target="#addRoleModal">
            <i class="bi bi-shield-plus me-1"></i> Tambah Peran (Role) Baru
        </button>
    </div>

    <div class="row g-3">
        @foreach($roles as $role)
            @php
                $isSuper = $role->slug === 'super-admin';
                $assignedIds = $role->permissions->pluck('id')->toArray();
                $totalCatalogCount = $permissionsByGroup->flatten()->count();
            @endphp
            <div class="col-12">
                <div class="card card-custom p-4">
                    <div class="d-flex flex-column flex-md-row justify-content-between align-items-md-center gap-3 pb-3 border-bottom">
                        <div>
                            <div class="d-flex align-items-center gap-2 flex-wrap">
                                <h5 class="fw-bold text-dark mb-0">{{ $role->name }}</h5>
                                <span class="badge bg-light text-secondary border font-monospace">{{ $role->slug }}</span>
                                <span class="badge bg-primary-subtle text-primary rounded-pill px-3">
                                    <i class="bi bi-people-fill me-1"></i>{{ $role->users_count }} Pengguna
                                </span>
                                @if($isSuper)
                                    <span class="badge bg-danger-subtle text-danger border border-danger-subtle rounded-pill px-3">
                                        <i class="bi bi-stars me-1"></i>Akses Penuh (Sistem Utama)
                                    </span>
                                @else
                                    <span class="badge bg-success-subtle text-success border border-success-subtle rounded-pill px-3">
                                        {{ count($assignedIds) }} / {{ $totalCatalogCount }} Hak Akses Aktif
                                    </span>
                                @endif
                            </div>
                            <p class="text-muted small mb-0 mt-1">{{ $role->description ?: 'Tidak ada deskripsi peran.' }}</p>
                        </div>
                        <div class="d-flex gap-2">
                            <button type="button" class="btn btn-outline-primary btn-sm rounded-pill px-3" data-bs-toggle="modal" data-bs-target="#editRoleModal{{ $role->id }}">
                                <i class="bi bi-sliders me-1"></i> {{ $isSuper ? 'Info Role' : 'Atur Hak Akses & Edit' }}
                            </button>
                            @if(!$isSuper)
                                <form action="{{ route('roles.destroy', $role->id) }}" method="POST" onsubmit="return confirm('Apakah Anda yakin ingin menghapus peran {{ $role->name }}?')">
                                    @csrf
                                    @method('DELETE')
                                    <button type="submit" class="btn btn-outline-danger btn-sm rounded-pill px-3" {{ $role->users_count > 0 ? 'disabled title=Masih_digunakan_oleh_pengguna' : '' }}>
                                        <i class="bi bi-trash"></i>
                                    </button>
                                </form>
                            @endif
                        </div>
                    </div>

                    <!-- Ringkasan Badge Permission yang Dimiliki Role Ini -->
                    <div class="mt-3">
                        @if($isSuper)
                            <div class="small text-muted">
                                <i class="bi bi-check2-all text-success me-1"></i> Peran <strong>Super Admin</strong> otomatis memiliki izin penuh ke seluruh grup modul dan pengaturan tanpa batas.
                            </div>
                        @elseif(count($assignedIds) === 0)
                            <div class="small text-danger">
                                <i class="bi bi-exclamation-circle me-1"></i> Belum ada hak akses fitur yang dicentang untuk peran ini. Klik <strong>Atur Hak Akses & Edit</strong> untuk memilih fitur.
                            </div>
                        @else
                            <div class="row g-2">
                                @foreach($groupLabels as $groupKey => $groupMeta)
                                    @php
                                        $groupPerms = $permissionsByGroup->get($groupKey, collect());
                                        $activeInGroup = $groupPerms->whereIn('id', $assignedIds);
                                    @endphp
                                    @if($activeInGroup->isNotEmpty())
                                        <div class="col-12 col-md-6 col-xl-4">
                                            <div class="p-2 rounded-3 bg-light border h-100">
                                                <div class="small fw-bold text-dark mb-1">
                                                    <i class="bi {{ $groupMeta['icon'] }} text-primary me-1"></i> {{ $groupMeta['label'] }}
                                                </div>
                                                <div class="d-flex flex-wrap gap-1">
                                                    @foreach($activeInGroup as $ap)
                                                        <span class="badge bg-white text-dark border fw-normal" style="font-size: 0.72rem;">
                                                            <i class="bi bi-check-circle-fill text-success me-1"></i>{{ $ap->name }}
                                                        </span>
                                                    @endforeach
                                                </div>
                                            </div>
                                        </div>
                                    @endif
                                @endforeach
                            </div>
                        @endif
                    </div>
                </div>
            </div>

            <!-- Modal Edit Role & Permissions -->
            <div class="modal fade" id="editRoleModal{{ $role->id }}" tabindex="-1" aria-hidden="true">
                <div class="modal-dialog modal-lg modal-dialog-centered modal-dialog-scrollable">
                    <div class="modal-content rounded-4 border-0 shadow">
                        <form action="{{ route('roles.update', $role->id) }}" method="POST">
                            @csrf
                            @method('PUT')
                            <div class="modal-header border-0 pb-2">
                                <div>
                                    <h5 class="modal-title fw-bold">Pengaturan Peran & Hak Akses: {{ $role->name }}</h5>
                                    <small class="text-muted">Centang fitur-fitur yang boleh diakses oleh pengguna dengan peran ini</small>
                                </div>
                                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                            </div>
                            <div class="modal-body">
                                <div class="row g-3 mb-3">
                                    <div class="col-md-5">
                                        <label class="form-label small fw-semibold">Nama Peran (Role) <span class="text-danger">*</span></label>
                                        <input type="text" name="name" class="form-control" value="{{ $role->name }}" required>
                                    </div>
                                    <div class="col-md-7">
                                        <label class="form-label small fw-semibold">Deskripsi Singkat</label>
                                        <input type="text" name="description" class="form-control" value="{{ $role->description }}" placeholder="Keterangan tugas/akses peran ini...">
                                    </div>
                                </div>

                                @if($isSuper)
                                    <div class="alert alert-info border-0 small mb-0">
                                        <i class="bi bi-shield-lock-fill me-1"></i> <strong>Super Admin</strong> dikunci memiliki akses penuh ke seluruh fitur sistem demi mencegah terkuncinya akun administrator utama.
                                    </div>
                                @else
                                    <div class="d-flex justify-content-between align-items-center mb-2 pt-2 border-top">
                                        <span class="fw-bold small text-dark"><i class="bi bi-check2-square text-primary me-1"></i> Daftar Hak Akses Fitur (Permissions)</span>
                                        <div class="d-flex gap-2">
                                            <button type="button" class="btn btn-light border btn-sm py-0 px-2 small" onclick="toggleAllRolePerms('editRolePermContainer{{ $role->id }}', true)">
                                                Centang Semua
                                            </button>
                                            <button type="button" class="btn btn-light border btn-sm py-0 px-2 small" onclick="toggleAllRolePerms('editRolePermContainer{{ $role->id }}', false)">
                                                Hapus Semua Centang
                                            </button>
                                        </div>
                                    </div>

                                    <div class="row g-3" id="editRolePermContainer{{ $role->id }}">
                                        @foreach($groupLabels as $groupKey => $groupMeta)
                                            @php
                                                $groupPerms = $permissionsByGroup->get($groupKey, collect());
                                            @endphp
                                            <div class="col-12 col-md-6">
                                                <div class="p-3 rounded-3 border bg-light h-100">
                                                    <div class="fw-bold small text-primary mb-2 pb-1 border-bottom d-flex justify-content-between align-items-center">
                                                        <span><i class="bi {{ $groupMeta['icon'] }} me-1"></i> {{ $groupMeta['label'] }}</span>
                                                    </div>
                                                    @foreach($groupPerms as $perm)
                                                        <div class="form-check mb-2">
                                                            <input class="form-check-input perm-checkbox"
                                                                   type="checkbox"
                                                                   name="permissions[]"
                                                                   value="{{ $perm->id }}"
                                                                   id="perm_role_{{ $role->id }}_{{ $perm->id }}"
                                                                   {{ in_array($perm->id, $assignedIds) ? 'checked' : '' }}>
                                                            <label class="form-check-label small" for="perm_role_{{ $role->id }}_{{ $perm->id }}">
                                                                <span class="fw-semibold text-dark d-block">{{ $perm->name }}</span>
                                                                <code class="text-muted" style="font-size: 0.68rem;">{{ $perm->slug }}</code>
                                                            </label>
                                                        </div>
                                                    @endforeach
                                                </div>
                                            </div>
                                        @endforeach
                                    </div>
                                @endif
                            </div>
                            <div class="modal-footer border-0">
                                <button type="button" class="btn btn-light rounded-pill px-4" data-bs-dismiss="modal">Batal</button>
                                <button type="submit" class="btn btn-primary-custom px-4">
                                    <i class="bi bi-check2-circle me-1"></i> Simpan Perubahan Role
                                </button>
                            </div>
                        </form>
                    </div>
                </div>
            </div>
        @endforeach
    </div>
</div>

<!-- Modal Tambah Role Baru -->
<div class="modal fade" id="addRoleModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-centered modal-dialog-scrollable">
        <div class="modal-content rounded-4 border-0 shadow">
            <form action="{{ route('roles.store') }}" method="POST">
                @csrf
                <div class="modal-header border-0 pb-2">
                    <div>
                        <h5 class="modal-title fw-bold">Tambah Peran (Role) Baru</h5>
                        <small class="text-muted">Buat peran baru dan pilih fitur apa saja yang diizinkan</small>
                    </div>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <div class="row g-3 mb-3">
                        <div class="col-md-5">
                            <label class="form-label small fw-semibold">Nama Peran (Role) <span class="text-danger">*</span></label>
                            <input type="text" name="name" class="form-control" placeholder="Contoh: Supervisor / Kepala Toko" required>
                        </div>
                        <div class="col-md-7">
                            <label class="form-label small fw-semibold">Deskripsi Singkat</label>
                            <input type="text" name="description" class="form-control" placeholder="Contoh: Pengawas operasional kasir dan stok...">
                        </div>
                    </div>

                    <div class="d-flex justify-content-between align-items-center mb-2 pt-2 border-top">
                        <span class="fw-bold small text-dark"><i class="bi bi-check2-square text-primary me-1"></i> Pilih Hak Akses Fitur (Permissions)</span>
                        <div class="d-flex gap-2">
                            <button type="button" class="btn btn-light border btn-sm py-0 px-2 small" onclick="toggleAllRolePerms('addRolePermContainer', true)">
                                Centang Semua
                            </button>
                            <button type="button" class="btn btn-light border btn-sm py-0 px-2 small" onclick="toggleAllRolePerms('addRolePermContainer', false)">
                                Hapus Semua Centang
                            </button>
                        </div>
                    </div>

                    <div class="row g-3" id="addRolePermContainer">
                        @foreach($groupLabels as $groupKey => $groupMeta)
                            @php
                                $groupPerms = $permissionsByGroup->get($groupKey, collect());
                            @endphp
                            <div class="col-12 col-md-6">
                                <div class="p-3 rounded-3 border bg-light h-100">
                                    <div class="fw-bold small text-primary mb-2 pb-1 border-bottom">
                                        <i class="bi {{ $groupMeta['icon'] }} me-1"></i> {{ $groupMeta['label'] }}
                                    </div>
                                    @foreach($groupPerms as $perm)
                                        <div class="form-check mb-2">
                                            <input class="form-check-input perm-checkbox"
                                                   type="checkbox"
                                                   name="permissions[]"
                                                   value="{{ $perm->id }}"
                                                   id="perm_add_{{ $perm->id }}">
                                            <label class="form-check-label small" for="perm_add_{{ $perm->id }}">
                                                <span class="fw-semibold text-dark d-block">{{ $perm->name }}</span>
                                                <code class="text-muted" style="font-size: 0.68rem;">{{ $perm->slug }}</code>
                                            </label>
                                        </div>
                                    @endforeach
                                </div>
                            </div>
                        @endforeach
                    </div>
                </div>
                <div class="modal-footer border-0">
                    <button type="button" class="btn btn-light rounded-pill px-4" data-bs-dismiss="modal">Batal</button>
                    <button type="submit" class="btn btn-primary-custom px-4">
                        <i class="bi bi-plus-circle me-1"></i> Simpan Peran Baru
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

@push('scripts')
<script>
    function toggleAllRolePerms(containerId, checked) {
        const container = document.getElementById(containerId);
        if (!container) return;
        container.querySelectorAll('.perm-checkbox').forEach(cb => {
            cb.checked = checked;
        });
    }
</script>
@endpush
@endsection

