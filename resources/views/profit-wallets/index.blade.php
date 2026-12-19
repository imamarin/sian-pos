@extends('layouts.app')

@section('title', 'Dompet Alokasi Laba Kotor')

@section('content')
@php
    $activeWalletKey = request('allocation_key');
    $walletsJsPayload = [];
    foreach ($wallets as $w) {
        $walletsJsPayload[$w->key] = [
            'key' => $w->key,
            'label' => $w->label,
            'name' => $w->name,
            'percentage' => (float) $w->percentage,
            'allocated' => (float) $w->allocated,
            'spent' => (float) $w->spent,
            'balance' => (float) $w->balance,
            'is_active_config' => (bool) $w->is_active_config,
        ];
    }
@endphp

<div class="container-fluid px-0">
    <!-- Header Toolbar -->
    <div class="d-flex flex-column flex-md-row justify-content-between align-items-md-center gap-3 mb-4 d-print-none">
        <div>
            <h4 class="fw-bold mb-1"><i class="bi bi-wallet2 text-primary me-2"></i>Dompet Alokasi Laba Kotor</h4>
            <p class="text-muted small mb-0">
                Pantau saldo berjalan otomatis dari Laba Kotor untuk setiap pos alokasi dan catat pengeluaran langsung dari dompet terkait (terpisah dari Laba Rugi &amp; Kas Laci)
            </p>
        </div>
        <div class="d-flex flex-wrap gap-2">
            @if($canManage)
                <button type="button" class="btn btn-primary-custom btn-sm rounded-pill px-3 shadow-sm d-flex align-items-center gap-1" onclick="openCreateExpenseModal()">
                    <i class="bi bi-plus-circle-fill"></i> Catat Pengeluaran Dompet
                </button>
            @endif
            <a href="{{ route('profit-wallets.excel', request()->query()) }}" class="btn btn-outline-success btn-sm rounded-pill px-3 shadow-sm d-flex align-items-center gap-1">
                <i class="bi bi-file-earmark-excel"></i> Export Excel
            </a>
            <a href="{{ route('reports.profit-allocation') }}" class="btn btn-outline-secondary btn-sm rounded-pill px-3 d-flex align-items-center gap-1">
                <i class="bi bi-pie-chart"></i> Laporan Alokasi Laba
            </a>
            @if(auth()->user()->hasPermission('settings.manage'))
                <a href="{{ route('settings.index') }}#profit-allocation-settings" class="btn btn-light border btn-sm rounded-pill px-3 d-flex align-items-center gap-1">
                    <i class="bi bi-sliders"></i> Atur % Pos
                </a>
            @endif
        </div>
    </div>

    @if(!$canManage)
        <div class="alert alert-info border-0 rounded-3 small d-flex align-items-center gap-2 mb-4 d-print-none">
            <i class="bi bi-shield-lock-fill fs-5"></i>
            <div>Anda sedang dalam mode <strong>Lihat Saja</strong>. Pencatatan, perubahan, dan penghapusan pengeluaran dompet alokasi hanya dapat dilakukan oleh <strong>Owner</strong> atau <strong>Super Admin</strong>.</div>
        </div>
    @endif

    @if($errors->any())
        <div class="alert alert-danger border-0 rounded-3 shadow-xs mb-4 d-print-none">
            <div class="fw-bold small mb-1"><i class="bi bi-exclamation-triangle-fill me-1"></i> Gagal memproses input:</div>
            <ul class="mb-0 small ps-3">
                @foreach($errors->all() as $err)
                    <li>{{ $err }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    <!-- Global Summary KPI Cards -->
    <div class="row g-3 mb-4">
        <div class="col-12 col-md-4">
            <div class="card card-custom p-3 bg-white h-100 border-start border-4 border-primary">
                <small class="text-muted d-block">Total Dana Masuk Dompet (Laba Kotor Live)</small>
                <h4 class="fw-bold text-primary mb-0">Rp {{ number_format($summary['total_allocated'], 0, ',', '.') }}</h4>
                <small class="text-muted" style="font-size: 0.72rem;">
                    Akumulasi Laba Kotor berjalan: Rp {{ number_format($summary['gross_profit'], 0, ',', '.') }}
                </small>
            </div>
        </div>
        <div class="col-12 col-md-4">
            <div class="card card-custom p-3 bg-white h-100 border-start border-4 border-danger">
                <small class="text-muted d-block">Total Pengeluaran Dompet</small>
                <h4 class="fw-bold text-danger mb-0">Rp {{ number_format($summary['total_spent'], 0, ',', '.') }}</h4>
                <small class="text-muted" style="font-size: 0.72rem;">
                    {{ number_format($summary['total_expense_count'], 0, ',', '.') }} transaksi pengeluaran tercatat (terpisah dari Laba Rugi)
                </small>
            </div>
        </div>
        <div class="col-12 col-md-4">
            <div class="card card-custom p-3 bg-white h-100 border-start border-4 border-success">
                <small class="text-muted d-block">Total Sisa Saldo Seluruh Dompet</small>
                <h4 class="fw-bold {{ $summary['total_balance'] > 0 ? 'text-success' : ($summary['total_balance'] < 0 ? 'text-danger' : 'text-secondary') }} mb-0">
                    Rp {{ number_format($summary['total_balance'], 0, ',', '.') }}
                </h4>
                <small class="text-muted" style="font-size: 0.72rem;">
                    Dana tersedia siap digunakan sesuai masing-masing pos alokasi
                </small>
            </div>
        </div>
    </div>

    <!-- Grid Kartu Saldo Dompet per Pos Alokasi -->
    <div class="d-flex justify-content-between align-items-center mb-2">
        <h6 class="fw-bold mb-0"><i class="bi bi-grid-3x3-gap-fill text-primary me-1"></i> Saldo Dompet per Pos Alokasi ({{ $wallets->count() }} Pos)</h6>
        @if($activeWalletKey)
            <a href="{{ route('profit-wallets.index') }}" class="btn btn-outline-secondary btn-sm rounded-pill px-3 py-0">
                <i class="bi bi-x-circle me-1"></i> Tampilkan Semua Pos
            </a>
        @endif
    </div>

    <div class="row g-3 mb-4">
        @foreach($wallets as $w)
            @php
                $isSelected = $activeWalletKey === $w->key;
                $barClass = $w->used_percentage >= 90 ? 'bg-danger' : ($w->used_percentage >= 70 ? 'bg-warning' : 'bg-success');
                $pctLabel = rtrim(rtrim(number_format($w->percentage, 2, ',', '.'), '0'), ',');
            @endphp
            <div class="col-12 col-sm-6 col-xl-4">
                <div class="card card-custom p-3 h-100 {{ $isSelected ? 'border-primary shadow-sm bg-primary bg-opacity-10' : 'bg-white' }}">
                    <div class="d-flex justify-content-between align-items-start gap-2 mb-2">
                        <div>
                            <div class="fw-bold text-dark">{{ $w->label }}</div>
                            @if(!$w->is_active_config)
                                <span class="badge bg-secondary-subtle text-secondary" style="font-size: 0.68rem;">Pos Historis</span>
                            @endif
                        </div>
                        <span class="badge bg-primary-subtle text-primary border border-primary-subtle rounded-pill px-2 py-1">
                            {{ $pctLabel }}%
                        </span>
                    </div>

                    <div class="mb-2">
                        <small class="text-muted d-block" style="font-size: 0.72rem;">Sisa Saldo Dompet</small>
                        <h4 class="fw-bold mb-0 {{ $w->balance > 0 ? 'text-success' : ($w->balance < 0 ? 'text-danger' : 'text-secondary') }}">
                            Rp {{ number_format($w->balance, 0, ',', '.') }}
                        </h4>
                    </div>

                    <div class="progress mb-2" style="height: 6px;">
                        <div class="progress-bar {{ $barClass }}" role="progressbar" style="width: {{ min(100, max(0, $w->used_percentage)) }}%;"></div>
                    </div>

                    <div class="d-flex justify-content-between text-muted mb-3" style="font-size: 0.73rem;">
                        <span>Masuk: <strong class="text-dark">Rp {{ number_format($w->allocated, 0, ',', '.') }}</strong></span>
                        <span>Keluar: <strong class="text-danger">Rp {{ number_format($w->spent, 0, ',', '.') }}</strong></span>
                    </div>

                    <div class="mt-auto d-flex gap-2">
                        @if($canManage && $w->is_active_config)
                            <button
                                type="button"
                                class="btn {{ $w->balance > 0 ? 'btn-primary-custom' : 'btn-light border text-muted' }} btn-sm flex-grow-1 rounded-pill"
                                onclick="openCreateExpenseModal('{{ $w->key }}')"
                                {{ $w->balance <= 0 ? 'disabled title=Saldo_dompet_kosong' : '' }}
                            >
                                <i class="bi bi-dash-circle me-1"></i> {{ $w->balance > 0 ? 'Input Pengeluaran' : 'Saldo Kosong' }}
                            </button>
                        @endif
                        <a href="{{ route('profit-wallets.index', array_merge(request()->except(['page', 'allocation_key']), ['allocation_key' => $w->key])) }}#wallet-expenses-history"
                           class="btn btn-outline-secondary btn-sm rounded-pill px-3 {{ (!$canManage || !$w->is_active_config) ? 'w-100' : '' }}">
                            <i class="bi bi-clock-history me-1"></i> Riwayat ({{ $w->expense_count }})
                        </a>
                    </div>
                </div>
            </div>
        @endforeach
    </div>

    <!-- Filter & Riwayat Pengeluaran Dompet -->
    <div class="card card-custom" id="wallet-expenses-history">
        <div class="card-header bg-white py-3 border-bottom">
            <div class="d-flex flex-column flex-md-row justify-content-between align-items-md-center gap-2 mb-3">
                <div>
                    <h6 class="fw-bold mb-0"><i class="bi bi-journal-text text-primary me-2"></i>Riwayat Pengeluaran Dompet Alokasi</h6>
                    <small class="text-muted">Total sesuai filter aktif: <strong class="text-danger">Rp {{ number_format($filteredTotal, 0, ',', '.') }}</strong> ({{ $expenses->total() }} catatan)</small>
                </div>
            </div>

            <form method="GET" action="{{ route('profit-wallets.index') }}" class="row g-2 align-items-end d-print-none">
                <div class="col-6 col-md-2">
                    <label class="form-label small text-muted mb-1">Pos Dompet</label>
                    <select name="allocation_key" class="form-select form-select-sm">
                        <option value="">Semua Pos</option>
                        @foreach($wallets as $w)
                            <option value="{{ $w->key }}" {{ $activeWalletKey === $w->key ? 'selected' : '' }}>{{ $w->label }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-6 col-md-2">
                    <label class="form-label small text-muted mb-1">Periode</label>
                    <select name="period" class="form-select form-select-sm" onchange="if(this.value !== 'custom') this.form.submit()">
                        <option value="all" {{ $period === 'all' ? 'selected' : '' }}>Semua Waktu</option>
                        <option value="today" {{ $period === 'today' ? 'selected' : '' }}>Hari Ini</option>
                        <option value="this_week" {{ $period === 'this_week' ? 'selected' : '' }}>Minggu Ini</option>
                        <option value="this_month" {{ $period === 'this_month' ? 'selected' : '' }}>Bulan Ini</option>
                        <option value="this_year" {{ $period === 'this_year' ? 'selected' : '' }}>Tahun Ini</option>
                        <option value="custom" {{ $period === 'custom' ? 'selected' : '' }}>Kustom</option>
                    </select>
                </div>
                <div class="col-6 col-md-2">
                    <label class="form-label small text-muted mb-1">Dari Tanggal</label>
                    <input type="date" name="start_date" class="form-control form-control-sm" value="{{ $start ? $start->format('Y-m-d') : '' }}">
                </div>
                <div class="col-6 col-md-2">
                    <label class="form-label small text-muted mb-1">Sampai Tanggal</label>
                    <input type="date" name="end_date" class="form-control form-control-sm" value="{{ $end ? $end->format('Y-m-d') : '' }}">
                </div>
                <div class="col-12 col-md-2">
                    <label class="form-label small text-muted mb-1">Cari Keterangan / No</label>
                    <input type="text" name="search" class="form-control form-control-sm" value="{{ request('search') }}" placeholder="Cari...">
                </div>
                <div class="col-12 col-md-2 d-flex gap-1">
                    <button type="submit" class="btn btn-primary-custom btn-sm w-100"><i class="bi bi-funnel me-1"></i> Filter</button>
                    <a href="{{ route('profit-wallets.index') }}" class="btn btn-light border btn-sm" title="Reset"><i class="bi bi-arrow-counterclockwise"></i></a>
                </div>
            </form>
        </div>

        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0 small">
                <thead class="table-light">
                    <tr>
                        <th style="width: 45px;" class="text-center">#</th>
                        <th style="width: 155px;">No. Bukti &amp; Tanggal</th>
                        <th style="width: 155px;">Pos Dompet</th>
                        <th style="width: 95px;" class="text-center">Metode</th>
                        <th>Keterangan / Keperluan</th>
                        <th style="width: 120px;">Petugas</th>
                        <th style="width: 135px;" class="text-end">Nominal Keluar</th>
                        <th style="width: 85px;" class="text-center">Bukti</th>
                        @if($canManage)
                            <th style="width: 100px;" class="text-center d-print-none">Aksi</th>
                        @endif
                    </tr>
                </thead>
                <tbody>
                    @forelse($expenses as $idx => $exp)
                        <tr>
                            <td class="text-center text-muted">{{ $expenses->firstItem() + $idx }}</td>
                            <td>
                                <div class="fw-bold font-monospace text-primary">{{ $exp->expense_number }}</div>
                                <div class="text-muted" style="font-size: 0.72rem;">{{ $exp->expense_date->format('d/m/Y H:i') }}</div>
                            </td>
                            <td>
                                <span class="badge bg-primary-subtle text-primary border border-primary-subtle px-2 py-1">
                                    {{ $exp->allocation_label }}
                                </span>
                            </td>
                            <td class="text-center">
                                <span class="badge bg-secondary-subtle text-secondary text-uppercase">{{ $exp->payment_method }}</span>
                            </td>
                            <td class="text-dark">{{ $exp->description }}</td>
                            <td class="text-muted">{{ $exp->user?->name ?? 'Admin' }}</td>
                            <td class="text-end fw-bold text-danger text-nowrap">-Rp {{ number_format($exp->amount, 0, ',', '.') }}</td>
                            <td class="text-center">
                                @if($exp->proof_path)
                                    @php
                                        $proofUrl = route('profit-wallets.expenses.proof', ['expense' => $exp->id], false);
                                        $proofDownloadUrl = route('profit-wallets.expenses.proof', ['expense' => $exp->id, 'download' => 1], false);
                                    @endphp
                                    @if($exp->isProofImage())
                                        <button
                                            type="button"
                                            class="btn btn-outline-primary btn-sm rounded-pill px-2 py-0"
                                            data-proof-url="{{ $proofUrl }}"
                                            data-download-url="{{ $proofDownloadUrl }}"
                                            data-proof-title="Bukti Pengeluaran {{ $exp->expense_number }}"
                                            data-proof-name="{{ $exp->proof_name ?? basename($exp->proof_path) }}"
                                            onclick="openWalletProofModal(this)"
                                        >
                                            <i class="bi bi-image me-1"></i>Lihat
                                        </button>
                                    @else
                                        <a href="{{ $proofUrl }}" target="_blank" class="btn btn-outline-danger btn-sm rounded-pill px-2 py-0">
                                            <i class="bi bi-file-earmark-pdf-fill me-1"></i>PDF
                                        </a>
                                    @endif
                                @else
                                    <span class="text-muted">-</span>
                                @endif
                            </td>
                            @if($canManage)
                                <td class="text-center d-print-none">
                                    <div class="d-inline-flex gap-1">
                                        <button
                                            type="button"
                                            class="btn btn-light border btn-sm py-0 px-2 text-primary"
                                            title="Edit Pengeluaran"
                                            data-id="{{ $exp->id }}"
                                            data-update-url="{{ route('profit-wallets.expenses.update', ['expense' => $exp->id], false) }}"
                                            data-number="{{ $exp->expense_number }}"
                                            data-key="{{ $exp->allocation_key }}"
                                            data-amount="{{ (float) $exp->amount }}"
                                            data-date="{{ $exp->expense_date->format('Y-m-d\TH:i') }}"
                                            data-method="{{ $exp->payment_method }}"
                                            data-description="{{ $exp->description }}"
                                            onclick="openEditExpenseModal(this)"
                                        >
                                            <i class="bi bi-pencil-square"></i>
                                        </button>
                                        <form action="{{ route('profit-wallets.expenses.destroy', $exp->id) }}" method="POST" class="d-inline" onsubmit="return confirm('Hapus pengeluaran {{ $exp->expense_number }} sebesar Rp {{ number_format($exp->amount, 0, ',', '.') }}? Saldo dompet {{ $exp->allocation_label }} akan otomatis dikembalikan.')">
                                            @csrf
                                            @method('DELETE')
                                            <button type="submit" class="btn btn-light border btn-sm py-0 px-2 text-danger" title="Hapus Pengeluaran">
                                                <i class="bi bi-trash"></i>
                                            </button>
                                        </form>
                                    </div>
                                </td>
                            @endif
                        </tr>
                    @empty
                        <tr>
                            <td colspan="{{ $canManage ? 9 : 8 }}" class="text-center py-5 text-muted">
                                <i class="bi bi-wallet2 fs-2 d-block mb-2 text-secondary"></i>
                                Belum ada catatan pengeluaran dompet alokasi sesuai filter yang dipilih.
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        @if($expenses->hasPages())
            <div class="p-3 border-top d-print-none">
                {{ $expenses->links() }}
            </div>
        @endif
    </div>
</div>

<!-- Modal Catat / Edit Pengeluaran Dompet (Khusus Owner & Super Admin) -->
@if($canManage)
<div class="modal fade d-print-none" id="walletExpenseModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content rounded-4 border-0 shadow">
            <form action="{{ route('profit-wallets.expenses.store') }}" method="POST" enctype="multipart/form-data" id="walletExpenseForm">
                @csrf
                <input type="hidden" name="_method" id="walletExpenseMethod" value="POST">
                <div class="modal-header border-bottom">
                    <div>
                        <h6 class="modal-title fw-bold mb-0" id="walletExpenseModalTitle">
                            <i class="bi bi-dash-circle-fill text-danger me-1"></i> Catat Pengeluaran Dompet Alokasi
                        </h6>
                        <small class="text-muted">Pengeluaran diblokir otomatis bila melebihi sisa saldo dompet yang dipilih</small>
                    </div>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
                </div>
                <div class="modal-body">
                    <div class="mb-3">
                        <label class="form-label small fw-semibold">Pilih Pos Dompet Alokasi <span class="text-danger">*</span></label>
                        <select name="allocation_key" id="walletSelectInput" class="form-select" required onchange="updateWalletBalanceHint()">
                            <option value="">-- Pilih Pos Dompet --</option>
                            @foreach($wallets->where('is_active_config', true) as $w)
                                <option value="{{ $w->key }}">
                                    {{ $w->name }} — Sisa Saldo: Rp {{ number_format($w->balance, 0, ',', '.') }}
                                </option>
                            @endforeach
                        </select>
                    </div>

                    <div class="p-3 rounded-3 bg-light border mb-3 d-flex justify-content-between align-items-center">
                        <span class="small text-muted">Sisa Saldo Tersedia di Dompet:</span>
                        <strong class="fs-6 text-success" id="walletModalAvailableBalance">Rp 0</strong>
                    </div>

                    <div class="row g-2 mb-3">
                        <div class="col-sm-6">
                            <label class="form-label small fw-semibold">Nominal Pengeluaran (Rp) <span class="text-danger">*</span></label>
                            <div class="input-group">
                                <span class="input-group-text bg-light fw-bold">Rp</span>
                                <input type="text" inputmode="numeric" name="amount" id="walletAmountInput" class="form-control fw-bold text-end" placeholder="0" required oninput="formatWalletAmount(this)">
                            </div>
                        </div>
                        <div class="col-sm-6">
                            <label class="form-label small fw-semibold">Metode Pembayaran <span class="text-danger">*</span></label>
                            <select name="payment_method" id="walletMethodInput" class="form-select" required>
                                <option value="cash">Tunai</option>
                                <option value="transfer">Transfer Bank</option>
                                <option value="qris">QRIS</option>
                                <option value="debit">Kartu Debit</option>
                            </select>
                        </div>
                    </div>

                    <div id="walletBalanceErrorAlert" class="alert alert-danger py-2 px-3 small d-none mb-3">
                        <i class="bi bi-exclamation-octagon-fill me-1"></i>
                        <span id="walletBalanceErrorText">Nominal pengeluaran melebihi sisa saldo dompet!</span>
                    </div>

                    <div class="mb-3">
                        <label class="form-label small fw-semibold">Tanggal &amp; Jam Pengeluaran</label>
                        <input type="datetime-local" name="expense_date" id="walletDateInput" class="form-control" value="{{ now()->format('Y-m-d\TH:i') }}">
                    </div>

                    <div class="mb-3">
                        <label class="form-label small fw-semibold">Keterangan / Keperluan <span class="text-danger">*</span></label>
                        <textarea name="description" id="walletDescInput" class="form-control" rows="2" maxlength="500" required placeholder="Contoh: Gaji karyawan bulan ini / Biaya iklan sosmed / Service peralatan..."></textarea>
                    </div>

                    <div class="mb-1">
                        <label class="form-label small fw-semibold">Upload Bukti Pengeluaran <span class="text-muted fw-normal">(Opsional — Gambar/PDF, Maks 5 MB)</span></label>
                        <input type="file" name="proof" id="walletProofInput" class="form-control form-control-sm" accept="image/jpeg,image/png,image/webp,application/pdf">
                    </div>
                </div>
                <div class="modal-footer border-top">
                    <button type="button" class="btn btn-light rounded-pill px-4" data-bs-dismiss="modal">Batal</button>
                    <button type="submit" id="btnSubmitWalletExpense" class="btn btn-primary-custom rounded-pill px-4">
                        <i class="bi bi-check2-circle me-1"></i> Simpan Pengeluaran
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>
@endif

<!-- Modal Preview Bukti Pengeluaran -->
<div class="modal fade d-print-none" id="walletProofModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-centered">
        <div class="modal-content rounded-4 border-0 shadow">
            <div class="modal-header border-bottom">
                <div>
                    <h6 class="modal-title fw-bold mb-0" id="walletProofModalTitle">Bukti Pengeluaran</h6>
                    <small class="text-muted" id="walletProofModalName"></small>
                </div>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
            </div>
            <div class="modal-body text-center bg-light p-3">
                <img id="walletProofModalImg" src="" alt="Bukti Pengeluaran" class="img-fluid rounded shadow-sm" style="max-height: 70vh;">
            </div>
            <div class="modal-footer border-top">
                <a href="#" id="walletProofModalOpenTab" target="_blank" class="btn btn-outline-secondary btn-sm rounded-pill px-3">
                    <i class="bi bi-box-arrow-up-right me-1"></i> Buka Tab Baru
                </a>
                <a href="#" id="walletProofModalDownload" class="btn btn-primary btn-sm rounded-pill px-3">
                    <i class="bi bi-download me-1"></i> Download
                </a>
                <button type="button" class="btn btn-light btn-sm rounded-pill px-3" data-bs-dismiss="modal">Tutup</button>
            </div>
        </div>
    </div>
</div>

@push('scripts')
<script>
    const profitWalletsMap = @json($walletsJsPayload);
    const walletStoreUrl = @json(route('profit-wallets.expenses.store', [], false));
    let editingOldKey = null;
    let editingOldAmount = 0;

    function formatIdNumber(num) {
        return new Intl.NumberFormat('id-ID').format(Math.round(Number(num) || 0));
    }

    function getEffectiveAvailableBalance(key) {
        const w = profitWalletsMap[key];
        if (!w) return 0;
        let bal = Number(w.balance) || 0;
        if (editingOldKey && editingOldKey === key) {
            bal += Number(editingOldAmount) || 0;
        }
        return bal;
    }

    function formatWalletAmount(el) {
        const digits = (el.value || '').replace(/[^0-9]/g, '');
        el.value = digits ? formatIdNumber(parseInt(digits, 10)) : '';
        updateWalletBalanceHint();
    }

    function updateWalletBalanceHint() {
        const select = document.getElementById('walletSelectInput');
        const amountInput = document.getElementById('walletAmountInput');
        const balanceEl = document.getElementById('walletModalAvailableBalance');
        const errBox = document.getElementById('walletBalanceErrorAlert');
        const errText = document.getElementById('walletBalanceErrorText');
        const submitBtn = document.getElementById('btnSubmitWalletExpense');
        if (!select || !amountInput) return;

        const key = select.value;
        const available = key ? getEffectiveAvailableBalance(key) : 0;
        const rawAmount = parseFloat((amountInput.value || '').replace(/\./g, '')) || 0;

        if (balanceEl) {
            balanceEl.textContent = 'Rp ' + formatIdNumber(Math.max(0, available));
            balanceEl.className = available > 0 ? 'fs-6 text-success fw-bold' : 'fs-6 text-danger fw-bold';
        }

        if (key && rawAmount > available) {
            if (errText) {
                errText.textContent = `Nominal pengeluaran (Rp ${formatIdNumber(rawAmount)}) melebihi sisa saldo dompet tersedia (Rp ${formatIdNumber(Math.max(0, available))}).`;
            }
            if (errBox) errBox.classList.remove('d-none');
            if (submitBtn) submitBtn.disabled = true;
        } else if (key && available <= 0) {
            if (errText) {
                errText.textContent = 'Saldo dompet ini Rp 0 sehingga pengeluaran tidak dapat dilakukan.';
            }
            if (errBox) errBox.classList.remove('d-none');
            if (submitBtn) submitBtn.disabled = true;
        } else {
            if (errBox) errBox.classList.add('d-none');
            if (submitBtn) submitBtn.disabled = false;
        }
    }

    function openCreateExpenseModal(preselectKey = '') {
        const form = document.getElementById('walletExpenseForm');
        if (!form) return;

        editingOldKey = null;
        editingOldAmount = 0;

        form.action = walletStoreUrl;
        document.getElementById('walletExpenseMethod').value = 'POST';
        document.getElementById('walletExpenseModalTitle').innerHTML =
            '<i class="bi bi-dash-circle-fill text-danger me-1"></i> Catat Pengeluaran Dompet Alokasi';

        document.getElementById('walletSelectInput').value = preselectKey || '';
        document.getElementById('walletAmountInput').value = '';
        document.getElementById('walletMethodInput').value = 'cash';
        document.getElementById('walletDescInput').value = '';
        document.getElementById('walletProofInput').value = '';

        updateWalletBalanceHint();
        bootstrap.Modal.getOrCreateInstance(document.getElementById('walletExpenseModal')).show();
    }

    function openEditExpenseModal(btn) {
        const form = document.getElementById('walletExpenseForm');
        if (!form) return;

        editingOldKey = btn.getAttribute('data-key') || '';
        editingOldAmount = parseFloat(btn.getAttribute('data-amount') || '0') || 0;

        form.action = btn.getAttribute('data-update-url');
        document.getElementById('walletExpenseMethod').value = 'PUT';
        document.getElementById('walletExpenseModalTitle').innerHTML =
            `<i class="bi bi-pencil-square text-primary me-1"></i> Edit Pengeluaran ${btn.getAttribute('data-number') || ''}`;

        document.getElementById('walletSelectInput').value = editingOldKey;
        document.getElementById('walletAmountInput').value = formatIdNumber(editingOldAmount);
        document.getElementById('walletDateInput').value = btn.getAttribute('data-date') || '';
        document.getElementById('walletMethodInput').value = btn.getAttribute('data-method') || 'cash';
        document.getElementById('walletDescInput').value = btn.getAttribute('data-description') || '';
        document.getElementById('walletProofInput').value = '';

        updateWalletBalanceHint();
        bootstrap.Modal.getOrCreateInstance(document.getElementById('walletExpenseModal')).show();
    }

    function openWalletProofModal(btn) {
        const proofUrl = btn.getAttribute('data-proof-url');
        const downloadUrl = btn.getAttribute('data-download-url');
        document.getElementById('walletProofModalTitle').textContent = btn.getAttribute('data-proof-title') || 'Bukti Pengeluaran';
        document.getElementById('walletProofModalName').textContent = btn.getAttribute('data-proof-name') || '';
        document.getElementById('walletProofModalImg').src = proofUrl;
        document.getElementById('walletProofModalOpenTab').href = proofUrl;
        document.getElementById('walletProofModalDownload').href = downloadUrl;

        bootstrap.Modal.getOrCreateInstance(document.getElementById('walletProofModal')).show();
    }
</script>
@endpush
@endsection
