@extends('layouts.app')

@section('title', 'Manajemen Shift Kasir')

@section('content')
<div class="container-fluid px-0">
    <div class="d-flex flex-column flex-md-row justify-content-between align-items-md-center gap-3 mb-4">
        <div>
            <h4 class="fw-bold mb-1">Manajemen Shift & Kas Laci Kasir</h4>
            <p class="text-muted small mb-0">Kelola pembukaan modal awal kasir, rekonsiliasi kas aktual, dan closing shift</p>
        </div>
        <div class="d-flex flex-wrap gap-2">
            <a href="{{ route('cash-shifts.excel', request()->query()) }}" class="btn btn-outline-success btn-sm rounded-pill px-3 shadow-sm d-flex align-items-center gap-1">
                <i class="bi bi-file-earmark-excel"></i> Export Excel
            </a>
            @if($currentShift)
                <a href="{{ route('cash-shifts.current') }}" class="btn btn-success fw-bold rounded-pill px-4 shadow-sm d-flex align-items-center gap-2">
                    <span class="spinner-grow spinner-grow-sm" role="status"></span>
                    Kelola Shift Kasir Aktif
                </a>
            @elseif(auth()->user()->hasPermission(['shifts.manage', 'pos.access']))
                <button type="button" class="btn btn-primary-custom d-flex align-items-center gap-1 shadow-sm" data-bs-toggle="modal" data-bs-target="#openShiftModal">
                    <i class="bi bi-wallet2"></i> Buka Shift Kasir Baru
                </button>
            @endif
        </div>
    </div>

    <!-- Active Shift Status Card if Opened -->
    @if($currentShift)
        <div class="card card-custom p-4 mb-4 border-success bg-success-subtle bg-opacity-10">
            <div class="d-flex flex-column flex-md-row justify-content-between align-items-md-center gap-3">
                <div class="d-flex align-items-center gap-3">
                    <div class="rounded-circle bg-success text-white p-3 d-flex align-items-center justify-content-center" style="width: 52px; height: 52px;">
                        <i class="bi bi-unlock-fill fs-4"></i>
                    </div>
                    <div>
                        <div class="d-flex align-items-center gap-2">
                            <h5 class="fw-bold mb-0">Shift Kasir Aktif: {{ $currentShift->user?->name }}</h5>
                            <span class="badge bg-success">Sedang Berjalan</span>
                        </div>
                        <small class="text-muted">Dimulai sejak: {{ $currentShift->opened_at->format('d/m/Y H:i') }} | Modal Awal: Rp {{ number_format($currentShift->opening_cash, 0, ',', '.') }}</small>
                    </div>
                </div>
                <div class="d-flex gap-2">
                    <a href="{{ route('pos.index') }}" class="btn btn-warning fw-bold text-dark px-3 rounded-pill">
                        <i class="bi bi-calculator me-1"></i> Buka POS
                    </a>
                    <a href="{{ route('cash-shifts.current', ['shift_id' => $currentShift->id]) }}" class="btn btn-outline-danger fw-semibold px-3 rounded-pill">
                        <i class="bi bi-box-arrow-right me-1"></i> Tutup Shift (Closing)
                    </a>
                </div>
            </div>
        </div>
    @endif

    @php
        $baseFilterParams = array_filter([
            'period' => $period ?? 'this_month',
            'start_date' => ($period ?? 'this_month') === 'custom' && $start ? $start->format('Y-m-d') : request('start_date'),
            'end_date' => ($period ?? 'this_month') === 'custom' && $end ? $end->format('Y-m-d') : request('end_date'),
            'user_id' => $selectedUserId ?? null,
        ], fn ($v) => $v !== null && $v !== '');
        $activeRangeText = ($start && $end)
            ? $start->format('d/m/Y') . ' s/d ' . $end->format('d/m/Y')
            : 'Semua Waktu';
    @endphp

    <!-- Filter Periode, Range Tanggal & Kasir -->
    <div class="card card-custom p-3 mb-4">
        <form method="GET" action="{{ route('cash-shifts.index') }}" class="row g-2 align-items-end">
            @if(($filter ?? 'all') !== 'all')
                <input type="hidden" name="filter" value="{{ $filter }}">
            @endif
            <div class="col-6 col-md-2">
                <label class="form-label small text-muted mb-1">Periode</label>
                <select name="period" id="shiftPeriodSelect" class="form-select form-select-sm" onchange="if(this.value !== 'custom') this.form.submit()">
                    <option value="today" {{ ($period ?? 'this_month') === 'today' ? 'selected' : '' }}>Hari Ini</option>
                    <option value="yesterday" {{ ($period ?? 'this_month') === 'yesterday' ? 'selected' : '' }}>Kemarin</option>
                    <option value="this_week" {{ ($period ?? 'this_month') === 'this_week' ? 'selected' : '' }}>Minggu Ini</option>
                    <option value="this_month" {{ ($period ?? 'this_month') === 'this_month' ? 'selected' : '' }}>Bulan Ini</option>
                    <option value="this_year" {{ ($period ?? 'this_month') === 'this_year' ? 'selected' : '' }}>Tahun Ini</option>
                    <option value="all" {{ ($period ?? 'this_month') === 'all' ? 'selected' : '' }}>Semua Waktu</option>
                    <option value="custom" {{ ($period ?? 'this_month') === 'custom' ? 'selected' : '' }}>Kustom Tanggal</option>
                </select>
            </div>
            <div class="col-6 col-md-2">
                <label class="form-label small text-muted mb-1">Dari Tanggal</label>
                <input type="date" name="start_date" class="form-control form-control-sm" value="{{ $start ? $start->format('Y-m-d') : '' }}" onchange="document.getElementById('shiftPeriodSelect').value = 'custom'">
            </div>
            <div class="col-6 col-md-2">
                <label class="form-label small text-muted mb-1">Sampai Tanggal</label>
                <input type="date" name="end_date" class="form-control form-control-sm" value="{{ $end ? $end->format('Y-m-d') : '' }}" onchange="document.getElementById('shiftPeriodSelect').value = 'custom'">
            </div>
            @if(!empty($canFilterCashier))
                <div class="col-6 col-md-3">
                    <label class="form-label small text-muted mb-1">Petugas Kasir</label>
                    <select name="user_id" class="form-select form-select-sm">
                        <option value="">Semua Kasir</option>
                        @foreach($cashiers as $cashier)
                            <option value="{{ $cashier->id }}" {{ (int) ($selectedUserId ?? 0) === (int) $cashier->id ? 'selected' : '' }}>
                                {{ $cashier->name }}
                            </option>
                        @endforeach
                    </select>
                </div>
            @endif
            <div class="col-12 {{ !empty($canFilterCashier) ? 'col-md-3' : 'col-md-6' }} d-flex gap-1">
                <button type="submit" class="btn btn-primary-custom btn-sm flex-grow-1">
                    <i class="bi bi-funnel me-1"></i> Terapkan Filter
                </button>
                <a href="{{ route('cash-shifts.index') }}" class="btn btn-light border btn-sm" title="Reset ke Bulan Ini">
                    <i class="bi bi-arrow-counterclockwise"></i>
                </a>
            </div>
        </form>
    </div>

    <!-- Ringkasan & Filter Uang Lebih Shift -->
    @if(($overageStats['total_count'] ?? 0) > 0)
        <div class="alert {{ ($overageStats['unacknowledged_count'] ?? 0) > 0 ? 'alert-primary' : 'alert-light border' }} rounded-3 d-flex flex-column flex-md-row justify-content-between align-items-md-center gap-2 mb-4">
            <div class="small">
                <i class="bi bi-cash-coin text-primary me-1"></i>
                <strong>Informasi Uang Lebih Shift ({{ $activeRangeText }}):</strong>
                Tercatat <strong>{{ $overageStats['total_count'] }} shift</strong> dengan total kelebihan uang
                <strong class="text-primary">+Rp {{ number_format($overageStats['total_amount'], 0, ',', '.') }}</strong>.
                @if(($overageStats['unacknowledged_count'] ?? 0) > 0)
                    <span class="badge bg-primary ms-1">
                        {{ $overageStats['unacknowledged_count'] }} belum diketahui (+Rp {{ number_format($overageStats['unacknowledged_amount'], 0, ',', '.') }})
                    </span>
                @else
                    <span class="badge bg-success-subtle text-success border border-success-subtle ms-1">Semua sudah diketahui</span>
                @endif
            </div>
            <div class="d-flex flex-wrap gap-1 flex-shrink-0">
                <a href="{{ route('cash-shifts.index', array_merge($baseFilterParams, ['filter' => 'unacknowledged'])) }}" class="btn btn-sm {{ ($filter ?? 'all') === 'unacknowledged' ? 'btn-primary' : 'btn-outline-primary' }} rounded-pill px-3">
                    Belum Diketahui ({{ $overageStats['unacknowledged_count'] }})
                </a>
                <a href="{{ route('cash-shifts.index', array_merge($baseFilterParams, ['filter' => 'overage'])) }}" class="btn btn-sm {{ ($filter ?? 'all') === 'overage' ? 'btn-primary' : 'btn-outline-secondary' }} rounded-pill px-3">
                    Semua Uang Lebih ({{ $overageStats['total_count'] }})
                </a>
            </div>
        </div>
    @endif

    <!-- Filter Pills -->
    <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-3">
        <div class="d-flex flex-wrap align-items-center gap-2">
            <a href="{{ route('cash-shifts.index', $baseFilterParams) }}" class="btn btn-sm rounded-pill px-3 {{ ($filter ?? 'all') === 'all' ? 'btn-primary-custom' : 'btn-light border text-dark' }}">
                Semua Shift
            </a>
            <a href="{{ route('cash-shifts.index', array_merge($baseFilterParams, ['filter' => 'overage'])) }}" class="btn btn-sm rounded-pill px-3 {{ ($filter ?? 'all') === 'overage' ? 'btn-primary' : 'btn-light border text-primary' }}">
                <i class="bi bi-plus-circle me-1"></i> Ada Uang Lebih (+)
            </a>
            <a href="{{ route('cash-shifts.index', array_merge($baseFilterParams, ['filter' => 'unacknowledged'])) }}" class="btn btn-sm rounded-pill px-3 {{ ($filter ?? 'all') === 'unacknowledged' ? 'btn-warning text-dark fw-semibold' : 'btn-light border text-dark' }}">
                <i class="bi bi-bell me-1"></i> Uang Lebih Belum Diketahui
                @if(($overageStats['unacknowledged_count'] ?? 0) > 0)
                    <span class="badge bg-danger rounded-pill ms-1">{{ $overageStats['unacknowledged_count'] }}</span>
                @endif
            </a>
            <a href="{{ route('cash-shifts.index', array_merge($baseFilterParams, ['filter' => 'shortage'])) }}" class="btn btn-sm rounded-pill px-3 {{ ($filter ?? 'all') === 'shortage' ? 'btn-danger' : 'btn-light border text-danger' }}">
                <i class="bi bi-dash-circle me-1"></i> Ada Uang Kurang (-)
            </a>
        </div>
        <span class="small text-muted">Rentang aktif: <strong>{{ $activeRangeText }}</strong></span>
    </div>

    <!-- Shift History Table -->
    <div class="card card-custom">
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0">
                <thead class="table-light">
                    <tr>
                        <th style="width: 50px;">#</th>
                        <th>Petugas Kasir</th>
                        <th>Waktu Buka</th>
                        <th>Waktu Tutup</th>
                        <th class="text-end">Modal Awal</th>
                        <th class="text-end">Saldo Sistem</th>
                        <th class="text-end">Fisik Nyata</th>
                        <th class="text-center">Selisih Kas</th>
                        <th class="text-center">Status</th>
                        <th class="text-center" style="width: 100px;">Aksi</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($shifts as $index => $shift)
                        <tr>
                            <td>{{ $shifts->firstItem() + $index }}</td>
                            <td class="fw-bold text-dark">{{ $shift->user?->name ?? 'Kasir' }}</td>
                            <td>{{ $shift->opened_at->format('d/m/Y H:i') }}</td>
                            <td>{{ $shift->closed_at ? $shift->closed_at->format('d/m/Y H:i') : '-' }}</td>
                            <td class="text-end text-muted">Rp {{ number_format($shift->opening_cash, 0, ',', '.') }}</td>
                            <td class="text-end fw-semibold">
                                {{ $shift->closing_cash_system !== null ? 'Rp ' . number_format($shift->closing_cash_system, 0, ',', '.') : '-' }}
                            </td>
                            <td class="text-end fw-bold text-dark">
                                {{ $shift->closing_cash_actual !== null ? 'Rp ' . number_format($shift->closing_cash_actual, 0, ',', '.') : '-' }}
                            </td>
                            <td class="text-center">
                                @if($shift->difference === null)
                                    <span class="text-muted">-</span>
                                @elseif($shift->difference == 0)
                                    <span class="badge bg-success-subtle text-success">Cocok (Rp 0)</span>
                                @elseif($shift->difference > 0)
                                    <span class="badge bg-primary-subtle text-primary border border-primary-subtle">+Rp {{ number_format($shift->difference, 0, ',', '.') }}</span>
                                    @if($shift->overage_reason || $shift->overage_notes)
                                        <div class="text-muted text-truncate mx-auto mt-1" style="font-size: 0.7rem; max-width: 170px;" title="{{ trim(($shift->overage_reason ?? '') . ($shift->overage_notes ? ' - ' . $shift->overage_notes : ''), ' -') }}">
                                            {{ $shift->overage_reason ?: $shift->overage_notes }}
                                        </div>
                                    @endif
                                    <div class="mt-1">
                                        @if($shift->isOverageAcknowledged())
                                            <span class="badge bg-success-subtle text-success" style="font-size: 0.65rem;" title="Diketahui oleh {{ $shift->overageAcknowledgedBy?->name }} pada {{ $shift->overage_acknowledged_at?->format('d/m/Y H:i') }}">
                                                <i class="bi bi-check2-all"></i> Sudah Diketahui
                                            </span>
                                        @else
                                            <span class="badge bg-warning-subtle text-warning-emphasis border border-warning-subtle" style="font-size: 0.65rem;">
                                                <i class="bi bi-bell-fill"></i> Belum Diketahui
                                            </span>
                                        @endif
                                    </div>
                                @else
                                    <span class="badge bg-danger-subtle text-danger">-Rp {{ number_format(abs($shift->difference), 0, ',', '.') }}</span>
                                @endif
                            </td>
                            <td class="text-center">
                                @if($shift->status === 'open')
                                    <span class="badge bg-success px-3 py-1 rounded-pill">Aktif</span>
                                @else
                                    <span class="badge bg-secondary px-3 py-1 rounded-pill">Closed</span>
                                @endif
                            </td>
                            <td class="text-center">
                                <div class="d-flex justify-content-center gap-1">
                                    @if($shift->status === 'open')
                                        <a href="{{ route('cash-shifts.current', ['shift_id' => $shift->id]) }}" class="btn btn-sm btn-outline-danger" title="Tutup Shift (Closing)">
                                            <i class="bi bi-box-arrow-right"></i>
                                        </a>
                                    @endif
                                    <a href="{{ route('cash-shifts.show', $shift->id) }}" class="btn btn-sm btn-light border" title="Lihat Rekonsiliasi">
                                        <i class="bi bi-eye text-primary"></i>
                                    </a>
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="10" class="text-center py-5 text-muted">Belum ada riwayat shift kasir.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if($shifts->hasPages())
            <div class="p-3 border-top">
                {{ $shifts->links() }}
            </div>
        @endif
    </div>
</div>

<!-- Modal Buka Shift Kasir Baru -->
<div class="modal fade" id="openShiftModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content rounded-4 border-0 shadow">
            <form action="{{ route('cash-shifts.open') }}" method="POST">
                @csrf
                <div class="modal-header border-0 pb-0">
                    <h5 class="modal-title fw-bold"><i class="bi bi-wallet2 text-primary me-2"></i> Buka Sesi Shift Kasir</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <p class="text-muted small">Silakan masukkan nominal uang modal awal kasir yang ada di dalam laci uang fisik saat mulai bertugas.</p>
                    <div class="mb-3">
                        <label class="form-label small fw-semibold">Saldo Kas Modal Awal (Rp) <span class="text-danger">*</span></label>
                        <div class="input-group input-group-lg">
                            <span class="input-group-text bg-light text-muted">Rp</span>
                            <input type="text" inputmode="numeric" name="opening_cash" class="form-control fw-bold input-rupiah" placeholder="Contoh: 200.000" value="200000" required autofocus>
                        </div>
                        <small class="text-muted" style="font-size: 0.75rem;">Uang kembalian pecahan receh di awal shift</small>
                    </div>
                    <div class="mb-3">
                        <label class="form-label small fw-semibold">Catatan / Keterangan Shift</label>
                        <input type="text" name="notes" class="form-control" placeholder="Shift Pagi / Shift Sore...">
                    </div>
                </div>
                <div class="modal-footer border-0 pt-0">
                    <button type="button" class="btn btn-light rounded-pill px-4" data-bs-dismiss="modal">Batal</button>
                    <button type="submit" class="btn btn-primary-custom px-4">
                        <i class="bi bi-unlock-fill me-1"></i> Buka Shift & Mulai POS
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>
@endsection
