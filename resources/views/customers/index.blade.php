@extends('layouts.app')

@section('title', 'Data Pelanggan')

@section('content')
@php
    $levelsList = $memberLevels ?? \App\Models\MemberLevel::allOrdered();
    $levelsMap = $levelsList->keyBy('slug');
@endphp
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
            <h4 class="fw-bold mb-1">Data Pelanggan & Member</h4>
            <p class="text-muted small mb-0">Kelola database pembeli, level keanggotaan, kode level otomatis, dan akumulasi poin loyalitas</p>
        </div>
        <div class="d-flex gap-2">
            <a href="{{ route('member-levels.index') }}" class="btn btn-outline-primary rounded-pill px-3 d-flex align-items-center gap-1">
                <i class="bi bi-award-fill"></i> Kelola Level Member
            </a>
            <button type="button" class="btn btn-primary-custom" data-bs-toggle="modal" data-bs-target="#addCustomerModal">
                <i class="bi bi-person-plus-fill me-1"></i> Tambah Pelanggan Baru
            </button>
        </div>
    </div>

    <!-- Search Toolbar -->
    <div class="card card-custom p-3 mb-4">
        <form method="GET" action="{{ route('customers.index') }}" class="row g-2">
            <div class="col-12 col-md-7">
                <div class="input-group">
                    <span class="input-group-text bg-light border-end-0 text-muted"><i class="bi bi-search"></i></span>
                    <input type="text" name="search" class="form-control border-start-0" placeholder="Cari nama pelanggan, nomor HP, kode (REG/RSL/DPR)..." value="{{ request('search') }}">
                </div>
            </div>
            <div class="col-12 col-md-3">
                <select name="member_level" class="form-select" onchange="this.form.submit()">
                    <option value="">Semua Level Member</option>
                    @foreach($levelsList as $lvl)
                        <option value="{{ $lvl->slug }}" {{ request('member_level') === $lvl->slug ? 'selected' : '' }}>
                            {{ $lvl->name }} ({{ $lvl->code_prefix }})
                        </option>
                    @endforeach
                </select>
            </div>
            <div class="col-12 col-md-2 d-flex gap-2">
                <button type="submit" class="btn btn-primary-custom w-100">Cari</button>
                @if(request('search') || request('member_level'))
                    <a href="{{ route('customers.index') }}" class="btn btn-light border"><i class="bi bi-arrow-counterclockwise"></i></a>
                @endif
            </div>
        </form>
    </div>

    <div class="card card-custom">
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0">
                <thead class="table-light">
                    <tr>
                        <th style="width: 50px;">#</th>
                        <th>Kode</th>
                        <th>Nama Pelanggan</th>
                        <th>No. WhatsApp / HP</th>
                        <th>Email</th>
                        <th class="text-center">Level Member</th>
                        <th class="text-center">Poin Loyalitas</th>
                        <th class="text-center">Total Belanja</th>
                        <th class="text-center" style="width: 130px;">Aksi</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($customers as $index => $cust)
                        <tr>
                            <td>{{ $customers->firstItem() + $index }}</td>
                            <td><span class="badge bg-light text-dark border font-monospace">{{ $cust->code }}</span></td>
                            <td>
                                <div class="fw-bold text-dark">{{ $cust->name }}</div>
                                <small class="text-muted">{{ Str::limit($cust->address ?? '-', 35) }}</small>
                            </td>
                            <td>
                                @if($cust->phone && $cust->phone !== '-')
                                    <a href="https://wa.me/{{ preg_replace('/[^0-9]/', '', $cust->phone) }}" target="_blank" class="text-decoration-none text-success">
                                        <i class="bi bi-whatsapp me-1"></i>{{ $cust->phone }}
                                    </a>
                                @else
                                    <span class="text-muted">-</span>
                                @endif
                            </td>
                            <td>{{ $cust->email ?? '-' }}</td>
                            <td class="text-center">
                                @php
                                    $rawLvl = strtolower((string) $cust->member_level);
                                    if ($rawLvl === 'silver') $rawLvl = 'reseller';
                                    if (in_array($rawLvl, ['gold', 'platinum'])) $rawLvl = 'dapur';
                                    $lvlObj = $levelsMap->get($rawLvl);
                                @endphp
                                @if($lvlObj)
                                    <span class="badge {{ $lvlObj->badge_class }} px-3 py-1">{{ $lvlObj->name }}</span>
                                @else
                                    <span class="badge bg-light text-dark border px-3 py-1 text-capitalize">{{ $cust->member_level }}</span>
                                @endif
                            </td>
                            <td class="text-center">
                                <a href="{{ route('loyalty-points.index', ['tab' => 'history', 'customer_id' => $cust->id]) }}"
                                   class="badge bg-warning-subtle text-warning border border-warning-subtle rounded-pill px-3 py-1 text-decoration-none d-inline-flex align-items-center gap-1"
                                   title="Klik untuk melihat riwayat poin {{ $cust->name }}">
                                    <i class="bi bi-star-fill"></i>{{ number_format($cust->points) }} Poin
                                </a>
                            </td>
                            <td class="text-center">
                                <a href="{{ route('sales.index', ['search' => $cust->name]) }}"
                                   class="badge bg-primary-subtle text-primary border border-primary-subtle rounded-pill px-3 py-1 text-decoration-none d-inline-flex align-items-center gap-1"
                                   title="Klik untuk melihat riwayat transaksi {{ $cust->name }}">
                                    {{ $cust->sales_count }} Transaksi <i class="bi bi-arrow-right-short"></i>
                                </a>
                            </td>
                            <td class="text-center">
                                <div class="btn-group btn-group-sm">
                                    @if($cust->points > 0)
                                        <button type="button"
                                                class="btn btn-light border"
                                                title="Tukar Poin {{ $cust->name }}"
                                                data-customer-id="{{ $cust->id }}"
                                                data-customer-name="{{ $cust->name }}"
                                                data-customer-points="{{ (int) $cust->points }}"
                                                onclick="openCustomerRedeemModal(this)">
                                            <i class="bi bi-gift-fill text-warning"></i>
                                        </button>
                                        @if(auth()->user()->hasPermission('settings.manage'))
                                            <button type="button"
                                                    class="btn btn-light border"
                                                    title="Reset Poin {{ $cust->name }}"
                                                    data-reset-url="{{ route('loyalty-points.reset-customer', $cust->id) }}"
                                                    data-customer-name="{{ $cust->name }}"
                                                    data-customer-points="{{ (int) $cust->points }}"
                                                    onclick="openCustomerResetPointModal(this)">
                                                <i class="bi bi-arrow-counterclockwise text-danger"></i>
                                            </button>
                                        @endif
                                    @endif
                                    <button type="button" class="btn btn-light border" data-bs-toggle="modal" data-bs-target="#editCustModal{{ $cust->id }}" title="Edit">
                                        <i class="bi bi-pencil-square text-primary"></i>
                                    </button>
                                    @if($cust->code !== 'CUST-001')
                                        <form action="{{ route('customers.destroy', $cust->id) }}" method="POST" onsubmit="return confirm('Hapus pelanggan {{ $cust->name }}?')">
                                            @csrf
                                            @method('DELETE')
                                            <button type="submit" class="btn btn-light border" title="Hapus">
                                                <i class="bi bi-trash text-danger"></i>
                                            </button>
                                        </form>
                                    @endif
                                </div>

                                <!-- Modal Edit Pelanggan -->
                                <div class="modal fade text-start" id="editCustModal{{ $cust->id }}" tabindex="-1" aria-hidden="true">
                                    <div class="modal-dialog modal-dialog-centered">
                                        <div class="modal-content rounded-4 border-0 shadow">
                                            <form action="{{ route('customers.update', $cust->id) }}" method="POST">
                                                @csrf
                                                @method('PUT')
                                                <div class="modal-header border-0">
                                                    <h5 class="modal-title fw-bold">Edit Pelanggan</h5>
                                                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                                                </div>
                                                <div class="modal-body">
                                                    <div class="mb-3">
                                                        <label class="form-label small fw-semibold">Nama Pelanggan <span class="text-danger">*</span></label>
                                                        <input type="text" name="name" class="form-control" value="{{ $cust->name }}" required>
                                                    </div>
                                                    <div class="row g-2 mb-3">
                                                        <div class="col-6">
                                                            <label class="form-label small fw-semibold">No. WhatsApp / HP</label>
                                                            <input type="text" name="phone" class="form-control" value="{{ $cust->phone }}">
                                                        </div>
                                                        <div class="col-6">
                                                            <label class="form-label small fw-semibold">Level Member</label>
                                                            <select name="member_level" class="form-select">
                                                                @foreach($levelsList as $lvl)
                                                                    <option value="{{ $lvl->slug }}" {{ $rawLvl === $lvl->slug ? 'selected' : '' }}>
                                                                        {{ $lvl->name }} ({{ $lvl->code_prefix }})
                                                                    </option>
                                                                @endforeach
                                                            </select>
                                                        </div>
                                                    </div>
                                                    <div class="mb-3">
                                                        <label class="form-label small fw-semibold">Alamat Email</label>
                                                        <input type="email" name="email" class="form-control" value="{{ $cust->email }}">
                                                    </div>
                                                    <div class="mb-3">
                                                        <label class="form-label small fw-semibold">Alamat Tempat Tinggal</label>
                                                        <textarea name="address" class="form-control" rows="2">{{ $cust->address }}</textarea>
                                                    </div>
                                                </div>
                                                <div class="modal-footer border-0">
                                                    <button type="button" class="btn btn-light rounded-pill px-4" data-bs-dismiss="modal">Batal</button>
                                                    <button type="submit" class="btn btn-primary-custom">Simpan Perubahan</button>
                                                </div>
                                            </form>
                                        </div>
                                    </div>
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="9" class="text-center py-5 text-muted">Belum ada pelanggan terdaftar.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if($customers->hasPages())
            <div class="p-3 border-top">
                {{ $customers->links() }}
            </div>
        @endif
    </div>
</div>

<!-- Modal Tambah Pelanggan -->
<div class="modal fade" id="addCustomerModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content rounded-4 border-0 shadow">
            <form action="{{ route('customers.store') }}" method="POST">
                @csrf
                <div class="modal-header border-0">
                    <h5 class="modal-title fw-bold">Tambah Pelanggan Baru</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <div class="mb-3">
                        <label class="form-label small fw-semibold">Nama Lengkap <span class="text-danger">*</span></label>
                        <input type="text" name="name" class="form-control" placeholder="Nama pelanggan..." required>
                    </div>
                    <div class="row g-2 mb-3">
                        <div class="col-6">
                            <label class="form-label small fw-semibold">No. WhatsApp / HP</label>
                            <input type="text" name="phone" class="form-control" placeholder="08xxxxxxxx">
                        </div>
                        <div class="col-6">
                            <label class="form-label small fw-semibold">Level Member</label>
                            <select name="member_level" class="form-select">
                                @foreach($levelsList as $lvl)
                                    <option value="{{ $lvl->slug }}">
                                        {{ $lvl->name }} ({{ $lvl->code_prefix }})
                                    </option>
                                @endforeach
                            </select>
                        </div>
                    </div>
                    <div class="mb-3">
                        <label class="form-label small fw-semibold">Alamat Email</label>
                        <input type="email" name="email" class="form-control" placeholder="email@gmail.com">
                    </div>
                    <div class="mb-3">
                        <label class="form-label small fw-semibold">Alamat Tempat Tinggal</label>
                        <textarea name="address" class="form-control" rows="2" placeholder="Alamat pelanggan..."></textarea>
                    </div>
                </div>
                <div class="modal-footer border-0">
                    <button type="button" class="btn btn-light rounded-pill px-4" data-bs-dismiss="modal">Batal</button>
                    <button type="submit" class="btn btn-primary-custom">Simpan Pelanggan</button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- Modal Tukar Poin dari Data Pelanggan -->
<div class="modal fade" id="custRedeemPointModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <form action="{{ route('loyalty-points.redeem') }}" method="POST" class="modal-content rounded-4 border-0 shadow">
            @csrf
            <input type="hidden" name="customer_id" id="custRedeemCustomerId">
            <div class="modal-header border-bottom">
                <div>
                    <h6 class="modal-title fw-bold mb-0"><i class="bi bi-gift-fill text-warning me-1"></i> Tukar Poin Pelanggan</h6>
                    <small class="text-muted" id="custRedeemCustomerMeta">-</small>
                </div>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
            </div>
            <div class="modal-body">
                @if(($pointRewards ?? collect())->isEmpty())
                    <div class="alert alert-warning small mb-0">
                        Belum ada katalog reward aktif. Tambahkan hadiah terlebih dahulu di menu <a href="{{ route('loyalty-points.index', ['tab' => 'rewards']) }}" class="fw-semibold">Poin &amp; Reward</a>.
                    </div>
                @else
                    <div class="mb-3">
                        <label class="form-label small fw-semibold">Pilih Hadiah / Reward <span class="text-danger">*</span></label>
                        <select name="point_reward_id" id="custRedeemRewardSelect" class="form-select form-select-sm" required onchange="updateCustRedeemCalc()">
                            <option value="">-- Pilih Reward --</option>
                            @foreach($pointRewards as $rw)
                                <option value="{{ $rw->id }}"
                                        data-points="{{ $rw->points_required }}"
                                        data-quota="{{ $rw->quota_remaining ?? '' }}"
                                        data-product="{{ $rw->product ? ($rw->product->name . ' (stok: ' . (float) $rw->product->stock . ')') : '' }}">
                                    {{ $rw->name }} — {{ number_format($rw->points_required) }} Poin
                                    @if($rw->quota_remaining !== null) (Kuota: {{ $rw->quota_remaining }}) @endif
                                </option>
                            @endforeach
                        </select>
                        <div class="form-text" id="custRedeemProductInfo"></div>
                    </div>
                    <div class="mb-3">
                        <label class="form-label small fw-semibold">Jumlah Penukaran <span class="text-danger">*</span></label>
                        <input type="number" name="quantity" id="custRedeemQty" class="form-control form-control-sm" value="1" min="1" required oninput="updateCustRedeemCalc()">
                    </div>
                    <div class="mb-3">
                        <label class="form-label small fw-semibold">Catatan (Opsional)</label>
                        <input type="text" name="notes" class="form-control form-control-sm" placeholder="Contoh: Diambil langsung di kasir">
                    </div>
                    <div class="p-2 px-3 rounded-3 bg-light border d-flex justify-content-between align-items-center small">
                        <span>Total Poin Dibutuhkan:</span>
                        <strong id="custRedeemTotalText" class="text-primary">0 Poin</strong>
                    </div>
                @endif
            </div>
            <div class="modal-footer border-top py-2">
                <button type="button" class="btn btn-sm btn-light border rounded-pill px-4" data-bs-dismiss="modal">Batal</button>
                @if(($pointRewards ?? collect())->isNotEmpty())
                    <button type="submit" class="btn btn-sm btn-warning rounded-pill px-4 fw-semibold">
                        <i class="bi bi-check2-circle me-1"></i> Proses Penukaran
                    </button>
                @endif
            </div>
        </form>
    </div>
</div>

@if(auth()->user()->hasPermission('settings.manage'))
    <!-- Modal Reset Poin 1 Pelanggan -->
    <div class="modal fade" id="custResetPointModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <form action="#" method="POST" id="custResetPointForm" class="modal-content rounded-4 border-0 shadow">
                @csrf
                <div class="modal-header border-bottom">
                    <div>
                        <h6 class="modal-title fw-bold mb-0 text-danger"><i class="bi bi-arrow-counterclockwise me-1"></i> Reset Poin Pelanggan</h6>
                        <small class="text-muted" id="custResetPointMeta">-</small>
                    </div>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
                </div>
                <div class="modal-body">
                    <div class="alert alert-danger-subtle bg-danger-subtle border border-danger-subtle small">
                        Seluruh saldo poin pelanggan ini akan diubah menjadi <strong>0</strong>. Histori lama tetap tersimpan dan aktivitas reset akan tercatat.
                    </div>
                    <div class="mb-2">
                        <label class="form-label small fw-semibold">Alasan Reset Poin <span class="text-danger">*</span></label>
                        <input type="text" name="reason" class="form-control form-control-sm" placeholder="Contoh: Reset akhir tahun / koreksi saldo" required>
                    </div>
                </div>
                <div class="modal-footer border-top py-2">
                    <button type="button" class="btn btn-sm btn-light border rounded-pill px-4" data-bs-dismiss="modal">Batal</button>
                    <button type="submit" class="btn btn-sm btn-danger rounded-pill px-4 fw-semibold">Ya, Reset ke 0</button>
                </div>
            </form>
        </div>
    </div>
@endif

@push('scripts')
<script>
let activeCustBalance = 0;

function openCustomerRedeemModal(btn) {
    const id = btn.getAttribute('data-customer-id');
    const name = btn.getAttribute('data-customer-name');
    activeCustBalance = Number(btn.getAttribute('data-customer-points')) || 0;

    document.getElementById('custRedeemCustomerId').value = id;
    document.getElementById('custRedeemCustomerMeta').textContent = `${name} • Saldo: ${new Intl.NumberFormat('id-ID').format(activeCustBalance)} Poin`;
    const sel = document.getElementById('custRedeemRewardSelect');
    if (sel) sel.value = '';
    const qty = document.getElementById('custRedeemQty');
    if (qty) qty.value = 1;
    updateCustRedeemCalc();
    bootstrap.Modal.getOrCreateInstance(document.getElementById('custRedeemPointModal')).show();
}

function updateCustRedeemCalc() {
    const sel = document.getElementById('custRedeemRewardSelect');
    const qtyEl = document.getElementById('custRedeemQty');
    const infoEl = document.getElementById('custRedeemProductInfo');
    const totalEl = document.getElementById('custRedeemTotalText');
    if (!sel || !totalEl) return;

    const opt = sel.options[sel.selectedIndex];
    const pts = Number(opt?.getAttribute('data-points')) || 0;
    const prod = opt?.getAttribute('data-product') || '';
    const qty = Math.max(1, Number(qtyEl?.value) || 1);
    const needed = pts * qty;

    if (infoEl) {
        infoEl.textContent = prod ? `Stok produk otomatis berkurang dari: ${prod}` : '';
    }
    totalEl.textContent = `${new Intl.NumberFormat('id-ID').format(needed)} Poin`;
    totalEl.className = needed > activeCustBalance ? 'text-danger fw-bold' : 'text-success fw-bold';
}

function openCustomerResetPointModal(btn) {
    const form = document.getElementById('custResetPointForm');
    if (!form) return;
    form.action = btn.getAttribute('data-reset-url');
    const name = btn.getAttribute('data-customer-name');
    const pts = Number(btn.getAttribute('data-customer-points')) || 0;
    document.getElementById('custResetPointMeta').textContent = `${name} • Saldo saat ini: ${new Intl.NumberFormat('id-ID').format(pts)} Poin`;
    bootstrap.Modal.getOrCreateInstance(document.getElementById('custResetPointModal')).show();
}
</script>
@endpush
@endsection
