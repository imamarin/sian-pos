@extends('layouts.app')

@section('title', 'Buat Transaksi Sewa Grill')

@section('content')
<div class="container-fluid px-0">
    <div class="d-flex justify-content-between align-items-center mb-4">
        <div>
            <h4 class="fw-bold mb-1"><i class="bi bi-plus-circle text-primary me-2"></i>Buat Transaksi Sewa Grill Baru</h4>
            <p class="text-muted small mb-0">Pilih sewa alat saja atau sistem paket (isi &amp; harga paket terkunci otomatis sesuai master).</p>
        </div>
        <a href="{{ route('rentals.index') }}" class="btn btn-light border btn-sm rounded-pill px-3">
            <i class="bi bi-arrow-left me-1"></i> Kembali
        </a>
    </div>

    <form action="{{ route('rentals.store') }}" method="POST" id="createRentalForm">
        @csrf
        <div class="row g-4">
            <div class="col-12 col-lg-8">
                <!-- Tipe Sewa -->
                <div class="card card-custom p-4 mb-4">
                    <h6 class="fw-bold mb-3">1. Pilih Jenis Penyewaan</h6>
                    <div class="row g-2 mb-3">
                        <div class="col-6">
                            <label class="card p-3 border-2 rental-type-card border-primary bg-primary-subtle" style="cursor: pointer;">
                                <div class="d-flex align-items-center gap-2">
                                    <input type="radio" class="form-check-input m-0" name="type" value="package" checked onchange="syncRentalType()">
                                    <div>
                                        <div class="fw-bold small text-dark"><i class="bi bi-box2-heart text-primary me-1"></i>Sistem Paket</div>
                                        <small class="text-muted">Alat + Bahan + Jasa (Terkunci)</small>
                                    </div>
                                </div>
                            </label>
                        </div>
                        <div class="col-6">
                            <label class="card p-3 border-2 rental-type-card border-light-subtle bg-white" style="cursor: pointer;">
                                <div class="d-flex align-items-center gap-2">
                                    <input type="radio" class="form-check-input m-0" name="type" value="equipment_only" onchange="syncRentalType()">
                                    <div>
                                        <div class="fw-bold small text-dark"><i class="bi bi-fire text-danger me-1"></i>Sewa Alat Saja</div>
                                        <small class="text-muted">Tanpa bahan / jasa paket</small>
                                    </div>
                                </div>
                            </label>
                        </div>
                    </div>

                    <!-- Section Paket -->
                    <div id="sectionPackage">
                        <label class="form-label small fw-semibold">Pilih Paket Sewa <span class="text-danger">*</span></label>
                        <select name="rental_package_id" id="rentalPackageSelect" class="form-select form-select-sm mb-3" onchange="renderSelectedPackage()">
                            <option value="">-- Pilih Paket Sewa Grill --</option>
                            @foreach($packages as $pkg)
                                <option value="{{ $pkg->id }}">
                                    {{ $pkg->name }} — Rp {{ number_format($pkg->total_price, 0, ',', '.') }}
                                </option>
                            @endforeach
                        </select>
                        <div id="selectedPackageDetail" class="d-none border rounded-3 p-3 bg-light small"></div>
                    </div>

                    <!-- Section Alat Saja -->
                    <div id="sectionEquipmentOnly" class="d-none">
                        <div class="d-flex justify-content-between align-items-center mb-2">
                            <label class="form-label small fw-semibold mb-0">Pilih Alat Grill</label>
                            <button type="button" class="btn btn-sm btn-outline-primary rounded-pill px-3" onclick="addEqRow()">
                                <i class="bi bi-plus-circle me-1"></i> Tambah Alat
                            </button>
                        </div>
                        <div id="eqRowsWrap"></div>
                    </div>
                </div>

                <!-- Data Penyewa & Jadwal -->
                <div class="card card-custom p-4">
                    <h6 class="fw-bold mb-3">2. Data Pelanggan &amp; Jadwal Sewa</h6>
                    <div class="row g-3">
                        <div class="col-12 col-md-6">
                            <label class="form-label small fw-semibold">Pilih Member Terdaftar (Opsional)</label>
                            <select name="customer_id" id="rentalCustomerSelect" class="form-select form-select-sm" onchange="fillCustomerInfo()">
                                <option value="">-- Pelanggan Umum / Non-Member --</option>
                                @foreach($customers as $c)
                                    <option value="{{ $c->id }}" data-name="{{ $c->name }}" data-phone="{{ $c->phone }}">
                                        {{ $c->name }} ({{ $c->code }})
                                    </option>
                                @endforeach
                            </select>
                        </div>
                        <div class="col-12 col-md-6">
                            <label class="form-label small fw-semibold">Nama Penyewa</label>
                            <input type="text" name="customer_name" id="rentalCustomerName" class="form-control form-control-sm" placeholder="Otomatis dari member atau ketik nama...">
                        </div>
                        <div class="col-12 col-md-6">
                            <label class="form-label small fw-semibold">No. WhatsApp / HP</label>
                            <input type="text" name="customer_phone" id="rentalCustomerPhone" class="form-control form-control-sm" placeholder="08xxxxxxxx">
                        </div>
                        <div class="col-12 col-md-6">
                            <label class="form-label small fw-semibold">Durasi Sewa (Hari)</label>
                            <input type="number" name="duration_days" id="rentalDurationDays" class="form-control form-control-sm" min="1" value="1" oninput="recalcRentalSummary()" required>
                        </div>
                        <div class="col-12 col-md-6">
                            <label class="form-label small fw-semibold">Tanggal &amp; Jam Sewa / Ambil <span class="text-danger">*</span></label>
                            <input type="datetime-local" name="rental_date" class="form-control form-control-sm" value="{{ now()->format('Y-m-d\TH:i') }}" required>
                        </div>
                        <div class="col-12 col-md-6">
                            <label class="form-label small fw-semibold">Rencana Kembali <span class="text-danger">*</span></label>
                            <input type="datetime-local" name="due_date" class="form-control form-control-sm" value="{{ now()->addDay()->format('Y-m-d\TH:i') }}" required>
                        </div>
                        <div class="col-12">
                            <label class="form-label small fw-semibold">Alamat / Lokasi Acara (Opsional)</label>
                            <textarea name="event_address" class="form-control form-control-sm" rows="2"></textarea>
                        </div>
                        <div class="col-12">
                            <label class="form-label small fw-semibold">Catatan Tambahan</label>
                            <input type="text" name="notes" class="form-control form-control-sm" placeholder="Catatan sewa...">
                        </div>
                    </div>
                </div>
            </div>

            <!-- Ringkasan Pembayaran -->
            <div class="col-12 col-lg-4">
                <div class="card card-custom p-4 sticky-top" style="top: 84px;">
                    <h6 class="fw-bold mb-3"><i class="bi bi-wallet2 text-primary me-1"></i> Ringkasan &amp; Pembayaran</h6>

                    <div class="border rounded-3 p-3 bg-light small mb-3">
                        <div class="d-flex justify-content-between mb-1">
                            <span class="text-success">Bahan (Masuk Penjualan)</span>
                            <strong class="text-success" id="sumMaterial">Rp 0</strong>
                        </div>
                        <div class="d-flex justify-content-between mb-1">
                            <span class="text-primary">Sewa Alat (Terpisah)</span>
                            <strong class="text-primary" id="sumRentalFee">Rp 0</strong>
                        </div>
                        <div class="d-flex justify-content-between mb-2">
                            <span class="text-secondary">Jasa Pelayanan (Terpisah)</span>
                            <strong class="text-secondary" id="sumServiceFee">Rp 0</strong>
                        </div>
                        <div class="d-flex justify-content-between border-top pt-2 fs-6">
                            <strong>Total Tagihan</strong>
                            <strong class="text-dark" id="sumGrandTotal">Rp 0</strong>
                        </div>
                    </div>

                    <div class="mb-3">
                        <label class="form-label small fw-semibold">Deposit / Uang Jaminan (Opsional)</label>
                        <input type="number" name="deposit_amount" id="inputDepositAmount" class="form-control form-control-sm" min="0" value="0">
                        <div class="form-text">Dikembalikan saat alat kembali dalam kondisi baik.</div>
                    </div>

                    <div class="mb-3">
                        <label class="form-label small fw-semibold">Metode Pembayaran <span class="text-danger">*</span></label>
                        <select name="payment_method" class="form-select form-select-sm" required>
                            <option value="cash">Tunai (Cash — masuk Shift Kasir)</option>
                            <option value="transfer">Transfer Bank</option>
                            <option value="qris">QRIS</option>
                        </select>
                    </div>

                    <div class="mb-3">
                        <label class="form-label small fw-semibold">Nominal Dibayar Sekarang (Rp)</label>
                        <input type="number" name="paid_amount" id="inputPaidAmount" class="form-control form-control-sm" min="0" placeholder="Kosong = Lunas penuh">
                        <div class="form-text">Isi lebih kecil dari tagihan jika berupa DP.</div>
                    </div>

                    <button type="submit" class="btn btn-primary-custom w-100 rounded-pill fw-semibold">
                        <i class="bi bi-check2-circle me-1"></i> Simpan Transaksi Sewa
                    </button>
                </div>
            </div>
        </div>
    </form>
</div>

@php
    $packagesPayload = $packages->map(fn ($pkg) => [
        'id' => $pkg->id,
        'name' => $pkg->name,
        'material_total' => (float) $pkg->material_total,
        'rental_fee' => (float) $pkg->rental_fee,
        'service_fee' => (float) $pkg->service_fee,
        'total_price' => (float) $pkg->total_price,
        'default_deposit' => (float) $pkg->default_deposit,
        'items' => $pkg->items->map(fn ($pi) => [
            'name' => $pi->item?->name ?? '-',
            'qty' => (int) $pi->qty,
            'available' => (int) ($pi->item?->available_qty ?? 0),
        ])->values()->all(),
        'materials' => $pkg->materials->map(fn ($pm) => [
            'name' => $pm->product?->name ?? '-',
            'qty' => (float) $pm->qty,
            'unit' => $pm->product?->unit?->short_name ?? 'pcs',
            'stock' => (float) ($pm->product?->stock ?? 0),
        ])->values()->all(),
    ])->keyBy('id')->all();

    $rentalItemsPayload = $rentalItems->map(fn ($it) => [
        'id' => $it->id,
        'name' => $it->name,
        'available' => (int) $it->available_qty,
        'rate' => (float) $it->daily_rate,
    ])->values()->all();
@endphp

@push('scripts')
<script>
const packagesMap = @json($packagesPayload);
const eqCatalog = @json($rentalItemsPayload);
let eqSeq = 0;

function fmtRpRental(v) {
    return 'Rp ' + new Intl.NumberFormat('id-ID').format(Math.round(Number(v) || 0));
}

function getRentalType() {
    return document.querySelector('input[name="type"]:checked')?.value || 'package';
}

function syncRentalType() {
    const type = getRentalType();
    document.querySelectorAll('.rental-type-card').forEach(card => {
        const active = card.querySelector('input').checked;
        card.classList.toggle('border-primary', active);
        card.classList.toggle('bg-primary-subtle', active);
        card.classList.toggle('border-light-subtle', !active);
        card.classList.toggle('bg-white', !active);
    });
    document.getElementById('sectionPackage').classList.toggle('d-none', type !== 'package');
    document.getElementById('sectionEquipmentOnly').classList.toggle('d-none', type !== 'equipment_only');
    recalcRentalSummary();
}

function fillCustomerInfo() {
    const sel = document.getElementById('rentalCustomerSelect');
    const opt = sel.options[sel.selectedIndex];
    if (sel.value) {
        document.getElementById('rentalCustomerName').value = opt.getAttribute('data-name') || '';
        document.getElementById('rentalCustomerPhone').value = opt.getAttribute('data-phone') || '';
    }
}

function renderSelectedPackage() {
    const id = document.getElementById('rentalPackageSelect').value;
    const box = document.getElementById('selectedPackageDetail');
    const pkg = packagesMap[id];
    if (!pkg) {
        box.classList.add('d-none');
        box.innerHTML = '';
        recalcRentalSummary();
        return;
    }

    const eqList = pkg.items.map(i => `<li>${i.name} <strong>(${i.qty}x)</strong> — tersedia: ${i.available}</li>`).join('');
    const matList = pkg.materials.map(m => `<li>${m.name} <strong>(${m.qty} ${m.unit})</strong> — stok: ${m.stock}</li>`).join('');

    box.innerHTML = `
        <div class="fw-bold text-primary mb-2"><i class="bi bi-lock-fill me-1"></i>Isi Paket Terkunci: ${pkg.name}</div>
        <div class="row g-2">
            <div class="col-md-6">
                <div class="fw-semibold text-dark">Alat Grill:</div>
                <ul class="mb-0 ps-3 text-muted">${eqList || '<li>-</li>'}</ul>
            </div>
            <div class="col-md-6">
                <div class="fw-semibold text-dark">Bahan (Produk Jual):</div>
                <ul class="mb-0 ps-3 text-muted">${matList || '<li>Tanpa bahan</li>'}</ul>
            </div>
        </div>
    `;
    box.classList.remove('d-none');

    if (pkg.default_deposit > 0) {
        document.getElementById('inputDepositAmount').value = Math.round(pkg.default_deposit);
    }
    recalcRentalSummary();
}

function addEqRow() {
    const idx = eqSeq++;
    const opts = eqCatalog.map(it =>
        `<option value="${it.id}" data-rate="${it.rate}">${it.name} — Rp ${new Intl.NumberFormat('id-ID').format(it.rate)}/hari (Tersedia: ${it.available})</option>`
    ).join('');
    const row = document.createElement('div');
    row.className = 'row g-2 align-items-end mb-2 eq-row';
    row.innerHTML = `
        <div class="col-8">
            <select name="equipment[${idx}][rental_item_id]" class="form-select form-select-sm eq-select" onchange="recalcRentalSummary()">
                <option value="">-- Pilih Alat Grill --</option>
                ${opts}
            </select>
        </div>
        <div class="col-3">
            <input type="number" name="equipment[${idx}][qty]" class="form-control form-control-sm eq-qty" min="1" value="1" oninput="recalcRentalSummary()">
        </div>
        <div class="col-1">
            <button type="button" class="btn btn-sm btn-light border text-danger w-100" onclick="this.closest('.eq-row').remove(); recalcRentalSummary();"><i class="bi bi-x"></i></button>
        </div>
    `;
    document.getElementById('eqRowsWrap').appendChild(row);
}

function recalcRentalSummary() {
    const type = getRentalType();
    let mat = 0, rent = 0, svc = 0;

    if (type === 'package') {
        const pkg = packagesMap[document.getElementById('rentalPackageSelect').value];
        if (pkg) {
            mat = pkg.material_total;
            rent = pkg.rental_fee;
            svc = pkg.service_fee;
        }
    } else {
        const days = Math.max(1, Number(document.getElementById('rentalDurationDays').value) || 1);
        document.querySelectorAll('.eq-row').forEach(row => {
            const sel = row.querySelector('.eq-select');
            const rate = Number(sel.options[sel.selectedIndex]?.getAttribute('data-rate')) || 0;
            const qty = Math.max(0, Number(row.querySelector('.eq-qty').value) || 0);
            rent += rate * qty * days;
        });
    }

    document.getElementById('sumMaterial').textContent = fmtRpRental(mat);
    document.getElementById('sumRentalFee').textContent = fmtRpRental(rent);
    document.getElementById('sumServiceFee').textContent = fmtRpRental(svc);
    document.getElementById('sumGrandTotal').textContent = fmtRpRental(mat + rent + svc);
}

document.addEventListener('DOMContentLoaded', function () {
    addEqRow();
    syncRentalType();
});
</script>
@endpush
@endsection
