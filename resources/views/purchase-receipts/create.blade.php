@extends('layouts.app')

@section('title', 'Proses Pengambilan Gudang - ' . $purchase->purchase_number)

@section('content')
<div class="container-fluid px-0" style="max-width: 1050px;">
    <div class="d-flex justify-content-between align-items-center mb-4">
        <div>
            <h4 class="fw-bold mb-1">Pengambilan Barang Gudang: {{ $purchase->purchase_number }}</h4>
            <p class="text-muted small mb-0">Masukkan jumlah barang yang diambil dari Owner pada sesi ini agar langsung masuk ke stok toko / POS</p>
        </div>
        <div class="d-flex gap-2">
            <a href="{{ route('purchases.show', $purchase->id) }}" class="btn btn-outline-primary btn-sm rounded-pill px-3">
                <i class="bi bi-file-text me-1"></i> Lihat Detail PO
            </a>
            <a href="{{ route('purchase-receipts.index') }}" class="btn btn-outline-secondary btn-sm rounded-pill px-3">
                <i class="bi bi-arrow-left me-1"></i> Kembali
            </a>
        </div>
    </div>

    <!-- Header PO Summary -->
    <div class="card card-custom p-4 mb-4">
        <div class="row g-3">
            <div class="col-md-3">
                <small class="text-muted d-block">No. Dokumen PO</small>
                <div class="fw-bold font-monospace text-primary">{{ $purchase->purchase_number }}</div>
                <small class="text-muted">Tgl PO: {{ $purchase->purchase_date->format('d/m/Y') }}</small>
            </div>
            <div class="col-md-3">
                <small class="text-muted d-block">Supplier</small>
                <div class="fw-bold">{{ $purchase->supplier?->name ?? '-' }}</div>
                <small class="text-muted">Dicatat oleh: {{ $purchase->user?->name ?? 'Owner' }}</small>
            </div>
            <div class="col-md-3">
                <small class="text-muted d-block">Progress Pengambilan</small>
                <div class="fw-bold text-dark">
                    {{ number_format($purchase->total_received_qty, 0, ',', '.') }} / {{ number_format($purchase->total_ordered_qty, 0, ',', '.') }} Unit
                </div>
                <small class="text-warning-emphasis fw-semibold">Sisa di Owner: {{ number_format($purchase->total_remaining_qty, 0, ',', '.') }} Unit</small>
            </div>
            <div class="col-md-3">
                <small class="text-muted d-block">Status Pengambilan</small>
                <div class="mt-1">
                    @if($purchase->receive_status === 'partial')
                        <span class="badge bg-info-subtle text-info border border-info-subtle px-3 py-1 rounded-pill">Diambil Sebagian</span>
                    @else
                        <span class="badge bg-warning-subtle text-warning-emphasis border border-warning-subtle px-3 py-1 rounded-pill">Belum Diambil</span>
                    @endif
                </div>
            </div>
        </div>
    </div>

    <form action="{{ route('purchase-receipts.store', $purchase->id) }}" method="POST">
        @csrf

        <div class="card card-custom p-4 mb-4">
            <div class="row g-3">
                <div class="col-12 col-md-4">
                    <label class="form-label small fw-semibold">Cabang Tujuan (Stok Masuk ke Cabang) <span class="text-danger">*</span></label>
                    @if($canSelectBranch ?? false)
                        <select name="branch_id" class="form-select" required>
                            @foreach($branches ?? [] as $br)
                                <option value="{{ $br->id }}" {{ old('branch_id', $defaultBranchId ?? null) == $br->id ? 'selected' : '' }}>
                                    {{ $br->code }} - {{ $br->name }}
                                </option>
                            @endforeach
                        </select>
                    @else
                        @php $lockedBr = ($branches ?? collect())->firstWhere('id', $defaultBranchId ?? null); @endphp
                        <input type="hidden" name="branch_id" value="{{ $defaultBranchId ?? '' }}">
                        <input type="text" class="form-control bg-light fw-semibold" value="{{ $lockedBr?->code }} - {{ $lockedBr?->name ?? 'Cabang Aktif' }}" readonly>
                    @endif
                </div>
                <div class="col-12 col-md-4">
                    <label class="form-label small fw-semibold">Tanggal Pengambilan Barang <span class="text-danger">*</span></label>
                    <input type="datetime-local" name="receipt_date" class="form-control" value="{{ old('receipt_date', now()->format('Y-m-d\TH:i')) }}" required>
                </div>
                <div class="col-12 col-md-4">
                    <label class="form-label small fw-semibold">Catatan Serah Terima / Pengambilan</label>
                    <input type="text" name="notes" class="form-control" value="{{ old('notes') }}" placeholder="Contoh: Pengambilan tahap 1 cabang...">
                </div>
            </div>
        </div>

        <div class="card card-custom p-4 mb-4">
            <div class="d-flex flex-column flex-md-row justify-content-between align-items-md-center gap-2 mb-3">
                <div>
                    <h6 class="fw-bold mb-0"><i class="bi bi-box-arrow-in-down text-primary me-2"></i> Pilih Kuantitas Barang yang Diambil Hari Ini</h6>
                    <small class="text-muted">Biarkan bernilai <code>0</code> untuk barang yang belum diambil (tetap tersimpan di Owner)</small>
                </div>
                <div class="d-flex gap-2">
                    <button type="button" class="btn btn-outline-primary btn-sm rounded-pill px-3" onclick="fillAllRemaining()">
                        <i class="bi bi-check2-all me-1"></i> Ambil Semua Sisa
                    </button>
                    <button type="button" class="btn btn-light border btn-sm rounded-pill px-3" onclick="resetAllToZero()">
                        <i class="bi bi-arrow-counterclockwise me-1"></i> Reset 0
                    </button>
                </div>
            </div>

            <div class="table-responsive">
                <table class="table table-bordered align-middle mb-0">
                    <thead class="table-light small">
                        <tr>
                            <th style="width: 40px;">#</th>
                            <th>Produk</th>
                            <th class="text-end" style="width: 125px;">Harga Beli (HPP)</th>
                            <th class="text-center" style="width: 95px;">Qty Beli</th>
                            <th class="text-center" style="width: 105px;">Sudah Diambil</th>
                            <th class="text-center" style="width: 110px;">Sisa di Owner</th>
                            <th class="text-center" style="width: 145px;">Qty Diambil Sekarang</th>
                            <th style="width: 190px;">Catatan Item</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach($purchase->details as $idx => $det)
                            @php
                                $remaining = $det->remaining_qty;
                            @endphp
                            <tr class="{{ $remaining <= 0 ? 'table-light text-muted' : '' }}">
                                <td>{{ $idx + 1 }}</td>
                                <td>
                                    <input type="hidden" name="items[{{ $idx }}][purchase_detail_id]" value="{{ $det->id }}">
                                    <div class="fw-bold text-dark">{{ $det->product?->name }}</div>
                                    <small class="text-muted font-monospace">{{ $det->product?->sku }}</small>
                                    <small class="text-muted ms-1">&bull; Stok Toko: <strong>{{ (float) ($det->product?->stock ?? 0) }} {{ $det->product?->unit?->short_name }}</strong></small>
                                </td>
                                <td class="text-end small">Rp {{ number_format($det->cost_price, 0, ',', '.') }}</td>
                                <td class="text-center fw-semibold">{{ $det->qty }}</td>
                                <td class="text-center text-success fw-semibold">{{ $det->received_qty }}</td>
                                <td class="text-center">
                                    @if($remaining > 0)
                                        <span class="badge bg-warning-subtle text-warning-emphasis border border-warning-subtle px-2 py-1">{{ $remaining }} {{ $det->product?->unit?->short_name }}</span>
                                    @else
                                        <span class="badge bg-success-subtle text-success px-2 py-1">Habis Diambil</span>
                                    @endif
                                </td>
                                <td>
                                    <input type="number"
                                           name="items[{{ $idx }}][qty_received]"
                                           class="form-control form-control-sm text-center fw-bold qty-receive-input"
                                           min="0"
                                           max="{{ $remaining }}"
                                           data-remaining="{{ $remaining }}"
                                           value="{{ old("items.{$idx}.qty_received", 0) }}"
                                           {{ $remaining <= 0 ? 'readonly' : '' }}
                                           oninput="recalcTotalPickup()">
                                </td>
                                <td>
                                    <input type="text"
                                           name="items[{{ $idx }}][notes]"
                                           class="form-control form-control-sm"
                                           value="{{ old("items.{$idx}.notes") }}"
                                           placeholder="Opsional..."
                                           {{ $remaining <= 0 ? 'readonly' : '' }}>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                    <tfoot class="table-light fw-bold">
                        <tr>
                            <td colspan="6" class="text-end">Total Unit Barang Masuk ke Stok Toko Sekarang:</td>
                            <td class="text-center text-primary fs-5" id="totalPickupDisplay">0 Unit</td>
                            <td></td>
                        </tr>
                    </tfoot>
                </table>
            </div>

            <div class="d-flex justify-content-end gap-2 mt-4 pt-3 border-top">
                <a href="{{ route('purchase-receipts.index') }}" class="btn btn-light rounded-pill px-4">Batal</a>
                <button type="submit" class="btn btn-primary-custom px-4 shadow-sm" onclick="return confirm('Konfirmasi pengambilan barang ini? Stok produk di toko/POS akan langsung bertambah sesuai kuantitas yang diinput.')">
                    <i class="bi bi-check2-circle me-1"></i> Simpan Pengambilan & Masukkan ke Stok
                </button>
            </div>
        </div>
    </form>

    @if($purchase->receipts->isNotEmpty())
        <div class="card card-custom p-4">
            <h6 class="fw-bold mb-3"><i class="bi bi-clock-history text-secondary me-2"></i> Riwayat Pengambilan Sebelumnya pada PO Ini</h6>
            <div class="table-responsive">
                <table class="table table-sm align-middle mb-0">
                    <thead class="table-light small">
                        <tr>
                            <th>No. Pengambilan</th>
                            <th>Tanggal</th>
                            <th>Petugas Gudang</th>
                            <th class="text-center">Total Unit Masuk</th>
                            <th>Catatan</th>
                            <th class="text-center">Bukti</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach($purchase->receipts as $rec)
                            <tr>
                                <td class="fw-bold font-monospace">{{ $rec->receipt_number }}</td>
                                <td>{{ $rec->receipt_date->format('d/m/Y H:i') }}</td>
                                <td>{{ $rec->user?->name ?? 'Gudang' }}</td>
                                <td class="text-center fw-bold text-success">+{{ $rec->total_qty_received }} Unit</td>
                                <td class="small text-muted">{{ $rec->notes ?: '-' }}</td>
                                <td class="text-center">
                                    <a href="{{ route('purchase-receipts.show', $rec->id) }}" class="btn btn-light border btn-sm py-0 px-2">
                                        <i class="bi bi-eye text-primary"></i>
                                    </a>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>
    @endif
</div>

@push('scripts')
<script>
    function fillAllRemaining() {
        document.querySelectorAll('.qty-receive-input').forEach(inp => {
            const rem = parseInt(inp.getAttribute('data-remaining') || '0', 10);
            if (!inp.readOnly && rem > 0) {
                inp.value = rem;
            }
        });
        recalcTotalPickup();
    }

    function resetAllToZero() {
        document.querySelectorAll('.qty-receive-input').forEach(inp => {
            if (!inp.readOnly) {
                inp.value = 0;
            }
        });
        recalcTotalPickup();
    }

    function recalcTotalPickup() {
        let total = 0;
        document.querySelectorAll('.qty-receive-input').forEach(inp => {
            const max = parseInt(inp.getAttribute('data-remaining') || '0', 10);
            let val = parseInt(inp.value || '0', 10);
            if (val > max) {
                val = max;
                inp.value = max;
            }
            if (val < 0 || isNaN(val)) {
                val = 0;
            }
            total += val;
        });
        document.getElementById('totalPickupDisplay').innerText = total.toLocaleString('id-ID') + ' Unit';
    }

    document.addEventListener('DOMContentLoaded', recalcTotalPickup);
</script>
@endpush
@endsection

