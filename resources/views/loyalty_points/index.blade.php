@extends('layouts.app')

@section('title', 'Poin Loyalitas & Reward')

@section('content')
<div class="container-fluid px-0">
    @if(session('last_redemption_receipt_url'))
        <div class="alert alert-warning border border-warning-subtle d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
            <div class="small">
                <i class="bi bi-gift-fill text-warning-emphasis me-1"></i>
                Bukti penukaran <strong>#{{ session('last_redemption_number') }}</strong> siap dicetak.
            </div>
            <a href="{{ session('last_redemption_receipt_url') }}" target="_blank" class="btn btn-sm btn-warning rounded-pill px-3 fw-semibold">
                <i class="bi bi-printer me-1"></i> Cetak Bukti Penukaran
            </a>
        </div>
    @endif

    <div class="d-flex flex-column flex-md-row justify-content-between align-items-md-center gap-3 mb-4">
        <div>
            <h4 class="fw-bold mb-1"><i class="bi bi-star-fill text-warning me-2"></i>Poin Loyalitas &amp; Reward</h4>
            <p class="text-muted small mb-0">Kelola katalog penukaran hadiah, aturan perolehan poin, reset poin, dan riwayat lengkap perolehan/retur/penukaran</p>
        </div>
        <div class="d-flex align-items-center gap-2">
            @if($config['enabled'])
                <span class="badge bg-success-subtle text-success border border-success-subtle rounded-pill px-3 py-2">
                    <i class="bi bi-check-circle-fill me-1"></i> Poin Loyalitas Aktif
                </span>
            @else
                <span class="badge bg-secondary-subtle text-secondary border border-secondary-subtle rounded-pill px-3 py-2">
                    <i class="bi bi-pause-circle-fill me-1"></i> Poin Loyalitas Nonaktif
                </span>
            @endif
        </div>
    </div>

    <!-- Navigation Tabs -->
    <ul class="nav nav-tabs mb-4" id="loyaltyTabs" role="tablist">
        <li class="nav-item" role="presentation">
            <a class="nav-link fw-semibold {{ $activeTab === 'rewards' ? 'active' : '' }}"
               href="{{ route('loyalty-points.index', ['tab' => 'rewards']) }}">
                <i class="bi bi-gift-fill text-warning me-1"></i> Katalog &amp; Penukaran Reward
                <span class="badge bg-warning-subtle text-warning-emphasis rounded-pill ms-1">{{ $rewards->count() }}</span>
            </a>
        </li>
        <li class="nav-item" role="presentation">
            <a class="nav-link fw-semibold {{ $activeTab === 'settings' ? 'active' : '' }}"
               href="{{ route('loyalty-points.index', ['tab' => 'settings']) }}">
                <i class="bi bi-sliders me-1"></i> Pengaturan &amp; Reset Poin
            </a>
        </li>
        <li class="nav-item" role="presentation">
            <a class="nav-link fw-semibold {{ $activeTab === 'history' ? 'active' : '' }}"
               href="{{ route('loyalty-points.index', ['tab' => 'history']) }}">
                <i class="bi bi-clock-history me-1"></i> Riwayat Poin
                @if($summary['total_records'] > 0)
                    <span class="badge bg-primary-subtle text-primary rounded-pill ms-1">{{ number_format($summary['total_records']) }}</span>
                @endif
            </a>
        </li>
    </ul>

    @if($activeTab === 'rewards')
        <!-- TAB 1: KATALOG & PENUKARAN REWARD -->
        <div class="d-flex flex-column flex-md-row justify-content-between align-items-md-center gap-2 mb-3">
            <div>
                <h6 class="fw-bold mb-0">Daftar Hadiah / Reward yang Dapat Ditukar</h6>
                <small class="text-muted">Penukaran hadiah yang terhubung ke produk toko akan otomatis memotong stok produk.</small>
            </div>
            <div class="d-flex gap-2">
                <button type="button" class="btn btn-warning btn-sm rounded-pill px-3 fw-semibold shadow-sm" data-bs-toggle="modal" data-bs-target="#redeemRewardModal">
                    <i class="bi bi-gift me-1"></i> Proses Tukar Poin
                </button>
                @if($canManageSettings)
                    <button type="button" class="btn btn-primary-custom btn-sm rounded-pill px-3 shadow-sm" data-bs-toggle="modal" data-bs-target="#addRewardModal">
                        <i class="bi bi-plus-circle me-1"></i> Tambah Reward Baru
                    </button>
                @endif
            </div>
        </div>

        <div class="row g-3">
            @forelse($rewards as $rw)
                @php
                    $isOutOfQuota = $rw->quota_remaining !== null && $rw->quota_remaining <= 0;
                    $isOutOfStock = $rw->product && (float) $rw->product->stock < (float) $rw->product_qty;
                    $canRedeemThis = $rw->is_active && !$isOutOfQuota && !$isOutOfStock;
                @endphp
                <div class="col-12 col-md-6 col-xl-4">
                    <div class="card card-custom h-100 p-3 d-flex flex-column justify-content-between {{ !$rw->is_active ? 'opacity-75' : '' }}">
                        <div>
                            <div class="d-flex justify-content-between align-items-start gap-2 mb-2">
                                <div>
                                    <h6 class="fw-bold text-dark mb-0">{{ $rw->name }}</h6>
                                    @if($rw->description)
                                        <small class="text-muted">{{ $rw->description }}</small>
                                    @endif
                                </div>
                                <span class="badge bg-warning text-dark rounded-pill px-3 py-1 flex-shrink-0 fw-bold">
                                    <i class="bi bi-star-fill me-1"></i>{{ number_format($rw->points_required) }} Poin
                                </span>
                            </div>

                            <div class="small mt-2 d-flex flex-column gap-1">
                                @if($rw->product)
                                    <div class="text-muted">
                                        <i class="bi bi-box-seam text-primary me-1"></i>
                                        Potong Stok: <strong class="text-dark">{{ $rw->product->name }}</strong>
                                        ({{ rtrim(rtrim(number_format((float) $rw->product_qty, 3, ',', '.'), '0'), ',') }} {{ $rw->product->unit?->short_name ?? 'pcs' }})
                                        &bull; Sisa stok:
                                        <strong class="{{ $isOutOfStock ? 'text-danger' : 'text-success' }}">
                                            {{ rtrim(rtrim(number_format((float) $rw->product->stock, 3, ',', '.'), '0'), ',') }}
                                        </strong>
                                    </div>
                                @else
                                    <div class="text-muted">
                                        <i class="bi bi-tag text-secondary me-1"></i> Hadiah Non-Stok (tidak memotong stok produk)
                                    </div>
                                @endif

                                <div class="text-muted">
                                    <i class="bi bi-ticket-perforated me-1"></i>
                                    Kuota:
                                    @if($rw->quota_remaining === null)
                                        <strong class="text-dark">Tidak dibatasi</strong>
                                    @else
                                        <strong class="{{ $isOutOfQuota ? 'text-danger' : 'text-dark' }}">{{ $rw->quota_remaining }} tersisa</strong>
                                    @endif
                                </div>

                                @if(!$rw->is_active)
                                    <div><span class="badge bg-secondary-subtle text-secondary">Nonaktif</span></div>
                                @elseif($isOutOfQuota)
                                    <div><span class="badge bg-danger-subtle text-danger">Kuota Habis</span></div>
                                @elseif($isOutOfStock)
                                    <div><span class="badge bg-danger-subtle text-danger">Stok Produk Tidak Cukup</span></div>
                                @endif
                            </div>
                        </div>

                        <div class="d-flex justify-content-between align-items-center gap-2 pt-3 mt-3 border-top">
                            <button type="button"
                                    class="btn btn-sm btn-warning rounded-pill px-3 fw-semibold {{ $canRedeemThis ? '' : 'disabled' }}"
                                    data-reward-id="{{ $rw->id }}"
                                    onclick="openRedeemWithReward(this)"
                                    {{ $canRedeemThis ? '' : 'disabled' }}>
                                <i class="bi bi-gift-fill me-1"></i> Tukar Poin
                            </button>

                            @if($canManageSettings)
                                <div class="btn-group btn-group-sm">
                                    <button type="button" class="btn btn-light border" title="Edit Reward"
                                            data-id="{{ $rw->id }}"
                                            data-update-url="{{ route('loyalty-points.rewards.update', $rw->id) }}"
                                            data-name="{{ $rw->name }}"
                                            data-points="{{ $rw->points_required }}"
                                            data-product-id="{{ $rw->product_id ?? '' }}"
                                            data-product-qty="{{ rtrim(rtrim(number_format((float) $rw->product_qty, 3, '.', ''), '0'), '.') }}"
                                            data-quota="{{ $rw->quota_remaining ?? '' }}"
                                            data-description="{{ $rw->description ?? '' }}"
                                            data-active="{{ $rw->is_active ? '1' : '0' }}"
                                            onclick="openEditRewardModal(this)">
                                        <i class="bi bi-pencil-square text-primary"></i>
                                    </button>
                                    <form action="{{ route('loyalty-points.rewards.destroy', $rw->id) }}" method="POST" onsubmit="return confirm('Hapus reward {{ $rw->name }}?')">
                                        @csrf
                                        @method('DELETE')
                                        <button type="submit" class="btn btn-light border" title="Hapus Reward">
                                            <i class="bi bi-trash text-danger"></i>
                                        </button>
                                    </form>
                                </div>
                            @endif
                        </div>
                    </div>
                </div>
            @empty
                <div class="col-12">
                    <div class="card card-custom p-5 text-center text-muted">
                        <i class="bi bi-gift fs-1 d-block mb-2 text-secondary"></i>
                        Belum ada hadiah/reward di katalog.
                        @if($canManageSettings)
                            <div class="mt-2">
                                <button type="button" class="btn btn-primary-custom btn-sm rounded-pill px-4" data-bs-toggle="modal" data-bs-target="#addRewardModal">
                                    <i class="bi bi-plus-circle me-1"></i> Tambah Reward Pertama
                                </button>
                            </div>
                        @endif
                    </div>
                </div>
            @endforelse
        </div>

    @elseif($activeTab === 'settings')
        <!-- TAB 2: PENGATURAN & RESET POIN -->
        <div class="row g-4">
            <div class="col-12 col-lg-8">
                <form action="{{ route('loyalty-points.update') }}" method="POST" class="card card-custom p-4 mb-4" id="loyaltySettingsForm">
                    @csrf
                    @if(!$canManageSettings)
                        <div class="alert alert-secondary py-2 px-3 small mb-3">
                            <i class="bi bi-lock-fill me-1"></i> Mode <strong>Lihat Saja</strong>. Hanya role dengan izin <code>settings.manage</code> yang dapat mengubah aturan poin.
                        </div>
                    @endif
                    <fieldset {{ $canManageSettings ? '' : 'disabled' }}>
                        <!-- Toggle Aktif/Nonaktif -->
                        <div class="d-flex justify-content-between align-items-center p-3 bg-light rounded-3 border mb-4">
                            <div>
                                <div class="fw-bold text-dark">Aktifkan Program Poin Loyalitas</div>
                                <small class="text-muted">Jika dimatikan, transaksi baru tidak akan menambah poin pelanggan terdaftar (saldo poin lama tetap tersimpan).</small>
                            </div>
                            <div class="form-check form-switch m-0">
                                <input class="form-check-input" style="width: 3rem; height: 1.5rem;" type="checkbox" role="switch" id="chkLoyaltyEnabled" name="enabled" value="1" {{ old('enabled', $config['enabled']) ? 'checked' : '' }}>
                            </div>
                        </div>

                        @php
                            $selectedMode = old('mode', $config['mode']);
                            $selectedBasis = old('amount_basis', $config['amount_basis']);
                        @endphp

                        <!-- Pilihan Mode Perhitungan -->
                        <div class="mb-4">
                            <label class="form-label fw-bold text-dark mb-2">Mode Perhitungan Poin</label>
                            <div class="row g-2">
                                <div class="col-12 col-md-4">
                                    <label class="card h-100 p-3 border-2 mode-card {{ $selectedMode === 'amount' ? 'border-primary bg-primary-subtle' : 'border-light-subtle bg-white' }}" style="cursor: pointer;">
                                        <div class="d-flex align-items-start gap-2">
                                            <input type="radio" class="form-check-input mt-1" name="mode" value="amount" {{ $selectedMode === 'amount' ? 'checked' : '' }}>
                                            <div>
                                                <div class="fw-bold text-dark small"><i class="bi bi-cash-stack text-success me-1"></i>Nominal Pembelian</div>
                                                <small class="text-muted d-block mt-1" style="font-size: 0.74rem;">Poin dihitung per kelipatan nominal belanja (Rp).</small>
                                            </div>
                                        </div>
                                    </label>
                                </div>
                                <div class="col-12 col-md-4">
                                    <label class="card h-100 p-3 border-2 mode-card {{ $selectedMode === 'qty' ? 'border-primary bg-primary-subtle' : 'border-light-subtle bg-white' }}" style="cursor: pointer;">
                                        <div class="d-flex align-items-start gap-2">
                                            <input type="radio" class="form-check-input mt-1" name="mode" value="qty" {{ $selectedMode === 'qty' ? 'checked' : '' }}>
                                            <div>
                                                <div class="fw-bold text-dark small"><i class="bi bi-box-seam text-primary me-1"></i>Jumlah Qty Barang</div>
                                                <small class="text-muted d-block mt-1" style="font-size: 0.74rem;">Poin dihitung per kelipatan jumlah qty barang yang dibeli.</small>
                                            </div>
                                        </div>
                                    </label>
                                </div>
                                <div class="col-12 col-md-4">
                                    <label class="card h-100 p-3 border-2 mode-card {{ $selectedMode === 'combined' ? 'border-primary bg-primary-subtle' : 'border-light-subtle bg-white' }}" style="cursor: pointer;">
                                        <div class="d-flex align-items-start gap-2">
                                            <input type="radio" class="form-check-input mt-1" name="mode" value="combined" {{ $selectedMode === 'combined' ? 'checked' : '' }}>
                                            <div>
                                                <div class="fw-bold text-dark small"><i class="bi bi-layers-fill text-warning me-1"></i>Kombinasi</div>
                                                <small class="text-muted d-block mt-1" style="font-size: 0.74rem;">Poin dari nominal belanja dijumlahkan dengan poin qty barang.</small>
                                            </div>
                                        </div>
                                    </label>
                                </div>
                            </div>
                        </div>

                        <!-- Aturan Nominal Pembelian -->
                        <div id="sectionAmountRules" class="border rounded-3 p-3 mb-3 bg-white">
                            <h6 class="fw-bold text-success mb-3"><i class="bi bi-cash-stack me-1"></i> Aturan Kelipatan Nominal Pembelian</h6>
                            <div class="row g-3">
                                <div class="col-12 col-md-4">
                                    <label class="form-label small fw-semibold">Setiap Kelipatan Belanja (Rp)</label>
                                    <div class="input-group input-group-sm">
                                        <span class="input-group-text">Rp</span>
                                        <input type="number" step="1" min="1" name="amount_step" id="inputAmountStep" class="form-control @error('amount_step') is-invalid @enderror" value="{{ old('amount_step', (int) $config['amount_step']) }}">
                                    </div>
                                    @error('amount_step') <div class="text-danger small mt-1">{{ $message }}</div> @enderror
                                </div>
                                <div class="col-12 col-md-3">
                                    <label class="form-label small fw-semibold">Poin Didapat</label>
                                    <div class="input-group input-group-sm">
                                        <input type="number" step="1" min="0" name="amount_points" id="inputAmountPoints" class="form-control @error('amount_points') is-invalid @enderror" value="{{ old('amount_points', (int) $config['amount_points']) }}">
                                        <span class="input-group-text">Poin</span>
                                    </div>
                                    @error('amount_points') <div class="text-danger small mt-1">{{ $message }}</div> @enderror
                                </div>
                                <div class="col-12 col-md-5">
                                    <label class="form-label small fw-semibold">Dasar Nilai Nominal</label>
                                    <select name="amount_basis" id="inputAmountBasis" class="form-select form-select-sm">
                                        <option value="grand_total" {{ $selectedBasis === 'grand_total' ? 'selected' : '' }}>Grand Total (Total Tagihan Akhir)</option>
                                        <option value="product_net_sales" {{ $selectedBasis === 'product_net_sales' ? 'selected' : '' }}>Subtotal Bersih Produk (Tanpa Ongkir &amp; Pajak)</option>
                                    </select>
                                </div>
                            </div>
                        </div>

                        <!-- Aturan Qty Barang -->
                        <div id="sectionQtyRules" class="border rounded-3 p-3 mb-3 bg-white">
                            <h6 class="fw-bold text-primary mb-3"><i class="bi bi-box-seam me-1"></i> Aturan Kelipatan Jumlah Qty Barang</h6>
                            <div class="row g-3">
                                <div class="col-12 col-md-6">
                                    <label class="form-label small fw-semibold">Setiap Kelipatan Qty Barang</label>
                                    <div class="input-group input-group-sm">
                                        <input type="number" step="any" min="0.001" name="qty_step" id="inputQtyStep" class="form-control @error('qty_step') is-invalid @enderror" value="{{ old('qty_step', rtrim(rtrim(number_format($config['qty_step'], 3, '.', ''), '0'), '.')) }}">
                                        <span class="input-group-text">Qty</span>
                                    </div>
                                    <div class="form-text">Total seluruh qty barang dalam 1 nota (bisa desimal, mis. 0.5 atau 2.5).</div>
                                    @error('qty_step') <div class="text-danger small mt-1">{{ $message }}</div> @enderror
                                </div>
                                <div class="col-12 col-md-6">
                                    <label class="form-label small fw-semibold">Poin Didapat</label>
                                    <div class="input-group input-group-sm">
                                        <input type="number" step="1" min="0" name="qty_points" id="inputQtyPoints" class="form-control @error('qty_points') is-invalid @enderror" value="{{ old('qty_points', (int) $config['qty_points']) }}">
                                        <span class="input-group-text">Poin</span>
                                    </div>
                                    @error('qty_points') <div class="text-danger small mt-1">{{ $message }}</div> @enderror
                                </div>
                            </div>
                        </div>

                        <!-- Syarat Minimal Belanja -->
                        <div class="border rounded-3 p-3 mb-4 bg-white">
                            <label class="form-label small fw-semibold mb-1">Minimal Nilai Belanja untuk Mendapat Poin (Opsional)</label>
                            <div class="input-group input-group-sm" style="max-width: 280px;">
                                <span class="input-group-text">Rp</span>
                                <input type="number" step="1" min="0" name="min_purchase" id="inputMinPurchase" class="form-control" value="{{ old('min_purchase', (int) $config['min_purchase']) }}">
                            </div>
                            <div class="form-text">Isi <code>0</code> jika tanpa minimal belanja. Transaksi di bawah batas ini akan mendapat 0 poin.</div>
                        </div>

                        <div class="alert alert-info-subtle bg-info-subtle border border-info-subtle small mb-4">
                            <div class="fw-semibold text-dark mb-1"><i class="bi bi-info-circle-fill text-info-emphasis me-1"></i>Ketentuan Otomatis yang Berlaku:</div>
                            <ul class="mb-0 ps-3 text-muted">
                                <li>Berlaku untuk seluruh pelanggan terdaftar (member), termasuk transaksi <strong>Kasbon / Hutang</strong>.</li>
                                <li><strong>Pelanggan Umum (Walk-in)</strong> tidak memperoleh poin loyalitas.</li>
                                <li>Setiap kali terjadi <strong>Retur Penjualan</strong>, poin pelanggan otomatis dikurangi secara proporsional berdasarkan histori nota asal.</li>
                                <li>Perubahan aturan hanya berlaku untuk <strong>transaksi baru</strong> setelah pengaturan disimpan.</li>
                            </ul>
                        </div>

                        @if($canManageSettings)
                            <div class="d-flex justify-content-end">
                                <button type="submit" class="btn btn-primary-custom rounded-pill px-4">
                                    <i class="bi bi-save me-1"></i> Simpan Pengaturan Poin
                                </button>
                            </div>
                        @endif
                    </fieldset>
                </form>

                @if($canManageSettings)
                    <!-- Panel Reset Poin Massal -->
                    <div class="card card-custom p-4 border border-danger-subtle">
                        <h6 class="fw-bold text-danger mb-1"><i class="bi bi-arrow-counterclockwise me-1"></i> Reset Poin Massal</h6>
                        <p class="text-muted small mb-3">Nolkan saldo poin banyak pelanggan sekaligus (misalnya saat tutup periode tahunan). Seluruh histori lama tetap tersimpan rapi dengan log tipe <strong>Reset</strong>.</p>

                        <form action="{{ route('loyalty-points.reset-bulk') }}" method="POST" onsubmit="return confirm('Yakin ingin me-reset saldo poin pada target yang dipilih menjadi 0? Aksi ini tercatat permanen di riwayat poin.')">
                            @csrf
                            <div class="row g-3">
                                <div class="col-12 col-md-5">
                                    <label class="form-label small fw-semibold">Target Pelanggan</label>
                                    <select name="member_level" id="bulkResetLevelSelect" class="form-select form-select-sm" onchange="updateBulkResetPreview()">
                                        <option value="">Semua Pelanggan (Semua Level)</option>
                                        @foreach($memberLevels as $lvl)
                                            <option value="{{ $lvl->slug }}">Khusus Level: {{ $lvl->name }}</option>
                                        @endforeach
                                    </select>
                                    <div class="form-text text-danger fw-semibold" id="bulkResetPreviewText">-</div>
                                </div>
                                <div class="col-12 col-md-7">
                                    <label class="form-label small fw-semibold">Alasan Reset Massal <span class="text-danger">*</span></label>
                                    <input type="text" name="reason" class="form-control form-control-sm" placeholder="Contoh: Reset poin periode akhir tahun 2026" required>
                                </div>
                                <div class="col-12 col-md-6">
                                    <label class="form-label small fw-semibold">Ketik <code>RESET</code> untuk Konfirmasi <span class="text-danger">*</span></label>
                                    <input type="text" name="confirm_reset" class="form-control form-control-sm" placeholder="RESET" pattern="RESET" required>
                                </div>
                                <div class="col-12 col-md-6 d-flex align-items-end justify-content-md-end">
                                    <button type="submit" class="btn btn-danger btn-sm rounded-pill px-4 fw-semibold">
                                        <i class="bi bi-exclamation-triangle me-1"></i> Jalankan Reset Massal
                                    </button>
                                </div>
                            </div>
                        </form>
                    </div>
                @endif
            </div>

            <!-- Panel Simulasi Live -->
            <div class="col-12 col-lg-4">
                <div class="card card-custom p-4 sticky-top" style="top: 84px;">
                    <h6 class="fw-bold mb-1"><i class="bi bi-calculator text-primary me-1"></i> Simulasi Perolehan Poin</h6>
                    <p class="text-muted small mb-3">Uji cepat estimasi poin sesuai pengaturan di samping.</p>

                    <div class="mb-3">
                        <label class="form-label small fw-semibold">Contoh Nominal Belanja</label>
                        <div class="input-group input-group-sm">
                            <span class="input-group-text">Rp</span>
                            <input type="number" id="simAmount" class="form-control" value="55000" min="0" step="1000">
                        </div>
                    </div>
                    <div class="mb-3">
                        <label class="form-label small fw-semibold">Contoh Total Qty Barang</label>
                        <div class="input-group input-group-sm">
                            <input type="number" id="simQty" class="form-control" value="7" min="0" step="any">
                            <span class="input-group-text">Qty</span>
                        </div>
                    </div>

                    <div class="p-3 rounded-3 bg-warning-subtle border border-warning-subtle text-center">
                        <div class="small text-muted mb-1">Estimasi Poin Diperoleh</div>
                        <div class="display-6 fw-bold text-warning-emphasis mb-1">
                            <i class="bi bi-star-fill text-warning me-1"></i><span id="simResultTotal">0</span>
                        </div>
                        <div class="small text-muted" id="simResultBreakdown">-</div>
                    </div>
                </div>
            </div>
        </div>

    @else
        <!-- TAB 3: RIWAYAT PEROLEHAN, RETUR, PENUKARAN & RESET POIN -->
        @if($selectedCustomer)
            <div class="alert alert-warning-subtle bg-warning-subtle border border-warning-subtle d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3 small">
                <div>
                    <i class="bi bi-person-check-fill text-warning-emphasis me-1"></i>
                    Menampilkan riwayat poin untuk <strong>{{ $selectedCustomer->name }}</strong>
                    <span class="font-monospace text-muted">({{ $selectedCustomer->code }})</span>
                    &bull; Saldo Poin Saat Ini: <strong class="text-dark">{{ number_format($selectedCustomer->points) }} Poin</strong>
                </div>
                <div class="d-flex gap-2">
                    @if($canManageSettings && $selectedCustomer->points > 0)
                        <button type="button" class="btn btn-sm btn-danger rounded-pill px-3"
                                data-bs-toggle="modal" data-bs-target="#resetSingleCustomerHistoryModal">
                            <i class="bi bi-arrow-counterclockwise me-1"></i> Reset Poin
                        </button>
                    @endif
                    <a href="{{ route('loyalty-points.index', ['tab' => 'history']) }}" class="btn btn-sm btn-light border rounded-pill px-3">
                        <i class="bi bi-x-circle me-1"></i> Semua Pelanggan
                    </a>
                </div>
            </div>
        @endif

        <!-- KPI Ringkasan -->
        <div class="row g-3 mb-4">
            <div class="col-6 col-md">
                <div class="card card-custom p-3 bg-white border-start border-4 border-success">
                    <small class="text-muted d-block">Total Diperoleh</small>
                    <h5 class="fw-bold text-success mb-0">+{{ number_format($summary['total_earned']) }}</h5>
                </div>
            </div>
            <div class="col-6 col-md">
                <div class="card card-custom p-3 bg-white border-start border-4 border-danger">
                    <small class="text-muted d-block">Pengurangan Retur</small>
                    <h5 class="fw-bold text-danger mb-0">-{{ number_format($summary['total_returned']) }}</h5>
                </div>
            </div>
            <div class="col-6 col-md">
                <div class="card card-custom p-3 bg-white border-start border-4 border-warning">
                    <small class="text-muted d-block">Total Ditukar</small>
                    <h5 class="fw-bold text-warning-emphasis mb-0">-{{ number_format($summary['total_redeemed']) }}</h5>
                </div>
            </div>
            <div class="col-6 col-md">
                <div class="card card-custom p-3 bg-white border-start border-4 border-secondary">
                    <small class="text-muted d-block">Total Reset</small>
                    <h5 class="fw-bold text-secondary mb-0">-{{ number_format($summary['total_reset']) }}</h5>
                </div>
            </div>
            <div class="col-12 col-md">
                <div class="card card-custom p-3 bg-white border-start border-4 border-primary">
                    <small class="text-muted d-block">Poin Bersih (Filter)</small>
                    <h5 class="fw-bold text-primary mb-0">{{ number_format($summary['net_points']) }}</h5>
                </div>
            </div>
        </div>

        <!-- Filter Bar -->
        <div class="card card-custom p-3 mb-4">
            <form method="GET" action="{{ route('loyalty-points.index') }}" class="row g-2 align-items-end">
                <input type="hidden" name="tab" value="history">
                <div class="col-12 col-md-3">
                    <label class="form-label small text-muted">Cari (Nama, Nota, Retur, Bukti)</label>
                    <input type="text" name="search" class="form-control form-control-sm" placeholder="Cari..." value="{{ request('search') }}">
                </div>
                <div class="col-6 col-md-3">
                    <label class="form-label small text-muted">Pelanggan</label>
                    <select name="customer_id" class="form-select form-select-sm" onchange="this.form.submit()">
                        <option value="">-- Semua Pelanggan --</option>
                        @foreach($customers as $cust)
                            <option value="{{ $cust->id }}" {{ (string) request('customer_id') === (string) $cust->id ? 'selected' : '' }}>
                                {{ $cust->name }} ({{ $cust->code }}) — {{ number_format($cust->points) }} Poin
                            </option>
                        @endforeach
                    </select>
                </div>
                <div class="col-6 col-md-2">
                    <label class="form-label small text-muted">Tipe</label>
                    <select name="type" class="form-select form-select-sm" onchange="this.form.submit()">
                        <option value="">Semua Tipe</option>
                        <option value="earned" {{ request('type') === 'earned' ? 'selected' : '' }}>Perolehan (+)</option>
                        <option value="returned" {{ request('type') === 'returned' ? 'selected' : '' }}>Retur (-)</option>
                        <option value="redeemed" {{ request('type') === 'redeemed' ? 'selected' : '' }}>Penukaran (-)</option>
                        <option value="reset" {{ request('type') === 'reset' ? 'selected' : '' }}>Reset (-)</option>
                    </select>
                </div>
                <div class="col-6 col-md-1">
                    <label class="form-label small text-muted">Mulai</label>
                    <input type="date" name="start_date" class="form-control form-control-sm" value="{{ request('start_date') }}">
                </div>
                <div class="col-6 col-md-1">
                    <label class="form-label small text-muted">Sampai</label>
                    <input type="date" name="end_date" class="form-control form-control-sm" value="{{ request('end_date') }}">
                </div>
                <div class="col-12 col-md-2 d-flex gap-1">
                    <button type="submit" class="btn btn-primary-custom btn-sm w-100"><i class="bi bi-filter"></i> Filter</button>
                    <a href="{{ route('loyalty-points.index', ['tab' => 'history']) }}" class="btn btn-light border btn-sm" title="Reset"><i class="bi bi-arrow-counterclockwise"></i></a>
                </div>
            </form>
        </div>

        <!-- Tabel Riwayat Poin -->
        <div class="card card-custom">
            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0 small">
                    <thead class="table-light">
                        <tr>
                            <th style="width: 45px;" class="text-center">#</th>
                            <th style="width: 130px;">Tanggal &amp; Jam</th>
                            <th style="width: 170px;">Pelanggan</th>
                            <th style="width: 115px;" class="text-center">Tipe</th>
                            <th style="width: 165px;">Referensi</th>
                            <th>Dasar / Keterangan</th>
                            <th style="width: 85px;" class="text-end">Poin</th>
                            <th style="width: 120px;" class="text-center">Saldo Poin</th>
                            <th style="width: 105px;">Petugas</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($histories as $idx => $h)
                            <tr>
                                <td class="text-center text-muted">{{ $histories->firstItem() + $idx }}</td>
                                <td>
                                    <div class="fw-semibold text-dark">{{ $h->created_at->format('d/m/Y') }}</div>
                                    <small class="text-muted">{{ $h->created_at->format('H:i') }}</small>
                                </td>
                                <td>
                                    @if($h->customer)
                                        <a href="{{ route('loyalty-points.index', ['tab' => 'history', 'customer_id' => $h->customer_id]) }}" class="fw-semibold text-dark text-decoration-none">
                                            {{ $h->customer->name }}
                                        </a>
                                        <div class="text-muted font-monospace" style="font-size: 0.72rem;">{{ $h->customer->code }}</div>
                                    @else
                                        <span class="text-muted">-</span>
                                    @endif
                                </td>
                                <td class="text-center">
                                    @if($h->type === 'earned')
                                        <span class="badge bg-success-subtle text-success border border-success-subtle">
                                            <i class="bi bi-plus-circle me-1"></i>Perolehan
                                        </span>
                                    @elseif($h->type === 'returned')
                                        <span class="badge bg-danger-subtle text-danger border border-danger-subtle">
                                            <i class="bi bi-arrow-counterclockwise me-1"></i>Retur
                                        </span>
                                    @elseif($h->type === 'redeemed')
                                        <span class="badge bg-warning-subtle text-warning-emphasis border border-warning-subtle">
                                            <i class="bi bi-gift-fill me-1"></i>Penukaran
                                        </span>
                                    @elseif($h->type === 'reset')
                                        <span class="badge bg-secondary-subtle text-secondary border border-secondary-subtle">
                                            <i class="bi bi-slash-circle me-1"></i>Reset
                                        </span>
                                    @else
                                        <span class="badge bg-light text-dark border">Penyesuaian</span>
                                    @endif
                                </td>
                                <td>
                                    @if($h->sale)
                                        <a href="{{ route('sales.show', $h->sale_id) }}" class="font-monospace text-decoration-none fw-semibold d-block">
                                            {{ $h->sale->invoice_number }}
                                        </a>
                                    @endif
                                    @if($h->saleReturn)
                                        <span class="font-monospace text-danger small d-block">{{ $h->saleReturn->return_number }}</span>
                                    @endif
                                    @if($h->pointRedemption)
                                        <a href="{{ route('loyalty-points.redemptions.receipt', $h->point_redemption_id) }}" target="_blank" class="font-monospace text-warning-emphasis text-decoration-none fw-semibold d-inline-flex align-items-center gap-1" title="Cetak Bukti Penukaran">
                                            {{ $h->pointRedemption->redemption_number }} <i class="bi bi-printer"></i>
                                        </a>
                                    @endif
                                    @if(!$h->sale && !$h->saleReturn && !$h->pointRedemption)
                                        <span class="text-muted">-</span>
                                    @endif
                                </td>
                                <td>
                                    <div class="text-dark">{{ $h->description ?? '-' }}</div>
                                    @if($h->basis_mode)
                                        @php
                                            $modeLabel = match($h->basis_mode) {
                                                'qty' => 'Qty Barang',
                                                'combined' => 'Kombinasi',
                                                default => 'Nominal',
                                            };
                                        @endphp
                                        <span class="badge bg-light text-muted border mt-1" style="font-size: 0.68rem;">
                                            Mode: {{ $modeLabel }}
                                        </span>
                                    @endif
                                </td>
                                <td class="text-end fw-bold text-nowrap {{ $h->points >= 0 ? 'text-success' : 'text-danger' }}">
                                    {{ $h->points >= 0 ? '+' : '' }}{{ number_format($h->points) }}
                                </td>
                                <td class="text-center text-nowrap">
                                    <span class="text-muted">{{ number_format($h->balance_before) }}</span>
                                    <i class="bi bi-arrow-right mx-1 text-muted"></i>
                                    <strong class="text-dark">{{ number_format($h->balance_after) }}</strong>
                                </td>
                                <td class="text-muted">{{ $h->user?->name ?? 'Sistem' }}</td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="9" class="text-center py-5 text-muted">
                                    <i class="bi bi-star fs-1 d-block mb-2 text-secondary"></i>
                                    Belum ada riwayat poin loyalitas.
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>

            @if($histories->hasPages())
                <div class="p-3 border-top">
                    {{ $histories->links() }}
                </div>
            @endif
        </div>
    @endif
</div>

<!-- Modal Proses Penukaran Poin (Untuk Kasir & Admin) -->
<div class="modal fade" id="redeemRewardModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <form action="{{ route('loyalty-points.redeem') }}" method="POST" class="modal-content rounded-4 border-0 shadow">
            @csrf
            <div class="modal-header border-bottom">
                <h6 class="modal-title fw-bold mb-0"><i class="bi bi-gift-fill text-warning me-1"></i> Proses Tukar Poin Pelanggan</h6>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
            </div>
            <div class="modal-body">
                <div class="mb-3">
                    <label class="form-label small fw-semibold">Pilih Pelanggan <span class="text-danger">*</span></label>
                    <select name="customer_id" id="redeemCustomerSelect" class="form-select form-select-sm" required onchange="updateRedeemPreview()">
                        <option value="">-- Pilih Pelanggan --</option>
                        @foreach($customers as $cust)
                            <option value="{{ $cust->id }}" data-points="{{ (int) $cust->points }}">
                                {{ $cust->name }} ({{ $cust->code }}) — Saldo: {{ number_format($cust->points) }} Poin
                            </option>
                        @endforeach
                    </select>
                </div>
                <div class="mb-3">
                    <label class="form-label small fw-semibold">Pilih Hadiah / Reward <span class="text-danger">*</span></label>
                    <select name="point_reward_id" id="redeemRewardSelect" class="form-select form-select-sm" required onchange="updateRedeemPreview()">
                        <option value="">-- Pilih Reward --</option>
                        @foreach($rewards->where('is_active', true) as $rw)
                            <option value="{{ $rw->id }}"
                                    data-points="{{ $rw->points_required }}"
                                    data-product="{{ $rw->product ? ($rw->product->name . ' (stok: ' . rtrim(rtrim(number_format((float) $rw->product->stock, 3, ',', '.'), '0'), ',') . ')') : '' }}">
                                {{ $rw->name }} — {{ number_format($rw->points_required) }} Poin
                                @if($rw->quota_remaining !== null) (Kuota: {{ $rw->quota_remaining }}) @endif
                            </option>
                        @endforeach
                    </select>
                    <div class="form-text" id="redeemRewardProductInfo"></div>
                </div>
                <div class="mb-3">
                    <label class="form-label small fw-semibold">Jumlah Penukaran <span class="text-danger">*</span></label>
                    <input type="number" name="quantity" id="redeemQtyInput" class="form-control form-control-sm" value="1" min="1" required oninput="updateRedeemPreview()">
                </div>
                <div class="mb-3">
                    <label class="form-label small fw-semibold">Catatan (Opsional)</label>
                    <input type="text" name="notes" class="form-control form-control-sm" placeholder="Contoh: Diambil di kasir">
                </div>
                <div class="p-3 rounded-3 bg-light border small d-flex justify-content-between align-items-center">
                    <span>Total Poin Dibutuhkan:</span>
                    <strong id="redeemNeededText" class="text-primary">0 Poin</strong>
                </div>
            </div>
            <div class="modal-footer border-top py-2">
                <button type="button" class="btn btn-sm btn-light border rounded-pill px-4" data-bs-dismiss="modal">Batal</button>
                <button type="submit" class="btn btn-sm btn-warning rounded-pill px-4 fw-semibold">
                    <i class="bi bi-check2-circle me-1"></i> Proses &amp; Cetak Bukti
                </button>
            </div>
        </form>
    </div>
</div>

@if($canManageSettings)
    <!-- Modal Tambah Reward -->
    <div class="modal fade" id="addRewardModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <form action="{{ route('loyalty-points.rewards.store') }}" method="POST" class="modal-content rounded-4 border-0 shadow">
                @csrf
                <div class="modal-header border-bottom">
                    <h6 class="modal-title fw-bold mb-0"><i class="bi bi-plus-circle text-primary me-1"></i> Tambah Reward Poin Baru</h6>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
                </div>
                <div class="modal-body">
                    <div class="mb-3">
                        <label class="form-label small fw-semibold">Nama Hadiah / Reward <span class="text-danger">*</span></label>
                        <input type="text" name="name" class="form-control form-control-sm" placeholder="Contoh: Gratis Saus Sambal / Tumbler Eksklusif" required>
                    </div>
                    <div class="row g-2 mb-3">
                        <div class="col-6">
                            <label class="form-label small fw-semibold">Poin Dibutuhkan <span class="text-danger">*</span></label>
                            <input type="number" name="points_required" class="form-control form-control-sm" min="1" value="50" required>
                        </div>
                        <div class="col-6">
                            <label class="form-label small fw-semibold">Kuota Reward (Opsional)</label>
                            <input type="number" name="quota_remaining" class="form-control form-control-sm" min="0" placeholder="Kosong = bebas">
                        </div>
                    </div>
                    <div class="row g-2 mb-3">
                        <div class="col-8">
                            <label class="form-label small fw-semibold">Hubungkan ke Produk Toko (Opsional)</label>
                            <select name="product_id" class="form-select form-select-sm">
                                <option value="">-- Non-Stok (Tidak potong stok) --</option>
                                @foreach($products as $prod)
                                    <option value="{{ $prod->id }}">
                                        {{ $prod->name }} [{{ $prod->sku }}] (stok: {{ rtrim(rtrim(number_format((float) $prod->stock, 3, ',', '.'), '0'), ',') }} {{ $prod->unit?->short_name ?? 'pcs' }})
                                    </option>
                                @endforeach
                            </select>
                            <div class="form-text">Jika dipilih, stok produk otomatis berkurang saat ditukar.</div>
                        </div>
                        <div class="col-4">
                            <label class="form-label small fw-semibold">Qty Produk</label>
                            <input type="number" name="product_qty" class="form-control form-control-sm" step="any" min="0.001" value="1">
                        </div>
                    </div>
                    <div class="mb-3">
                        <label class="form-label small fw-semibold">Deskripsi (Opsional)</label>
                        <input type="text" name="description" class="form-control form-control-sm" placeholder="Keterangan singkat reward...">
                    </div>
                    <div class="form-check form-switch">
                        <input class="form-check-input" type="checkbox" name="is_active" value="1" id="chkNewRewardActive" checked>
                        <label class="form-check-label small" for="chkNewRewardActive">Reward Aktif (bisa ditukar)</label>
                    </div>
                </div>
                <div class="modal-footer border-top py-2">
                    <button type="button" class="btn btn-sm btn-light border rounded-pill px-4" data-bs-dismiss="modal">Batal</button>
                    <button type="submit" class="btn btn-sm btn-primary-custom rounded-pill px-4">Simpan Reward</button>
                </div>
            </form>
        </div>
    </div>

    <!-- Modal Edit Reward -->
    <div class="modal fade" id="editRewardModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <form action="#" method="POST" id="editRewardForm" class="modal-content rounded-4 border-0 shadow">
                @csrf
                @method('PUT')
                <div class="modal-header border-bottom">
                    <h6 class="modal-title fw-bold mb-0"><i class="bi bi-pencil-square text-primary me-1"></i> Edit Reward Poin</h6>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
                </div>
                <div class="modal-body">
                    <div class="mb-3">
                        <label class="form-label small fw-semibold">Nama Hadiah / Reward <span class="text-danger">*</span></label>
                        <input type="text" name="name" id="editRewardName" class="form-control form-control-sm" required>
                    </div>
                    <div class="row g-2 mb-3">
                        <div class="col-6">
                            <label class="form-label small fw-semibold">Poin Dibutuhkan <span class="text-danger">*</span></label>
                            <input type="number" name="points_required" id="editRewardPoints" class="form-control form-control-sm" min="1" required>
                        </div>
                        <div class="col-6">
                            <label class="form-label small fw-semibold">Kuota Reward (Opsional)</label>
                            <input type="number" name="quota_remaining" id="editRewardQuota" class="form-control form-control-sm" min="0" placeholder="Kosong = bebas">
                        </div>
                    </div>
                    <div class="row g-2 mb-3">
                        <div class="col-8">
                            <label class="form-label small fw-semibold">Hubungkan ke Produk Toko (Opsional)</label>
                            <select name="product_id" id="editRewardProductId" class="form-select form-select-sm">
                                <option value="">-- Non-Stok (Tidak potong stok) --</option>
                                @foreach($products as $prod)
                                    <option value="{{ $prod->id }}">
                                        {{ $prod->name }} [{{ $prod->sku }}] (stok: {{ rtrim(rtrim(number_format((float) $prod->stock, 3, ',', '.'), '0'), ',') }} {{ $prod->unit?->short_name ?? 'pcs' }})
                                    </option>
                                @endforeach
                            </select>
                        </div>
                        <div class="col-4">
                            <label class="form-label small fw-semibold">Qty Produk</label>
                            <input type="number" name="product_qty" id="editRewardProductQty" class="form-control form-control-sm" step="any" min="0.001" value="1">
                        </div>
                    </div>
                    <div class="mb-3">
                        <label class="form-label small fw-semibold">Deskripsi (Opsional)</label>
                        <input type="text" name="description" id="editRewardDesc" class="form-control form-control-sm">
                    </div>
                    <div class="form-check form-switch">
                        <input class="form-check-input" type="checkbox" name="is_active" value="1" id="editRewardActive">
                        <label class="form-check-label small" for="editRewardActive">Reward Aktif (bisa ditukar)</label>
                    </div>
                </div>
                <div class="modal-footer border-top py-2">
                    <button type="button" class="btn btn-sm btn-light border rounded-pill px-4" data-bs-dismiss="modal">Batal</button>
                    <button type="submit" class="btn btn-sm btn-primary-custom rounded-pill px-4">Simpan Perubahan</button>
                </div>
            </form>
        </div>
    </div>

    @if($selectedCustomer && $selectedCustomer->points > 0)
        <!-- Modal Reset 1 Pelanggan dari Tab Riwayat -->
        <div class="modal fade" id="resetSingleCustomerHistoryModal" tabindex="-1" aria-hidden="true">
            <div class="modal-dialog modal-dialog-centered">
                <form action="{{ route('loyalty-points.reset-customer', $selectedCustomer->id) }}" method="POST" class="modal-content rounded-4 border-0 shadow">
                    @csrf
                    <div class="modal-header border-bottom">
                        <div>
                            <h6 class="modal-title fw-bold mb-0 text-danger"><i class="bi bi-arrow-counterclockwise me-1"></i> Reset Poin {{ $selectedCustomer->name }}</h6>
                            <small class="text-muted">Saldo saat ini: {{ number_format($selectedCustomer->points) }} Poin</small>
                        </div>
                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
                    </div>
                    <div class="modal-body">
                        <div class="alert alert-danger-subtle bg-danger-subtle border border-danger-subtle small">
                            Saldo poin pelanggan ini akan diubah menjadi <strong>0</strong>. Histori lama tetap tersimpan dan tercatat.
                        </div>
                        <label class="form-label small fw-semibold">Alasan Reset Poin <span class="text-danger">*</span></label>
                        <input type="text" name="reason" class="form-control form-control-sm" placeholder="Contoh: Reset akhir tahun / koreksi saldo" required>
                    </div>
                    <div class="modal-footer border-top py-2">
                        <button type="button" class="btn btn-sm btn-light border rounded-pill px-4" data-bs-dismiss="modal">Batal</button>
                        <button type="submit" class="btn btn-sm btn-danger rounded-pill px-4 fw-semibold">Ya, Reset ke 0</button>
                    </div>
                </form>
            </div>
        </div>
    @endif
@endif
@endsection

@php
    $bulkResetStatsPayload = $bulkResetStats;
@endphp

@push('scripts')
<script>
const bulkResetStatsData = @json($bulkResetStatsPayload);

function openRedeemWithReward(btn) {
    const rwId = btn.getAttribute('data-reward-id');
    const sel = document.getElementById('redeemRewardSelect');
    if (sel) sel.value = rwId;
    updateRedeemPreview();
    bootstrap.Modal.getOrCreateInstance(document.getElementById('redeemRewardModal')).show();
}

function updateRedeemPreview() {
    const custSel = document.getElementById('redeemCustomerSelect');
    const rwSel = document.getElementById('redeemRewardSelect');
    const qtyEl = document.getElementById('redeemQtyInput');
    const neededEl = document.getElementById('redeemNeededText');
    const prodInfoEl = document.getElementById('redeemRewardProductInfo');
    if (!rwSel || !neededEl) return;

    const custOpt = custSel?.options[custSel.selectedIndex];
    const custPts = Number(custOpt?.getAttribute('data-points')) || 0;
    const rwOpt = rwSel.options[rwSel.selectedIndex];
    const rwPts = Number(rwOpt?.getAttribute('data-points')) || 0;
    const prod = rwOpt?.getAttribute('data-product') || '';
    const qty = Math.max(1, Number(qtyEl?.value) || 1);
    const needed = rwPts * qty;

    if (prodInfoEl) {
        prodInfoEl.textContent = prod ? `Stok produk otomatis berkurang dari: ${prod}` : '';
    }
    neededEl.textContent = `${new Intl.NumberFormat('id-ID').format(needed)} Poin`;
    if (custSel && custSel.value) {
        neededEl.className = needed > custPts ? 'text-danger fw-bold' : 'text-success fw-bold';
    } else {
        neededEl.className = 'text-primary fw-bold';
    }
}

function openEditRewardModal(btn) {
    document.getElementById('editRewardForm').action = btn.getAttribute('data-update-url');
    document.getElementById('editRewardName').value = btn.getAttribute('data-name') || '';
    document.getElementById('editRewardPoints').value = btn.getAttribute('data-points') || 1;
    document.getElementById('editRewardProductId').value = btn.getAttribute('data-product-id') || '';
    document.getElementById('editRewardProductQty').value = btn.getAttribute('data-product-qty') || 1;
    document.getElementById('editRewardQuota').value = btn.getAttribute('data-quota') || '';
    document.getElementById('editRewardDesc').value = btn.getAttribute('data-description') || '';
    document.getElementById('editRewardActive').checked = btn.getAttribute('data-active') === '1';
    bootstrap.Modal.getOrCreateInstance(document.getElementById('editRewardModal')).show();
}

function updateBulkResetPreview() {
    const sel = document.getElementById('bulkResetLevelSelect');
    const txt = document.getElementById('bulkResetPreviewText');
    if (!sel || !txt) return;

    const val = sel.value;
    const info = val ? (bulkResetStatsData.by_level?.[val] || { customers: 0, points: 0 }) : (bulkResetStatsData.all || { customers: 0, points: 0 });
    txt.textContent = `Akan me-reset ${info.customers} pelanggan (${new Intl.NumberFormat('id-ID').format(info.points)} poin).`;
}

document.addEventListener('DOMContentLoaded', function () {
    updateBulkResetPreview();

    const modeRadios = document.querySelectorAll('input[name="mode"]');
    if (modeRadios.length === 0) return;

    const sectionAmount = document.getElementById('sectionAmountRules');
    const sectionQty = document.getElementById('sectionQtyRules');
    const chkEnabled = document.getElementById('chkLoyaltyEnabled');
    const inputAmountStep = document.getElementById('inputAmountStep');
    const inputAmountPoints = document.getElementById('inputAmountPoints');
    const inputQtyStep = document.getElementById('inputQtyStep');
    const inputQtyPoints = document.getElementById('inputQtyPoints');
    const inputMinPurchase = document.getElementById('inputMinPurchase');
    const simAmount = document.getElementById('simAmount');
    const simQty = document.getElementById('simQty');
    const simResultTotal = document.getElementById('simResultTotal');
    const simResultBreakdown = document.getElementById('simResultBreakdown');

    function getSelectedMode() {
        const checked = document.querySelector('input[name="mode"]:checked');
        return checked ? checked.value : 'amount';
    }

    function syncModeUI() {
        const mode = getSelectedMode();
        document.querySelectorAll('.mode-card').forEach(card => {
            const radio = card.querySelector('input[name="mode"]');
            const active = radio && radio.checked;
            card.classList.toggle('border-primary', active);
            card.classList.toggle('bg-primary-subtle', active);
            card.classList.toggle('border-light-subtle', !active);
            card.classList.toggle('bg-white', !active);
        });

        if (sectionAmount) {
            sectionAmount.classList.toggle('d-none', mode === 'qty');
        }
        if (sectionQty) {
            sectionQty.classList.toggle('d-none', mode === 'amount');
        }

        updateSimulation();
    }

    function updateSimulation() {
        const enabled = chkEnabled ? chkEnabled.checked : true;
        const mode = getSelectedMode();
        const amountStep = Math.max(1, Number(inputAmountStep?.value) || 10000);
        const amountPts = Math.max(0, Math.floor(Number(inputAmountPoints?.value) || 0));
        const qtyStep = Math.max(0.001, Number(inputQtyStep?.value) || 1);
        const qtyPts = Math.max(0, Math.floor(Number(inputQtyPoints?.value) || 0));
        const minPurchase = Math.max(0, Number(inputMinPurchase?.value) || 0);
        const testAmount = Math.max(0, Number(simAmount?.value) || 0);
        const testQty = Math.max(0, Number(simQty?.value) || 0);

        if (!enabled) {
            simResultTotal.textContent = '0';
            simResultBreakdown.textContent = 'Program poin sedang nonaktif.';
            return;
        }

        if (minPurchase > 0 && testAmount < minPurchase) {
            simResultTotal.textContent = '0';
            simResultBreakdown.textContent = `Di bawah minimal belanja Rp ${new Intl.NumberFormat('id-ID').format(minPurchase)}.`;
            return;
        }

        let fromAmount = 0;
        let fromQty = 0;
        const parts = [];

        if (mode === 'amount' || mode === 'combined') {
            fromAmount = Math.floor(testAmount / amountStep) * amountPts;
            parts.push(`Nominal: ${fromAmount} poin`);
        }
        if (mode === 'qty' || mode === 'combined') {
            fromQty = Math.floor((testQty + 1e-9) / qtyStep) * qtyPts;
            parts.push(`Qty: ${fromQty} poin`);
        }

        simResultTotal.textContent = new Intl.NumberFormat('id-ID').format(fromAmount + fromQty);
        simResultBreakdown.textContent = parts.join(' + ');
    }

    modeRadios.forEach(r => r.addEventListener('change', syncModeUI));
    [chkEnabled, inputAmountStep, inputAmountPoints, inputQtyStep, inputQtyPoints, inputMinPurchase, simAmount, simQty].forEach(el => {
        if (el) {
            el.addEventListener('input', updateSimulation);
            el.addEventListener('change', updateSimulation);
        }
    });

    syncModeUI();
});
</script>
@endpush
