@extends('layouts.app')

@section('title', 'Log Aktivitas Pengguna (Audit Trail)')

@section('content')
<div class="container-fluid px-0">
    <!-- Header -->
    <div class="d-flex flex-column flex-md-row justify-content-between align-items-md-center gap-3 mb-4">
        <div>
            <h4 class="fw-bold mb-1">Log Aktivitas Pengguna (Audit Trail)</h4>
            <p class="text-muted small mb-0">Rekam jejak seluruh aktivitas operasional, perubahan harga/produk, transaksi kasir, dan akses sistem (WIB)</p>
        </div>
        <div class="d-flex flex-wrap gap-2">
            <a href="{{ route('activity-logs.excel', request()->all()) }}" class="btn btn-outline-success btn-sm rounded-pill px-3 shadow-sm d-flex align-items-center gap-1">
                <i class="bi bi-file-earmark-excel"></i> Export Excel (.xlsx)
            </a>
            <button type="button" class="btn btn-outline-danger btn-sm rounded-pill px-3 shadow-sm d-flex align-items-center gap-1" data-bs-toggle="modal" data-bs-target="#clearLogsModal">
                <i class="bi bi-trash3"></i> Bersihkan Log
            </button>
        </div>
    </div>

    <!-- KPI Cards -->
    <div class="row g-3 mb-4">
        <div class="col-6 col-xl-3">
            <div class="card card-custom p-3">
                <small class="text-muted">Total Rekaman Log</small>
                <div class="fw-bold fs-4 text-dark">{{ number_format($summary['total_logs'], 0, ',', '.') }}</div>
            </div>
        </div>
        <div class="col-6 col-xl-3">
            <div class="card card-custom p-3">
                <small class="text-muted">Aktivitas Hari Ini</small>
                <div class="fw-bold fs-4 text-primary">{{ number_format($summary['today_logs'], 0, ',', '.') }}</div>
            </div>
        </div>
        <div class="col-6 col-xl-3">
            <div class="card card-custom p-3">
                <small class="text-muted">Aktivitas Login Hari Ini</small>
                <div class="fw-bold fs-4 text-info-emphasis">{{ number_format($summary['security_logs'], 0, ',', '.') }}</div>
            </div>
        </div>
        <div class="col-6 col-xl-3">
            <div class="card card-custom p-3">
                <small class="text-muted">Sesuai Filter Aktif</small>
                <div class="fw-bold fs-4 text-success">{{ number_format($summary['filtered_logs'], 0, ',', '.') }}</div>
            </div>
        </div>
    </div>

    <!-- Filter Bar -->
    <div class="card card-custom p-3 mb-4">
        <form method="GET" action="{{ route('activity-logs.index') }}" class="row g-2 align-items-end">
            <div class="col-6 col-md-2">
                <label class="form-label small text-muted mb-1">Dari Tanggal</label>
                <input type="date" name="start_date" class="form-control form-control-sm" value="{{ request('start_date') }}">
            </div>
            <div class="col-6 col-md-2">
                <label class="form-label small text-muted mb-1">Sampai Tanggal</label>
                <input type="date" name="end_date" class="form-control form-control-sm" value="{{ request('end_date') }}">
            </div>
            <div class="col-6 col-md-2">
                <label class="form-label small text-muted mb-1">Pengguna</label>
                <select name="user_id" class="form-select form-select-sm">
                    <option value="">Semua Pengguna</option>
                    @foreach($users as $usr)
                        <option value="{{ $usr->id }}" {{ (string) request('user_id') === (string) $usr->id ? 'selected' : '' }}>
                            {{ $usr->name }} ({{ $usr->username }})
                        </option>
                    @endforeach
                </select>
            </div>
            <div class="col-6 col-md-2">
                <label class="form-label small text-muted mb-1">Modul</label>
                <select name="module" class="form-select form-select-sm">
                    <option value="">Semua Modul</option>
                    @foreach($moduleLabels as $modKey => $modName)
                        <option value="{{ $modKey }}" {{ request('module') === $modKey ? 'selected' : '' }}>{{ $modName }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-6 col-md-2">
                <label class="form-label small text-muted mb-1">Aksi</label>
                <select name="action" class="form-select form-select-sm">
                    <option value="">Semua Aksi</option>
                    @foreach($actionLabels as $actKey => $actName)
                        <option value="{{ $actKey }}" {{ request('action') === $actKey ? 'selected' : '' }}>{{ $actName }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-6 col-md-2">
                <label class="form-label small text-muted mb-1">Kata Kunci / IP</label>
                <input type="text" name="search" class="form-control form-control-sm" value="{{ request('search') }}" placeholder="Cari keterangan...">
            </div>
            <div class="col-12 d-flex justify-content-end gap-2 mt-2">
                @if(request()->hasAny(['start_date', 'end_date', 'user_id', 'module', 'action', 'search']))
                    <a href="{{ route('activity-logs.index') }}" class="btn btn-light border btn-sm rounded-pill px-3">
                        <i class="bi bi-arrow-counterclockwise me-1"></i> Reset Filter
                    </a>
                @endif
                <button type="submit" class="btn btn-primary-custom btn-sm rounded-pill px-4">
                    <i class="bi bi-funnel-fill me-1"></i> Terapkan Filter
                </button>
            </div>
        </form>
    </div>

    <!-- Tabel Log Aktivitas -->
    <div class="card card-custom">
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0 small">
                <thead class="table-light">
                    <tr>
                        <th style="width: 145px;">Waktu (WIB)</th>
                        <th style="width: 160px;">Pengguna</th>
                        <th style="width: 150px;">Modul</th>
                        <th class="text-center" style="width: 120px;">Aksi</th>
                        <th>Keterangan Aktivitas</th>
                        <th style="width: 115px;">IP Address</th>
                        <th class="text-center" style="width: 90px;">Detail</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($logs as $log)
                        @php
                            $modalPayload = [
                                'time' => $log->created_at?->format('d/m/Y H:i:s') . ' WIB',
                                'user' => $log->user?->name ?? ($log->user_name ?: 'Sistem'),
                                'branch' => $log->branch?->name ?? 'Lintas Cabang',
                                'module' => $log->module_label,
                                'action' => $log->action_label,
                                'description' => $log->description,
                                'ip' => $log->ip_address ?? '-',
                                'ua' => $log->user_agent ?? '-',
                                'subject_url' => $log->subject_url,
                                'old_values' => $log->old_values ?? [],
                                'new_values' => $log->new_values ?? [],
                            ];
                        @endphp
                        <tr>
                            <td class="text-nowrap">
                                <div class="fw-semibold text-dark">{{ $log->created_at?->format('d/m/Y') }}</div>
                                <small class="text-muted font-monospace">{{ $log->created_at?->format('H:i:s') }} WIB</small>
                            </td>
                            <td>
                                <div class="fw-semibold text-dark">{{ $log->user?->name ?? ($log->user_name ?: 'Sistem') }}</div>
                                @if($log->branch)
                                    <span class="badge bg-light text-secondary border" style="font-size: 0.65rem;">{{ $log->branch->name }}</span>
                                @else
                                    <span class="text-muted" style="font-size: 0.7rem;">Lintas Cabang</span>
                                @endif
                            </td>
                            <td>
                                <span class="badge bg-light text-dark border">{{ $log->module_label }}</span>
                            </td>
                            <td class="text-center">
                                <span class="badge {{ $log->action_badge_class }} rounded-pill px-2 py-1">
                                    {{ $log->action_label }}
                                </span>
                            </td>
                            <td>
                                <div class="text-dark">{{ $log->description }}</div>
                                @if($log->has_changes)
                                    <span class="badge bg-primary-subtle text-primary border border-primary-subtle mt-1" style="font-size: 0.65rem;">
                                        <i class="bi bi-sliders me-1"></i> Ada rincian perubahan
                                    </span>
                                @endif
                            </td>
                            <td class="font-monospace text-muted" style="font-size: 0.75rem;">
                                {{ $log->ip_address ?? '-' }}
                            </td>
                            <td class="text-center">
                                <div class="d-inline-flex gap-1">
                                    <button type="button"
                                            class="btn btn-sm btn-light border py-0 px-2"
                                            title="Lihat Detail Perubahan"
                                            data-log="{{ json_encode($modalPayload, JSON_UNESCAPED_UNICODE) }}"
                                            onclick="openLogDetailModal(this)">
                                        <i class="bi bi-eye text-primary"></i>
                                    </button>
                                    @if($log->subject_url)
                                        <a href="{{ $log->subject_url }}" class="btn btn-sm btn-light border py-0 px-2" title="Buka Data Terkait">
                                            <i class="bi bi-box-arrow-up-right text-secondary"></i>
                                        </a>
                                    @endif
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="7" class="text-center py-5 text-muted">
                                <i class="bi bi-journal-x fs-1 d-block mb-2 text-secondary"></i>
                                Belum ada catatan log aktivitas yang sesuai dengan filter.
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if($logs->hasPages())
            <div class="p-3 border-top">
                {{ $logs->links() }}
            </div>
        @endif
    </div>
</div>

<!-- Modal: Detail Aktivitas & Perbandingan Sebelum vs Sesudah -->
<div class="modal fade" id="logDetailModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-lg">
        <div class="modal-content border-0 shadow">
            <div class="modal-header border-bottom">
                <h6 class="modal-title fw-bold"><i class="bi bi-journal-text text-primary me-1"></i> Detail Log Aktivitas</h6>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
            </div>
            <div class="modal-body">
                <div class="row g-2 small mb-3 bg-light p-3 rounded-3 border">
                    <div class="col-6 col-md-4">
                        <span class="text-muted d-block">Waktu</span>
                        <strong id="detTime">-</strong>
                    </div>
                    <div class="col-6 col-md-4">
                        <span class="text-muted d-block">Pengguna</span>
                        <strong id="detUser">-</strong>
                    </div>
                    <div class="col-6 col-md-4">
                        <span class="text-muted d-block">Cabang</span>
                        <strong id="detBranch">-</strong>
                    </div>
                    <div class="col-6 col-md-4">
                        <span class="text-muted d-block">Modul / Aksi</span>
                        <strong id="detModuleAction">-</strong>
                    </div>
                    <div class="col-12 col-md-8">
                        <span class="text-muted d-block">IP Address & Perangkat</span>
                        <span class="font-monospace" id="detIp">-</span>
                        <div class="text-muted text-truncate" id="detUa" style="font-size: 0.72rem;"></div>
                    </div>
                </div>

                <div class="mb-3">
                    <div class="small text-muted mb-1">Keterangan Aktivitas</div>
                    <div class="fw-semibold text-dark p-2 bg-white border rounded-3" id="detDescription">-</div>
                </div>

                <div id="detChangesSection" class="d-none">
                    <div class="small fw-bold text-primary mb-2"><i class="bi bi-arrow-left-right me-1"></i> Rincian Perubahan Data (Sebelum vs Sesudah)</div>
                    <div class="table-responsive">
                        <table class="table table-sm table-bordered small mb-0">
                            <thead class="table-light">
                                <tr>
                                    <th style="width: 28%;">Kolom / Field</th>
                                    <th style="width: 36%;" class="text-danger">Sebelum</th>
                                    <th style="width: 36%;" class="text-success">Sesudah</th>
                                </tr>
                            </thead>
                            <tbody id="detChangesBody"></tbody>
                        </table>
                    </div>
                </div>
            </div>
            <div class="modal-footer border-top py-2">
                <a href="#" id="detSubjectLink" class="btn btn-sm btn-outline-primary rounded-pill px-3 d-none">
                    <i class="bi bi-box-arrow-up-right me-1"></i> Buka Data Terkait
                </a>
                <button type="button" class="btn btn-sm btn-secondary rounded-pill px-3" data-bs-dismiss="modal">Tutup</button>
            </div>
        </div>
    </div>
</div>

<!-- Modal: Bersihkan Log Aktivitas -->
<div class="modal fade" id="clearLogsModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-sm">
        <form action="{{ route('activity-logs.clear') }}" method="POST" class="modal-content border-0 shadow" onsubmit="return confirm('Yakin ingin menghapus catatan log aktivitas sesuai rentang yang dipilih? Tindakan ini tidak dapat dibatalkan.')">
            @csrf
            @method('DELETE')
            <div class="modal-header border-bottom">
                <h6 class="modal-title fw-bold text-danger"><i class="bi bi-trash3-fill me-1"></i> Bersihkan Log Aktivitas</h6>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
            </div>
            <div class="modal-body">
                <label class="form-label small fw-semibold">Pilih Log yang Ingin Dibersihkan</label>
                <select name="retention" class="form-select form-select-sm mb-2" required>
                    <option value="90" selected>Lebih lama dari 90 hari (3 Bulan)</option>
                    <option value="30">Lebih lama dari 30 hari (1 Bulan)</option>
                    <option value="180">Lebih lama dari 180 hari (6 Bulan)</option>
                    <option value="365">Lebih lama dari 365 hari (1 Tahun)</option>
                    <option value="all">Bersihkan SEMUA Log</option>
                </select>
                <div class="alert alert-warning small py-2 px-3 mb-0">
                    <i class="bi bi-info-circle me-1"></i>
                    Aksi pembersihan ini tetap akan tercatat sebagai 1 entri log audit baru.
                </div>
            </div>
            <div class="modal-footer border-top py-2">
                <button type="button" class="btn btn-sm btn-light rounded-pill px-3" data-bs-dismiss="modal">Batal</button>
                <button type="submit" class="btn btn-sm btn-danger rounded-pill px-3">
                    <i class="bi bi-trash3 me-1"></i> Hapus Log
                </button>
            </div>
        </form>
    </div>
</div>

@push('scripts')
<script>
    function escapeLogHtml(val) {
        if (val === null || val === undefined || val === '') return '-';
        const str = typeof val === 'object' ? JSON.stringify(val) : String(val);
        const div = document.createElement('div');
        div.textContent = str;
        return div.innerHTML;
    }

    function openLogDetailModal(btn) {
        const raw = btn.getAttribute('data-log');
        if (!raw) return;
        const data = JSON.parse(raw);

        document.getElementById('detTime').textContent = data.time || '-';
        document.getElementById('detUser').textContent = data.user || '-';
        document.getElementById('detBranch').textContent = data.branch || '-';
        document.getElementById('detModuleAction').textContent = `${data.module || '-'} / ${data.action || '-'}`;
        document.getElementById('detIp').textContent = data.ip || '-';
        document.getElementById('detUa').textContent = data.ua || '';
        document.getElementById('detUa').title = data.ua || '';
        document.getElementById('detDescription').textContent = data.description || '-';

        const linkEl = document.getElementById('detSubjectLink');
        if (data.subject_url) {
            linkEl.href = data.subject_url;
            linkEl.classList.remove('d-none');
        } else {
            linkEl.classList.add('d-none');
        }

        const oldVals = data.old_values || {};
        const newVals = data.new_values || {};
        const keys = Array.from(new Set([...Object.keys(oldVals), ...Object.keys(newVals)]));

        const changesSec = document.getElementById('detChangesSection');
        const tbody = document.getElementById('detChangesBody');

        if (keys.length > 0) {
            tbody.innerHTML = keys.map(k => {
                const ov = Object.prototype.hasOwnProperty.call(oldVals, k) ? escapeLogHtml(oldVals[k]) : '<span class="text-muted">-</span>';
                const nv = Object.prototype.hasOwnProperty.call(newVals, k) ? escapeLogHtml(newVals[k]) : '<span class="text-muted">-</span>';
                return `
                    <tr>
                        <td class="fw-semibold font-monospace">${escapeLogHtml(k)}</td>
                        <td class="text-danger bg-danger-subtle bg-opacity-10 text-break">${ov}</td>
                        <td class="text-success bg-success-subtle bg-opacity-10 text-break">${nv}</td>
                    </tr>
                `;
            }).join('');
            changesSec.classList.remove('d-none');
        } else {
            tbody.innerHTML = '';
            changesSec.classList.add('d-none');
        }

        bootstrap.Modal.getOrCreateInstance(document.getElementById('logDetailModal')).show();
    }
</script>
@endpush
@endsection

