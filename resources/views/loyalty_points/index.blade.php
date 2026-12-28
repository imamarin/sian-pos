@extends('layouts.app')

@section('title', 'Pengaturan & Riwayat Poin Loyalitas')

@section('content')
<div class="container-fluid px-0">
    <div class="d-flex flex-column flex-md-row justify-content-between align-items-md-center gap-3 mb-4">
        <div>
            <h4 class="fw-bold mb-1"><i class="bi bi-star-fill text-warning me-2"></i>Pengaturan &amp; Riwayat Poin Loyalitas</h4>
            <p class="text-muted small mb-0">Atur cara perolehan poin pelanggan (nominal pembelian, qty barang, atau kombinasi) serta pantau riwayat penambahan &amp; pengurangan retur</p>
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
            <a class="nav-link fw-semibold {{ $activeTab === 'settings' ? 'active' : '' }}"
               href="{{ route('loyalty-points.index', ['tab' => 'settings']) }}">
                <i class="bi bi-sliders me-1"></i> Pengaturan Poin
            </a>
        </li>
        <li class="nav-item" role="presentation">
            <a class="nav-link fw-semibold {{ $activeTab === 'history' ? 'active' : '' }}"
               href="{{ route('loyalty-points.index', ['tab' => 'history']) }}">
                <i class="bi bi-clock-history me-1"></i> Riwayat Perolehan &amp; Retur Poin
                @if($summary['total_records'] > 0)
                    <span class="badge bg-primary-subtle text-primary rounded-pill ms-1">{{ number_format($summary['total_records']) }}</span>
                @endif
            </a>
        </li>
    </ul>

    @if($activeTab === 'settings')
        <div class="row g-4">
            <!-- Form Pengaturan -->
            <div class="col-12 col-lg-8">
                @php
                    $canEditLoyaltySettings = auth()->user()->hasPermission('settings.manage');
                @endphp
                <form action="{{ route('loyalty-points.update') }}" method="POST" class="card card-custom p-4" id="loyaltySettingsForm">
                    @csrf
                    @if(!$canEditLoyaltySettings)
                        <div class="alert alert-secondary py-2 px-3 small mb-3">
                            <i class="bi bi-lock-fill me-1"></i> Mode <strong>Lihat Saja</strong>. Hanya role dengan izin <code>settings.manage</code> yang dapat mengubah aturan poin.
                        </div>
                    @endif
                    <fieldset {{ $canEditLoyaltySettings ? '' : 'disabled' }}>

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
                                <label class="card h-100 p-3 border-2 cursor-pointer mode-card {{ $selectedMode === 'amount' ? 'border-primary bg-primary-subtle' : 'border-light-subtle bg-white' }}" style="cursor: pointer;">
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
                                <label class="card h-100 p-3 border-2 cursor-pointer mode-card {{ $selectedMode === 'qty' ? 'border-primary bg-primary-subtle' : 'border-light-subtle bg-white' }}" style="cursor: pointer;">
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
                                <label class="card h-100 p-3 border-2 cursor-pointer mode-card {{ $selectedMode === 'combined' ? 'border-primary bg-primary-subtle' : 'border-light-subtle bg-white' }}" style="cursor: pointer;">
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

                    <!-- Info Ketentuan -->
                    <div class="alert alert-info-subtle bg-info-subtle border border-info-subtle small mb-4">
                        <div class="fw-semibold text-dark mb-1"><i class="bi bi-info-circle-fill text-info-emphasis me-1"></i>Ketentuan Otomatis yang Berlaku:</div>
                        <ul class="mb-0 ps-3 text-muted">
                            <li>Berlaku untuk seluruh pelanggan terdaftar (member), termasuk transaksi <strong>Kasbon / Hutang</strong>.</li>
                            <li><strong>Pelanggan Umum (Walk-in)</strong> tidak memperoleh poin loyalitas.</li>
                            <li>Setiap kali terjadi <strong>Retur Penjualan</strong>, poin pelanggan otomatis dikurangi secara proporsional berdasarkan histori nota asal (saldo tidak akan menjadi minus).</li>
                            <li>Perubahan aturan hanya berlaku untuk <strong>transaksi baru</strong> setelah pengaturan disimpan.</li>
                        </ul>
                    </div>

                    @if($canEditLoyaltySettings)
                        <div class="d-flex justify-content-end">
                            <button type="submit" class="btn btn-primary-custom rounded-pill px-4">
                                <i class="bi bi-save me-1"></i> Simpan Pengaturan Poin
                            </button>
                        </div>
                    @endif
                    </fieldset>
                </form>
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
        <!-- TAB RIWAYAT PEROLEHAN & PENGURANGAN POIN -->
        @if($selectedCustomer)
            <div class="alert alert-warning-subtle bg-warning-subtle border border-warning-subtle d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3 small">
                <div>
                    <i class="bi bi-person-check-fill text-warning-emphasis me-1"></i>
                    Menampilkan riwayat poin untuk <strong>{{ $selectedCustomer->name }}</strong>
                    <span class="font-monospace text-muted">({{ $selectedCustomer->code }})</span>
                    &bull; Saldo Poin Saat Ini: <strong class="text-dark">{{ number_format($selectedCustomer->points) }} Poin</strong>
                </div>
                <a href="{{ route('loyalty-points.index', ['tab' => 'history']) }}" class="btn btn-sm btn-light border rounded-pill px-3">
                    <i class="bi bi-x-circle me-1"></i> Tampilkan Semua Pelanggan
                </a>
            </div>
        @endif

        <!-- KPI Ringkasan -->
        <div class="row g-3 mb-4">
            <div class="col-6 col-md-3">
                <div class="card card-custom p-3 bg-white border-start border-4 border-success">
                    <small class="text-muted d-block">Total Poin Diperoleh</small>
                    <h4 class="fw-bold text-success mb-0">+{{ number_format($summary['total_earned']) }} Poin</h4>
                </div>
            </div>
            <div class="col-6 col-md-3">
                <div class="card card-custom p-3 bg-white border-start border-4 border-danger">
                    <small class="text-muted d-block">Pengurangan Retur</small>
                    <h4 class="fw-bold text-danger mb-0">-{{ number_format($summary['total_returned']) }} Poin</h4>
                </div>
            </div>
            <div class="col-6 col-md-3">
                <div class="card card-custom p-3 bg-white border-start border-4 border-primary">
                    <small class="text-muted d-block">Poin Bersih (Sesuai Filter)</small>
                    <h4 class="fw-bold text-primary mb-0">{{ number_format($summary['net_points']) }} Poin</h4>
                </div>
            </div>
            <div class="col-6 col-md-3">
                <div class="card card-custom p-3 bg-white border-start border-4 border-warning">
                    <small class="text-muted d-block">Jumlah Aktivitas Tercatat</small>
                    <h4 class="fw-bold text-dark mb-0">{{ number_format($summary['total_records']) }} Log</h4>
                </div>
            </div>
        </div>

        <!-- Filter Bar -->
        <div class="card card-custom p-3 mb-4">
            <form method="GET" action="{{ route('loyalty-points.index') }}" class="row g-2 align-items-end">
                <input type="hidden" name="tab" value="history">
                <div class="col-12 col-md-3">
                    <label class="form-label small text-muted">Cari (Nama, Kode, Nota, Retur)</label>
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
                            <th style="width: 145px;">Tanggal &amp; Jam</th>
                            <th style="width: 180px;">Pelanggan</th>
                            <th style="width: 115px;" class="text-center">Tipe</th>
                            <th style="width: 155px;">Referensi</th>
                            <th>Dasar / Keterangan</th>
                            <th style="width: 95px;" class="text-end">Poin</th>
                            <th style="width: 125px;" class="text-center">Saldo Poin</th>
                            <th style="width: 115px;">Petugas</th>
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
                                    @else
                                        <span class="badge bg-secondary-subtle text-secondary border">Penyesuaian</span>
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
                                    @if(!$h->sale && !$h->saleReturn)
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
                                    Belum ada riwayat perolehan atau pengurangan poin loyalitas.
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
@endsection

@push('scripts')
<script>
document.addEventListener('DOMContentLoaded', function () {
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
