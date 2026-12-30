@extends('layouts.app')

@section('title', 'Detail Sewa Grill - ' . $rental->rental_number)

@section('content')
<div class="container-fluid px-0">
    <div class="d-flex flex-column flex-md-row justify-content-between align-items-md-center gap-3 mb-4">
        <div>
            <h4 class="fw-bold mb-1 font-monospace">{{ $rental->rental_number }}</h4>
            <p class="text-muted small mb-0">
                {{ $rental->type === 'package' ? 'Sistem Paket: ' . $rental->package_name : 'Sewa Alat Saja' }}
                &bull; Penyewa: <strong>{{ $rental->customer_name }}</strong>
            </p>
        </div>
        <div class="d-flex flex-wrap gap-2">
            <a href="{{ route('rentals.index') }}" class="btn btn-light border btn-sm rounded-pill px-3">
                <i class="bi bi-arrow-left me-1"></i> Kembali
            </a>
            <a href="{{ route('rentals.receipt', $rental->id) }}" target="_blank" class="btn btn-dark btn-sm rounded-pill px-3">
                <i class="bi bi-printer me-1"></i> Cetak Nota Pelanggan
            </a>
            @if($rental->status === 'active')
                <button type="button" class="btn btn-success btn-sm rounded-pill px-3 fw-semibold" data-bs-toggle="modal" data-bs-target="#returnRentalModal">
                    <i class="bi bi-box-arrow-in-down me-1"></i> Proses Pengembalian Alat
                </button>
                <form action="{{ route('rentals.cancel', $rental->id) }}" method="POST" onsubmit="return confirm('Batalkan transaksi sewa ini? Stok alat & bahan akan dikembalikan.')">
                    @csrf
                    <button type="submit" class="btn btn-outline-danger btn-sm rounded-pill px-3">
                        <i class="bi bi-x-circle me-1"></i> Batalkan
                    </button>
                </form>
            @endif
        </div>
    </div>

    <div class="row g-4">
        <div class="col-12 col-lg-8">
            <!-- Status & Jadwal -->
            <div class="card card-custom p-4 mb-4">
                <div class="row g-3 small">
                    <div class="col-6 col-md-3">
                        <div class="text-muted">Status Sewa</div>
                        <div class="mt-1">
                            @if($rental->status === 'active')
                                <span class="badge {{ $rental->is_overdue ? 'bg-danger' : 'bg-primary' }} px-3 py-1">
                                    {{ $rental->is_overdue ? 'Terlambat Kembali' : 'Sedang Disewa' }}
                                </span>
                            @elseif($rental->status === 'returned')
                                <span class="badge bg-success px-3 py-1">Dikembalikan</span>
                            @else
                                <span class="badge bg-secondary px-3 py-1">Dibatalkan</span>
                            @endif
                        </div>
                    </div>
                    <div class="col-6 col-md-3">
                        <div class="text-muted">Tgl Sewa / Ambil</div>
                        <div class="fw-semibold mt-1">{{ $rental->rental_date->format('d/m/Y H:i') }}</div>
                    </div>
                    <div class="col-6 col-md-3">
                        <div class="text-muted">Rencana Kembali</div>
                        <div class="fw-semibold mt-1 {{ $rental->is_overdue ? 'text-danger' : '' }}">{{ $rental->due_date->format('d/m/Y H:i') }}</div>
                    </div>
                    <div class="col-6 col-md-3">
                        <div class="text-muted">Kembali Aktual</div>
                        <div class="fw-semibold mt-1">{{ $rental->returned_at ? $rental->returned_at->format('d/m/Y H:i') : '-' }}</div>
                    </div>
                    @if($rental->customer_phone || $rental->event_address)
                        <div class="col-12 border-top pt-2">
                            <strong>Kontak / Lokasi Acara:</strong>
                            {{ $rental->customer_phone ?? '-' }}
                            @if($rental->event_address) &bull; {{ $rental->event_address }} @endif
                        </div>
                    @endif
                    @if($rental->notes || $rental->return_notes)
                        <div class="col-12">
                            @if($rental->notes) <div><strong>Catatan Sewa:</strong> {{ $rental->notes }}</div> @endif
                            @if($rental->return_notes) <div><strong>Catatan Kembali:</strong> {{ $rental->return_notes }}</div> @endif
                        </div>
                    @endif
                </div>
            </div>

            <!-- Daftar Alat Grill -->
            <div class="card card-custom mb-4">
                <div class="card-header bg-white py-3 border-bottom">
                    <h6 class="fw-bold mb-0"><i class="bi bi-fire text-primary me-1"></i> Daftar Alat Grill yang Disewa</h6>
                </div>
                <div class="table-responsive">
                    <table class="table table-hover align-middle mb-0 small">
                        <thead class="table-light">
                            <tr>
                                <th>Nama Alat</th>
                                <th class="text-center">Qty Sewa</th>
                                <th class="text-center">Baik</th>
                                <th class="text-center">Rusak</th>
                                <th class="text-center">Hilang</th>
                                <th>Catatan Kondisi</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach($rental->equipmentLines as $line)
                                <tr>
                                    <td class="fw-semibold">{{ $line->item_name }}</td>
                                    <td class="text-center fw-bold">{{ $line->qty }}</td>
                                    <td class="text-center text-success">{{ $rental->status === 'returned' ? $line->returned_good_qty : '-' }}</td>
                                    <td class="text-center text-warning-emphasis">{{ $rental->status === 'returned' ? $line->returned_damaged_qty : '-' }}</td>
                                    <td class="text-center text-danger">{{ $rental->status === 'returned' ? $line->returned_lost_qty : '-' }}</td>
                                    <td class="text-muted">{{ $line->condition_notes ?? '-' }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </div>

            <!-- Daftar Bahan (Masuk Penjualan) -->
            @if($rental->materialLines->isNotEmpty())
                <div class="card card-custom">
                    <div class="card-header bg-white py-3 border-bottom d-flex justify-content-between align-items-center">
                        <h6 class="fw-bold mb-0"><i class="bi bi-basket text-success me-1"></i> Komponen Bahan (Masuk Penjualan Produk)</h6>
                        @if($rental->sale)
                            <a href="{{ route('sales.show', $rental->sale_id) }}" class="badge bg-success-subtle text-success border border-success-subtle text-decoration-none font-monospace">
                                Nota Penjualan: {{ $rental->sale->invoice_number }}
                            </a>
                        @endif
                    </div>
                    <div class="table-responsive">
                        <table class="table table-hover align-middle mb-0 small">
                            <thead class="table-light">
                                <tr>
                                    <th>Nama Bahan</th>
                                    <th class="text-center">Qty</th>
                                    <th class="text-end">Harga Alokasi</th>
                                    <th class="text-end">Subtotal</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach($rental->materialLines as $mat)
                                    <tr>
                                        <td class="fw-semibold">{{ $mat->product_name }}</td>
                                        <td class="text-center">{{ rtrim(rtrim(number_format((float) $mat->qty, 3, ',', '.'), '0'), ',') }} {{ $mat->unit_name }}</td>
                                        <td class="text-end">Rp {{ number_format($mat->unit_price, 0, ',', '.') }}</td>
                                        <td class="text-end fw-semibold">Rp {{ number_format($mat->subtotal, 0, ',', '.') }}</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                </div>
            @endif
        </div>

        <!-- Panel Keuangan Internal -->
        <div class="col-12 col-lg-4">
            <div class="card card-custom p-4">
                <h6 class="fw-bold mb-3"><i class="bi bi-receipt text-primary me-1"></i> Rincian Keuangan (Internal)</h6>
                <div class="small">
                    <div class="d-flex justify-content-between mb-2">
                        <span class="text-success">Bahan (Masuk Penjualan)</span>
                        <strong class="text-success">Rp {{ number_format($rental->material_total, 0, ',', '.') }}</strong>
                    </div>
                    <div class="d-flex justify-content-between mb-2">
                        <span class="text-primary">Sewa Alat (Terpisah)</span>
                        <strong class="text-primary">Rp {{ number_format($rental->rental_fee_total, 0, ',', '.') }}</strong>
                    </div>
                    <div class="d-flex justify-content-between mb-2">
                        <span class="text-secondary">Jasa Pelayanan (Terpisah)</span>
                        <strong class="text-secondary">Rp {{ number_format($rental->service_fee_total, 0, ',', '.') }}</strong>
                    </div>
                    @if((float) $rental->late_fee > 0)
                        <div class="d-flex justify-content-between mb-2 text-danger">
                            <span>Denda Keterlambatan</span>
                            <strong>Rp {{ number_format($rental->late_fee, 0, ',', '.') }}</strong>
                        </div>
                    @endif
                    @if((float) $rental->damage_fee > 0)
                        <div class="d-flex justify-content-between mb-2 text-danger">
                            <span>Denda Kerusakan/Hilang</span>
                            <strong>Rp {{ number_format($rental->damage_fee, 0, ',', '.') }}</strong>
                        </div>
                    @endif
                    <div class="d-flex justify-content-between border-top pt-2 mt-2 fs-6">
                        <strong>Grand Total</strong>
                        <strong class="text-dark">Rp {{ number_format($rental->grand_total, 0, ',', '.') }}</strong>
                    </div>
                    <div class="d-flex justify-content-between mt-2">
                        <span class="text-muted">Dibayar ({{ strtoupper($rental->payment_method) }})</span>
                        <strong class="text-success">Rp {{ number_format($rental->paid_amount, 0, ',', '.') }}</strong>
                    </div>
                    @if($rental->remaining_payment > 0)
                        <div class="d-flex justify-content-between mt-1 text-danger">
                            <span>Sisa Belum Dibayar</span>
                            <strong>Rp {{ number_format($rental->remaining_payment, 0, ',', '.') }}</strong>
                        </div>
                    @endif
                    @if((float) $rental->deposit_amount > 0)
                        <div class="d-flex justify-content-between border-top pt-2 mt-2">
                            <span>Deposit ({{ strtoupper($rental->deposit_status) }})</span>
                            <strong>Rp {{ number_format($rental->deposit_amount, 0, ',', '.') }}</strong>
                        </div>
                    @endif
                </div>
                <div class="alert alert-light border small text-muted mt-3 mb-0">
                    <i class="bi bi-info-circle me-1"></i>
                    Pada <strong>Nota Pelanggan</strong>, rincian harga per item dan biaya jasa pelayanan otomatis disembunyikan (hanya nama bahan, alat, &amp; total).
                </div>
            </div>
        </div>
    </div>
</div>

@if($rental->status === 'active')
    <!-- Modal Proses Pengembalian Alat -->
    <div class="modal fade" id="returnRentalModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-lg modal-dialog-centered modal-dialog-scrollable">
            <form action="{{ route('rentals.return', $rental->id) }}" method="POST" class="modal-content rounded-4 border-0 shadow">
                @csrf
                <div class="modal-header border-bottom">
                    <h6 class="modal-title fw-bold mb-0"><i class="bi bi-box-arrow-in-down text-success me-1"></i> Proses Pengembalian Alat — {{ $rental->rental_number }}</h6>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <p class="small text-muted mb-2">Pastikan jumlah <strong>Baik + Rusak + Hilang</strong> sama dengan Qty Sewa untuk setiap alat.</p>
                    <div class="table-responsive mb-3">
                        <table class="table table-bordered align-middle small mb-0">
                            <thead class="table-light">
                                <tr>
                                    <th>Alat Grill</th>
                                    <th style="width: 75px;" class="text-center">Disewa</th>
                                    <th style="width: 80px;" class="text-center">Baik</th>
                                    <th style="width: 80px;" class="text-center">Rusak</th>
                                    <th style="width: 80px;" class="text-center">Hilang</th>
                                    <th>Catatan</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach($rental->equipmentLines as $line)
                                    <tr>
                                        <td class="fw-semibold">{{ $line->item_name }}</td>
                                        <td class="text-center fw-bold">{{ $line->qty }}</td>
                                        <td><input type="number" name="lines[{{ $line->id }}][good_qty]" class="form-control form-control-sm text-center" min="0" max="{{ $line->qty }}" value="{{ $line->qty }}" required></td>
                                        <td><input type="number" name="lines[{{ $line->id }}][damaged_qty]" class="form-control form-control-sm text-center" min="0" max="{{ $line->qty }}" value="0" required></td>
                                        <td><input type="number" name="lines[{{ $line->id }}][lost_qty]" class="form-control form-control-sm text-center" min="0" max="{{ $line->qty }}" value="0" required></td>
                                        <td><input type="text" name="lines[{{ $line->id }}][condition_notes]" class="form-control form-control-sm" placeholder="Opsional"></td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>

                    <div class="row g-3">
                        <div class="col-6 col-md-4">
                            <label class="form-label small fw-semibold">Denda Keterlambatan (Rp)</label>
                            <input type="number" name="late_fee" class="form-control form-control-sm" min="0" value="0">
                        </div>
                        <div class="col-6 col-md-4">
                            <label class="form-label small fw-semibold">Denda Rusak/Hilang (Rp)</label>
                            <input type="number" name="damage_fee" class="form-control form-control-sm" min="0" value="0">
                        </div>
                        <div class="col-12 col-md-4">
                            <label class="form-label small fw-semibold">Metode Bayar / Refund</label>
                            <select name="payment_method" class="form-select form-select-sm">
                                <option value="cash">Tunai (Shift Kasir)</option>
                                <option value="transfer">Transfer Bank</option>
                                <option value="qris">QRIS</option>
                            </select>
                        </div>
                        <div class="col-6">
                            <label class="form-label small fw-semibold">Pembayaran Tambahan / Pelunasan (Rp)</label>
                            <input type="number" name="extra_payment" class="form-control form-control-sm" min="0" value="{{ (int) $rental->remaining_payment }}">
                        </div>
                        @if((float) $rental->deposit_amount > 0 && $rental->deposit_status === 'held')
                            <div class="col-6">
                                <label class="form-label small fw-semibold">Status Deposit (Rp {{ number_format($rental->deposit_amount, 0, ',', '.') }})</label>
                                <select name="deposit_action" class="form-select form-select-sm">
                                    <option value="return">Kembalikan ke Penyewa</option>
                                    <option value="forfeit">Hanguskan / Tahan (Denda)</option>
                                </select>
                            </div>
                        @endif
                        <div class="col-12">
                            <label class="form-label small fw-semibold">Catatan Pengembalian</label>
                            <input type="text" name="return_notes" class="form-control form-control-sm" placeholder="Opsional...">
                        </div>
                    </div>
                </div>
                <div class="modal-footer border-top py-2">
                    <button type="button" class="btn btn-sm btn-light border rounded-pill px-4" data-bs-dismiss="modal">Batal</button>
                    <button type="submit" class="btn btn-sm btn-success rounded-pill px-4 fw-semibold">Simpan Pengembalian</button>
                </div>
            </form>
        </div>
    </div>
@endif
@endsection
