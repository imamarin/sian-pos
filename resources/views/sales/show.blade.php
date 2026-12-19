@extends('layouts.app')

@section('title', 'Detail Nota #' . $sale->invoice_number)

@section('content')
<div class="container-fluid px-0" style="max-width: 950px;">
    <div class="d-flex justify-content-between align-items-center mb-4">
        <div>
            <h4 class="fw-bold mb-1">Invoice Penjualan: {{ $sale->invoice_number }}</h4>
            <p class="text-muted small mb-0">Rincian produk yang dibeli, pembayaran, dan informasi kasir pelaksana</p>
        </div>
        <div class="d-flex flex-wrap gap-2">
            @php
                $waData = \App\Http\Controllers\SaleController::buildWhatsappInvoicePayload($sale);
            @endphp
            @if($sale->remaining_debt > 0 && $sale->customer_id)
                <a href="{{ route('receivables.show', $sale->customer_id) }}" class="btn btn-danger btn-sm rounded-pill px-3 shadow-sm">
                    <i class="bi bi-wallet2 me-1"></i> Bayar Piutang
                </a>
            @endif
            <button
                type="button"
                class="btn btn-success btn-sm rounded-pill px-3 shadow-sm"
                data-invoice="{{ $waData['invoice_number'] }}"
                data-customer="{{ $waData['customer_name'] }}"
                data-phone="{{ $waData['phone'] }}"
                data-message="{{ $waData['message'] }}"
                data-download-url="{{ $waData['download_url'] }}"
                onclick="openWhatsappInvoiceModal(this)"
            >
                <i class="bi bi-whatsapp me-1"></i> Kirim WA
            </button>
            <a href="{{ route('sales.receipt', $sale->id) }}" target="_blank" class="btn btn-primary-custom btn-sm rounded-pill px-3 shadow-sm">
                <i class="bi bi-printer me-1"></i> Cetak Struk
            </a>
            <a href="{{ route('sales.pdf', $sale->id) }}" class="btn btn-outline-danger btn-sm rounded-pill px-3 shadow-sm">
                <i class="bi bi-file-earmark-pdf me-1"></i> Download PDF
            </a>
            <a href="{{ route('sales.index') }}" class="btn btn-outline-secondary btn-sm rounded-pill px-3">
                <i class="bi bi-arrow-left me-1"></i> Kembali
            </a>
        </div>
    </div>

    <!-- Invoice Header Box -->
    <div class="card card-custom p-4 mb-4">
        <div class="row g-3">
            <div class="col-md-3">
                <small class="text-muted d-block">Tanggal Transaksi</small>
                <div class="fw-bold">{{ $sale->transaction_date->format('d F Y, H:i') }} WIB</div>
            </div>
            <div class="col-md-3">
                <small class="text-muted d-block">Kasir Pelaksana</small>
                <div class="fw-bold">{{ $sale->user?->name ?? 'Kasir' }}</div>
            </div>
            <div class="col-md-3">
                <small class="text-muted d-block">Pelanggan</small>
                <div class="fw-bold">{{ $sale->customer?->name ?? 'Umum (Walk-in)' }}</div>
                <small class="text-muted">{{ $sale->customer?->phone ?? '' }}</small>
            </div>
            <div class="col-md-3">
                <small class="text-muted d-block">Metode & Status Bayar</small>
                <div class="mt-1 d-flex align-items-center gap-1 flex-wrap">
                    <span class="badge bg-secondary text-uppercase px-2 py-1">
                        {{ $sale->payment_method === 'debt' ? 'Hutang/Tempo' : ($sale->payment_method === 'split' ? 'Split / Campuran' : $sale->payment_method) }}
                    </span>
                    @if($sale->payment_method === 'debt' && $sale->dp_payment_method)
                        <span class="badge bg-info-subtle text-info border border-info-subtle text-uppercase">DP: {{ $sale->dp_payment_method }}</span>
                    @endif
                    @if($sale->payment_status === 'paid')
                        <span class="badge bg-success-subtle text-success">Lunas</span>
                    @elseif($sale->payment_status === 'partial')
                        <span class="badge bg-warning-subtle text-warning">Cicilan</span>
                    @else
                        <span class="badge bg-danger-subtle text-danger">Belum Bayar</span>
                    @endif
                </div>
                @if($sale->payment_method === 'split' && $sale->payments->isNotEmpty())
                    <div class="mt-1 d-flex flex-wrap gap-1">
                        @foreach($sale->payments as $sp)
                            <span class="badge bg-light text-dark border" style="font-size: 0.7rem;">
                                {{ strtoupper($sp->payment_method) }}: Rp {{ number_format($sp->amount, 0, ',', '.') }}
                            </span>
                        @endforeach
                    </div>
                @endif
                @if($sale->due_date && $sale->remaining_debt > 0)
                    <small class="text-danger d-block mt-1">Jatuh Tempo: {{ $sale->due_date->format('d/m/Y') }}</small>
                @endif
            </div>
        </div>
    </div>

    <!-- Purchased Items Table -->
    <div class="card card-custom p-4 mb-4">
        <h6 class="fw-bold mb-3">Item Pembelian</h6>
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0">
                <thead class="table-light small">
                    <tr>
                        <th style="width: 40px;">#</th>
                        <th>Nama Produk</th>
                        <th class="text-end">Harga Satuan</th>
                        <th class="text-center">Kuantitas</th>
                        <th class="text-end">Diskon Item</th>
                        <th class="text-end">Subtotal</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach($sale->details as $index => $item)
                        @php
                            $returnedQty = (float) $sale->returns
                                ->where('refund_method', '!=', 'none')
                                ->flatMap(fn ($r) => $r->details)
                                ->where('product_id', $item->product_id)
                                ->sum('qty');
                            $netQty = max(0, (float) $item->qty - $returnedQty);
                        @endphp
                        <tr>
                            <td>{{ $index + 1 }}</td>
                            <td>
                                <div class="fw-bold text-dark">{{ $item->product_name }}</div>
                                <small class="text-muted">{{ $item->product?->category?->name ?? '' }}</small>
                            </td>
                            <td class="text-end">Rp {{ number_format($item->selling_price, 0, ',', '.') }}</td>
                            <td class="text-center fw-bold">
                                {{ rtrim(rtrim(number_format((float) $item->qty, 3, ',', '.'), '0'), ',') }} {{ $item->product?->unit?->short_name ?? '' }}
                                @if($returnedQty > 0)
                                    <div class="small text-danger fw-semibold" style="font-size: 0.72rem;">
                                        Diretur: {{ rtrim(rtrim(number_format($returnedQty, 3, ',', '.'), '0'), ',') }} (Netto: {{ rtrim(rtrim(number_format($netQty, 3, ',', '.'), '0'), ',') }})
                                    </div>
                                @endif
                            </td>
                            <td class="text-end text-muted">
                                {{ $item->discount_amount > 0 ? '-Rp ' . number_format($item->discount_amount, 0, ',', '.') : '-' }}
                            </td>
                            <td class="text-end fw-bold">Rp {{ number_format($item->subtotal, 0, ',', '.') }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>

        <div class="row justify-content-end mt-4">
            <div class="col-md-5">
                <div class="list-group list-group-flush border-top">
                    <div class="list-group-item d-flex justify-content-between px-0 py-2 small">
                        <span class="text-muted">Subtotal:</span>
                        <span class="fw-semibold">Rp {{ number_format($sale->subtotal, 0, ',', '.') }}</span>
                    </div>
                    @if($sale->discount_amount > 0)
                        <div class="list-group-item d-flex justify-content-between px-0 py-2 small text-danger">
                            <span>Diskon Nota:</span>
                            <span>-Rp {{ number_format($sale->discount_amount, 0, ',', '.') }}</span>
                        </div>
                    @endif
                    @if($sale->voucher_discount > 0)
                        <div class="list-group-item d-flex justify-content-between px-0 py-2 small text-success fw-semibold">
                            <span><i class="bi bi-ticket-perforated me-1"></i> Voucher ({{ $sale->voucher_code }}):</span>
                            <span>-Rp {{ number_format($sale->voucher_discount, 0, ',', '.') }}</span>
                        </div>
                    @endif
                    @if($sale->tax_amount > 0)
                        <div class="list-group-item d-flex justify-content-between px-0 py-2 small">
                            <span class="text-muted">PPN ({{ $sale->tax_percentage }}%):</span>
                            <span>+Rp {{ number_format($sale->tax_amount, 0, ',', '.') }}</span>
                        </div>
                    @endif
                    @if($sale->shipping_cost > 0)
                        <div class="list-group-item d-flex justify-content-between px-0 py-2 small text-primary">
                            <span><i class="bi bi-truck me-1"></i> Ongkos Kirim:</span>
                            <span>+Rp {{ number_format($sale->shipping_cost, 0, ',', '.') }}</span>
                        </div>
                    @endif
                    <div class="list-group-item d-flex justify-content-between px-0 py-2 fs-5 fw-bold text-primary">
                        <span>Grand Total:</span>
                        <span>Rp {{ number_format($sale->grand_total, 0, ',', '.') }}</span>
                    </div>
                    @if($sale->total_returned > 0)
                        <div class="list-group-item d-flex justify-content-between px-0 py-2 small text-danger fw-semibold">
                            <span>Potongan Retur Barang:</span>
                            <span>-Rp {{ number_format($sale->total_returned, 0, ',', '.') }}</span>
                        </div>
                        <div class="list-group-item d-flex justify-content-between px-0 py-2 fw-bold text-dark bg-light px-2 rounded">
                            <span>Grand Total Bersih (Netto):</span>
                            <span>Rp {{ number_format($sale->net_grand_total, 0, ',', '.') }}</span>
                        </div>
                    @endif
                    <div class="list-group-item d-flex justify-content-between px-0 py-2 small">
                        <span class="text-muted">Uang Dibayar:</span>
                        <span class="fw-semibold">Rp {{ number_format($sale->paid_amount, 0, ',', '.') }}</span>
                    </div>
                    @if($sale->payment_method === 'split' && $sale->payments->isNotEmpty())
                        @foreach($sale->payments as $sp)
                            <div class="list-group-item d-flex justify-content-between px-0 py-1 small text-muted ps-3">
                                <span>&bull; {{ \App\Models\SalePayment::methodLabel($sp->payment_method) }}:</span>
                                <span>Rp {{ number_format($sp->amount, 0, ',', '.') }}</span>
                            </div>
                        @endforeach
                    @endif
                    @if($sale->remaining_debt > 0)
                        <div class="list-group-item d-flex justify-content-between px-0 py-2 small text-danger fw-bold">
                            <span>Sisa Hutang:</span>
                            <span>Rp {{ number_format($sale->remaining_debt, 0, ',', '.') }}</span>
                        </div>
                    @else
                        <div class="list-group-item d-flex justify-content-between px-0 py-2 small text-success fw-bold">
                            <span>Kembalian:</span>
                            <span>Rp {{ number_format($sale->change_amount, 0, ',', '.') }}</span>
                        </div>
                    @endif
                </div>
            </div>
        </div>
    </div>

    <!-- Receivable Payment Allocations History -->
    @if($sale->paymentAllocations && $sale->paymentAllocations->count() > 0)
        <div class="card card-custom p-4 mb-4 border-primary">
            <h6 class="fw-bold mb-3 text-primary"><i class="bi bi-cash-coin me-2"></i> Riwayat Pembayaran / Cicilan Piutang Nota Ini</h6>
            <div class="table-responsive">
                <table class="table table-sm align-middle mb-0">
                    <thead class="table-light small">
                        <tr>
                            <th>No. Kwitansi</th>
                            <th>Tanggal Bayar</th>
                            <th>Metode</th>
                            <th>Petugas</th>
                            <th class="text-end">Nominal Dialokasikan</th>
                            <th class="text-center">Struk</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach($sale->paymentAllocations as $alloc)
                            <tr>
                                <td class="fw-bold font-monospace">{{ $alloc->receivablePayment?->payment_number }}</td>
                                <td>{{ $alloc->receivablePayment?->payment_date?->format('d/m/Y H:i') }}</td>
                                <td><span class="badge bg-light text-dark border text-uppercase">{{ $alloc->receivablePayment?->payment_method }}</span></td>
                                <td>{{ $alloc->receivablePayment?->user?->name ?? '-' }}</td>
                                <td class="text-end fw-bold text-success">Rp {{ number_format($alloc->amount, 0, ',', '.') }}</td>
                                <td class="text-center">
                                    @if($alloc->receivable_payment_id)
                                        <a href="{{ route('receivables.payment.receipt', $alloc->receivable_payment_id) }}" target="_blank" class="btn btn-light border btn-sm py-0 px-2" title="Cetak Bukti Bayar">
                                            <i class="bi bi-printer"></i>
                                        </a>
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>
    @endif

    <!-- Return History if Exists -->
    @if($sale->returns->count() > 0)
        <div class="card card-custom p-4 border-warning">
            <h6 class="fw-bold mb-3 text-warning"><i class="bi bi-arrow-counterclockwise me-2"></i> Riwayat Retur untuk Transaksi Ini</h6>
            <div class="table-responsive">
                <table class="table table-sm align-middle mb-0">
                    <thead class="table-light small">
                        <tr>
                            <th>No. Retur</th>
                            <th>Tanggal</th>
                            <th>Total Refund</th>
                            <th>Metode Refund</th>
                            <th>Catatan</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach($sale->returns as $ret)
                            <tr>
                                <td class="fw-bold font-monospace">{{ $ret->return_number }}</td>
                                <td>{{ $ret->return_date->format('d/m/Y H:i') }}</td>
                                <td class="fw-bold text-danger">Rp {{ number_format($ret->total_refund, 0, ',', '.') }}</td>
                                <td><span class="badge bg-light text-dark border text-uppercase">{{ $ret->refund_method }}</span></td>
                                <td class="small text-muted">{{ $ret->notes ?? '-' }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>
    @endif
</div>

@include('sales.partials.wa_invoice_modal')
@endsection
