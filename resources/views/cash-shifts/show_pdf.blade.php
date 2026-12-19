<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <title>Laporan Audit &amp; Rekonsiliasi Shift Kasir #{{ $cashShift->id }}</title>
    <style>
        @page { margin: 12mm 10mm; }
        body {
            font-family: 'Helvetica Neue', Helvetica, Arial, sans-serif;
            font-size: 9.5px;
            color: #1f2937;
            line-height: 1.35;
        }
        .header-table {
            width: 100%;
            border-bottom: 2px solid #1f2937;
            padding-bottom: 8px;
            margin-bottom: 10px;
        }
        .store-title {
            font-size: 15px;
            font-weight: bold;
            color: #111827;
            text-transform: uppercase;
        }
        .store-sub {
            font-size: 8.5px;
            color: #4b5563;
            margin-top: 2px;
        }
        .report-title {
            font-size: 12.5px;
            font-weight: bold;
            text-align: center;
            text-transform: uppercase;
            margin-top: 4px;
            margin-bottom: 3px;
            letter-spacing: 0.4px;
        }
        .report-meta {
            text-align: center;
            font-size: 9px;
            color: #4b5563;
            margin-bottom: 12px;
        }
        .section-title {
            font-size: 10.5px;
            font-weight: bold;
            color: #111827;
            margin: 12px 0 6px 0;
            padding: 4px 7px;
            background: #eef2ff;
            border-left: 3px solid #2563eb;
        }
        table.summary-table {
            width: 100%;
            border-collapse: collapse;
            margin-bottom: 10px;
        }
        table.summary-table td {
            padding: 5px 7px;
            border: 1px solid #cbd5e1;
            background: #f8fafc;
            font-size: 9px;
            vertical-align: top;
        }
        table.data-table {
            width: 100%;
            border-collapse: collapse;
            margin-bottom: 10px;
        }
        table.data-table th {
            background-color: #f1f5f9;
            color: #111827;
            padding: 5px 5px;
            text-align: left;
            border: 1px solid #94a3b8;
            font-size: 8.5px;
        }
        table.data-table td {
            padding: 4.5px 5px;
            border: 1px solid #cbd5e1;
            font-size: 8.5px;
            vertical-align: top;
        }
        table.data-table tr:nth-child(even) td {
            background-color: #fafafa;
        }
        table.data-table tfoot td {
            background-color: #f1f5f9;
            font-weight: bold;
            border-top: 1.5px solid #64748b;
        }
        .text-right { text-align: right; }
        .text-center { text-align: center; }
        .fw-bold { font-weight: bold; }
        .text-muted { color: #6b7280; }
        .text-success { color: #15803d; }
        .text-danger { color: #b91c1c; }
        .text-primary { color: #1d4ed8; }
        .text-warning { color: #b45309; }
        .highlight-row td {
            background-color: #fef3c7 !important;
            font-weight: bold;
        }
        .light-row td {
            background-color: #f1f5f9 !important;
            font-weight: bold;
        }
        .badge {
            display: inline-block;
            padding: 1px 5px;
            border-radius: 3px;
            font-size: 7.5px;
            font-weight: bold;
            background: #e5e7eb;
            color: #374151;
            text-transform: uppercase;
        }
        .badge-success { background: #dcfce7; color: #166534; }
        .badge-danger { background: #fee2e2; color: #991b1b; }
        .badge-warning { background: #fef3c7; color: #92400e; }
        .sub-note {
            font-size: 7.5px;
            color: #b91c1c;
            margin-top: 2px;
        }
        .item-list {
            margin: 0;
            padding-left: 11px;
        }
        .item-list li {
            margin-bottom: 1.5px;
        }
        .signature-table {
            width: 100%;
            margin-top: 22px;
            page-break-inside: avoid;
        }
        .signature-table td {
            text-align: center;
            vertical-align: top;
            font-size: 9px;
        }
    </style>
</head>
<body>
@php
    $completedSales = $cashShift->sales->where('status', 'completed');
    $totalGrandTotal = (float) $completedSales->sum('grand_total');
    $totalPaidAmount = (float) $completedSales->sum('paid_amount');
    $totalChangeAmount = (float) $completedSales->sum('change_amount');
    $totalNetPaid = (float) $completedSales->sum(fn ($s) => min((float) $s->grand_total, (float) $s->paid_amount));
    $totalRemainingDebt = (float) $completedSales->sum(fn ($s) => max(0, (float) $s->grand_total - (float) $s->paid_amount));

    $methodMap = [];
    foreach ($completedSales as $sale) {
        if ($sale->payment_method === 'split' && $sale->payments && $sale->payments->isNotEmpty()) {
            foreach ($sale->payments as $sp) {
                $m = $sp->payment_method;
                if (!isset($methodMap[$m])) {
                    $methodMap[$m] = ['method' => $m, 'count' => 0, 'grand_total' => 0.0, 'net_paid' => 0.0, 'remaining_debt' => 0.0];
                }
                $methodMap[$m]['count'] += 1;
                $methodMap[$m]['grand_total'] += (float) $sp->amount;
                $methodMap[$m]['net_paid'] += (float) $sp->amount;
            }
        } else {
            $m = $sale->payment_method;
            if (!isset($methodMap[$m])) {
                $methodMap[$m] = ['method' => $m, 'count' => 0, 'grand_total' => 0.0, 'net_paid' => 0.0, 'remaining_debt' => 0.0];
            }
            $methodMap[$m]['count'] += 1;
            $methodMap[$m]['grand_total'] += (float) $sale->grand_total;
            $methodMap[$m]['net_paid'] += min((float) $sale->grand_total, (float) $sale->paid_amount);
            $methodMap[$m]['remaining_debt'] += max(0.0, (float) $sale->grand_total - (float) $sale->paid_amount);
        }
    }
    $salesByMethod = collect($methodMap);

    $soldProducts = collect();
    foreach ($completedSales as $sale) {
        foreach ($sale->details as $detail) {
            $key = $detail->product_id . '_' . $detail->selling_price;
            if ($soldProducts->has($key)) {
                $existing = $soldProducts->get($key);
                $existing['qty'] += (float) $detail->qty;
                $existing['discount'] += (float) $detail->discount_amount;
                $existing['subtotal'] += (float) $detail->subtotal;
                $soldProducts->put($key, $existing);
            } else {
                $soldProducts->put($key, [
                    'product_name' => $detail->product_name,
                    'unit' => $detail->product?->unit?->short_name ?? '',
                    'selling_price' => (float) $detail->selling_price,
                    'qty' => (float) $detail->qty,
                    'discount' => (float) $detail->discount_amount,
                    'subtotal' => (float) $detail->subtotal,
                ]);
            }
        }
    }
    $soldProducts = $soldProducts->sortByDesc('subtotal')->values();
    $nonSaleCashTransactions = $cashShift->transactions->where('category', '!=', 'sale');
@endphp

    <!-- Kop Header Toko -->
    <table class="header-table">
        <tr>
            <td style="vertical-align: middle;">
                <div class="store-title">{{ $settings['store_name'] ?? 'Kasir POS' }}</div>
                <div class="store-sub">
                    {{ $settings['store_address'] ?? '-' }} &bull; Telp: {{ $settings['store_phone'] ?? '-' }}
                    @if($cashShift->branch)
                        &bull; Cabang: <strong>{{ $cashShift->branch->name }}</strong>
                    @endif
                </div>
            </td>
            <td style="text-align: right; vertical-align: middle; font-size: 8.5px; color: #4b5563;">
                Dicetak: {{ now()->format('d/m/Y H:i') }}<br>
                Oleh: {{ auth()->user()->name ?? 'Admin' }}
            </td>
        </tr>
    </table>

    <div class="report-title">Laporan Audit &amp; Rekonsiliasi Shift Kasir #{{ $cashShift->id }}</div>
    <div class="report-meta">
        Kasir: <strong>{{ $cashShift->user?->name ?? '-' }}</strong> &bull;
        Status: <strong>{{ $cashShift->status === 'closed' ? 'Closed (Ditutup)' : 'Open (Aktif)' }}</strong> &bull;
        Buka: <strong>{{ $cashShift->opened_at->format('d/m/Y H:i') }}</strong> &bull;
        Tutup: <strong>{{ $cashShift->closed_at ? $cashShift->closed_at->format('d/m/Y H:i') : 'Masih Terbuka' }}</strong>
    </div>

    <!-- Ringkasan Shift -->
    <table class="summary-table">
        <tr>
            <td style="width: 25%;">
                <span class="text-muted">Total Transaksi</span><br>
                <strong class="text-primary">{{ $completedSales->count() }} Nota (Rp {{ number_format($totalGrandTotal, 0, ',', '.') }})</strong>
            </td>
            <td style="width: 25%;">
                <span class="text-muted">Total Uang Dibayar</span><br>
                <strong>Rp {{ number_format($totalPaidAmount, 0, ',', '.') }}</strong>
            </td>
            <td style="width: 25%;">
                <span class="text-muted">Total Kembalian</span><br>
                <strong class="text-warning">Rp {{ number_format($totalChangeAmount, 0, ',', '.') }}</strong>
            </td>
            <td style="width: 25%;">
                <span class="text-muted">Catatan Shift</span><br>
                <span>{{ $cashShift->notes ?? '-' }}</span>
            </td>
        </tr>
    </table>

    <!-- Informasi Kelebihan Uang Shift (jika ada) -->
    @if($cashShift->hasOverage())
        <table class="summary-table" style="border: 1.5px solid #2563eb;">
            <tr>
                <td style="background: #eff6ff;">
                    <strong class="text-primary">INFORMASI KELEBIHAN UANG SHIFT: +Rp {{ number_format($cashShift->difference, 0, ',', '.') }}</strong><br>
                    <span>Penyebab: <strong>{{ $cashShift->overage_reason ?: '-' }}</strong></span>
                    @if($cashShift->overage_notes)
                        &nbsp;&bull;&nbsp; <span>Keterangan Kasir: {{ $cashShift->overage_notes }}</span>
                    @endif
                    <br>
                    <span class="text-muted">
                        Status Konfirmasi:
                        @if($cashShift->isOverageAcknowledged())
                            <strong>Sudah Diketahui</strong> oleh {{ $cashShift->overageAcknowledgedBy?->name ?? 'Admin' }} ({{ $cashShift->overage_acknowledged_at->format('d/m/Y H:i') }})
                        @else
                            <strong>Belum Diketahui / Menunggu Konfirmasi Owner/Admin</strong>
                        @endif
                    </span>
                </td>
            </tr>
        </table>
    @endif

    <!-- 1. Rekonsiliasi Kas Laci Fisik -->
    <div class="section-title">1. Rekonsiliasi Kas Laci Fisik</div>
    <table class="data-table">
        <tbody>
            <tr>
                <td style="width: 68%;">1. Saldo Modal Awal Laci</td>
                <td class="text-right fw-bold">Rp {{ number_format($cashShift->opening_cash, 0, ',', '.') }}</td>
            </tr>
            <tr>
                <td>2. Penjualan Tunai (+)</td>
                <td class="text-right fw-bold text-success">+ Rp {{ number_format($summary['cash_sales'], 0, ',', '.') }}</td>
            </tr>
            <tr>
                <td>3. Kas Masuk Operasional / DP / Pelunasan Piutang Tunai (+)</td>
                <td class="text-right fw-bold text-success">+ Rp {{ number_format($summary['cash_in'], 0, ',', '.') }}</td>
            </tr>
            <tr>
                <td>
                    4. Pengeluaran Kas / Biaya (-)
                    @if(($summary['shipping_cash_out'] ?? 0) > 0)
                        <div class="sub-note">Termasuk Talangan Ongkir Kurir dari Laci: Rp {{ number_format($summary['shipping_cash_out'], 0, ',', '.') }}</div>
                    @endif
                    @if(($summary['change_cash_out'] ?? 0) > 0)
                        <div class="sub-note">Termasuk Kembalian Tunai Pembayaran Non-Tunai/QRIS dari Laci: Rp {{ number_format($summary['change_cash_out'], 0, ',', '.') }}</div>
                    @endif
                </td>
                <td class="text-right fw-bold text-danger">- Rp {{ number_format($summary['cash_out'], 0, ',', '.') }}</td>
            </tr>
            <tr>
                <td>5. Refund Retur Tunai (-)</td>
                <td class="text-right fw-bold text-danger">- Rp {{ number_format($summary['cash_refunds'], 0, ',', '.') }}</td>
            </tr>
            <tr class="light-row">
                <td>Saldo Kas Sistem yang Seharusnya (Expected)</td>
                <td class="text-right text-primary">Rp {{ number_format($cashShift->closing_cash_system ?? $summary['expected_cash'], 0, ',', '.') }}</td>
            </tr>
            <tr class="light-row">
                <td>Saldo Kas Fisik Nyata di Tangan (Actual)</td>
                <td class="text-right">Rp {{ number_format($cashShift->closing_cash_actual ?? 0, 0, ',', '.') }}</td>
            </tr>
            <tr class="highlight-row">
                <td>Selisih Kas (Discrepancy)</td>
                <td class="text-right {{ $cashShift->difference < 0 ? 'text-danger' : ($cashShift->difference > 0 ? 'text-primary' : 'text-success') }}">
                    @if($cashShift->difference == 0)
                        Rp 0 (Cocok)
                    @elseif($cashShift->difference > 0)
                        + Rp {{ number_format($cashShift->difference, 0, ',', '.') }} (Kelebihan)
                    @else
                        - Rp {{ number_format(abs($cashShift->difference), 0, ',', '.') }} (Kekurangan)
                    @endif
                </td>
            </tr>
        </tbody>
    </table>

    <!-- 2. Rekap Penjualan per Metode Bayar -->
    <div class="section-title">2. Rekap Penjualan per Metode Bayar</div>
    <table class="data-table">
        <thead>
            <tr>
                <th>Metode Pembayaran</th>
                <th class="text-center" style="width: 12%;">Nota</th>
                <th class="text-right" style="width: 24%;">Total Nilai</th>
                <th class="text-right" style="width: 24%;">Diterima (Net)</th>
            </tr>
        </thead>
        <tbody>
            @forelse($salesByMethod as $m)
                @php
                    $methodLabel = match($m['method']) {
                        'cash' => 'Tunai (Cash)',
                        'qris' => 'QRIS',
                        'transfer' => 'Transfer Bank',
                        'debit' => 'Kartu Debit',
                        'credit' => 'Kartu Kredit',
                        'debt' => 'Hutang / Tempo',
                        default => strtoupper($m['method']),
                    };
                @endphp
                <tr>
                    <td class="fw-bold">{{ $methodLabel }}</td>
                    <td class="text-center">{{ $m['count'] }}</td>
                    <td class="text-right">Rp {{ number_format($m['grand_total'], 0, ',', '.') }}</td>
                    <td class="text-right fw-bold text-success">Rp {{ number_format($m['net_paid'], 0, ',', '.') }}</td>
                </tr>
            @empty
                <tr>
                    <td colspan="4" class="text-center text-muted" style="padding: 10px;">Belum ada penjualan pada shift ini.</td>
                </tr>
            @endforelse
        </tbody>
        @if($salesByMethod->count() > 0)
            <tfoot>
                <tr>
                    <td>TOTAL OMSET SHIFT</td>
                    <td class="text-center">{{ $completedSales->count() }}</td>
                    <td class="text-right text-primary">Rp {{ number_format($totalGrandTotal, 0, ',', '.') }}</td>
                    <td class="text-right text-success">Rp {{ number_format($totalNetPaid, 0, ',', '.') }}</td>
                </tr>
                <tr>
                    <td colspan="3" class="text-muted">Total Uang Dibayar Pelanggan</td>
                    <td class="text-right">Rp {{ number_format($totalPaidAmount, 0, ',', '.') }}</td>
                </tr>
                <tr>
                    <td colspan="3" class="text-muted">Total Uang Kembalian</td>
                    <td class="text-right text-warning">Rp {{ number_format($totalChangeAmount, 0, ',', '.') }}</td>
                </tr>
                @if($totalRemainingDebt > 0)
                    <tr>
                        <td colspan="3" class="text-danger">Total Sisa Piutang (Belum Dibayar)</td>
                        <td class="text-right text-danger">Rp {{ number_format($totalRemainingDebt, 0, ',', '.') }}</td>
                    </tr>
                @endif
            </tfoot>
        @endif
    </table>

    <!-- 3. Rincian Transaksi Penjualan Selama Shift -->
    <div class="section-title">3. Rincian Transaksi Penjualan Selama Shift ({{ $cashShift->sales->count() }} Nota)</div>
    <table class="data-table">
        <thead>
            <tr>
                <th class="text-center" style="width: 4%;">#</th>
                <th style="width: 15%;">No. Nota &amp; Waktu</th>
                <th style="width: 12%;">Pelanggan</th>
                <th>Rincian Item Produk Terjual</th>
                <th class="text-center" style="width: 11%;">Metode</th>
                <th class="text-right" style="width: 11%;">Total Nota</th>
                <th class="text-right" style="width: 11%;">Uang Dibayar</th>
                <th class="text-right" style="width: 10%;">Kembalian</th>
            </tr>
        </thead>
        <tbody>
            @forelse($cashShift->sales as $idx => $sale)
                @php
                    $paidAmount = (float) $sale->paid_amount;
                    $changeAmount = (float) $sale->change_amount;
                    $remDebt = max(0, (float) $sale->grand_total - $paidAmount);
                @endphp
                <tr>
                    <td class="text-center">{{ $idx + 1 }}</td>
                    <td>
                        <div class="fw-bold text-primary">{{ $sale->invoice_number }}</div>
                        <div class="text-muted" style="font-size: 7.5px;">{{ $sale->transaction_date->format('d/m/Y H:i') }}</div>
                    </td>
                    <td>
                        <div class="fw-bold">{{ $sale->customer?->name ?? 'Umum' }}</div>
                        @if($sale->customer?->phone)
                            <div class="text-muted" style="font-size: 7.5px;">{{ $sale->customer->phone }}</div>
                        @endif
                    </td>
                    <td>
                        <ul class="item-list">
                            @foreach($sale->details as $item)
                                <li>
                                    <strong>{{ $item->product_name }}</strong>
                                    ({{ rtrim(rtrim(number_format((float) $item->qty, 3, ',', '.'), '0'), ',') }} {{ $item->product?->unit?->short_name ?? '' }} &times; Rp {{ number_format($item->selling_price, 0, ',', '.') }}
                                    @if($item->discount_amount > 0)
                                        - Diskon Rp {{ number_format($item->discount_amount, 0, ',', '.') }}
                                    @endif
                                    = <strong>Rp {{ number_format($item->subtotal, 0, ',', '.') }}</strong>)
                                </li>
                            @endforeach
                        </ul>
                        @if($sale->discount_amount > 0 || $sale->shipping_cost > 0 || $sale->tax_amount > 0)
                            <div class="text-muted" style="font-size: 7.5px; margin-top: 2px;">
                                @if($sale->discount_amount > 0)
                                    <span class="text-danger">Diskon Nota: -Rp {{ number_format($sale->discount_amount, 0, ',', '.') }}</span> &nbsp;
                                @endif
                                @if($sale->tax_amount > 0)
                                    <span>PPN: +Rp {{ number_format($sale->tax_amount, 0, ',', '.') }}</span> &nbsp;
                                @endif
                                @if($sale->shipping_cost > 0)
                                    <span class="text-primary">Ongkir: +Rp {{ number_format($sale->shipping_cost, 0, ',', '.') }}</span>
                                @endif
                            </div>
                        @endif
                    </td>
                    <td class="text-center">
                        <span class="badge">{{ $sale->payment_method === 'debt' ? 'TEMPO' : $sale->payment_method }}</span>
                        @if($sale->payment_method === 'debt' && $sale->dp_payment_method)
                            <div style="font-size: 7px; margin-top: 2px;">DP: {{ strtoupper($sale->dp_payment_method) }}</div>
                        @elseif($sale->payment_method === 'split' && $sale->payments && $sale->payments->isNotEmpty())
                            <div style="font-size: 7px; margin-top: 2px;">
                                @foreach($sale->payments as $sp)
                                    <div>{{ strtoupper($sp->payment_method) }}: Rp {{ number_format($sp->amount, 0, ',', '.') }}</div>
                                @endforeach
                            </div>
                        @endif
                        <div style="margin-top: 2px;">
                            @if($sale->payment_status === 'paid')
                                <span class="badge badge-success">Lunas</span>
                            @elseif($sale->payment_status === 'partial')
                                <span class="badge badge-warning">Cicilan</span>
                            @else
                                <span class="badge badge-danger">Hutang</span>
                            @endif
                        </div>
                    </td>
                    <td class="text-right fw-bold">Rp {{ number_format($sale->grand_total, 0, ',', '.') }}</td>
                    <td class="text-right">
                        <div class="fw-bold text-success">Rp {{ number_format($paidAmount, 0, ',', '.') }}</div>
                        @if($remDebt > 0)
                            <div class="text-danger" style="font-size: 7.5px;">Hutang: Rp {{ number_format($remDebt, 0, ',', '.') }}</div>
                        @endif
                    </td>
                    <td class="text-right">
                        @if($changeAmount > 0)
                            <span class="fw-bold text-warning">Rp {{ number_format($changeAmount, 0, ',', '.') }}</span>
                        @else
                            <span class="text-muted">-</span>
                        @endif
                    </td>
                </tr>
            @empty
                <tr>
                    <td colspan="8" class="text-center text-muted" style="padding: 12px;">Tidak ada transaksi penjualan selama shift ini.</td>
                </tr>
            @endforelse
        </tbody>
        @if($cashShift->sales->count() > 0)
            <tfoot>
                <tr>
                    <td colspan="5" class="text-right">TOTAL PENJUALAN SHIFT:</td>
                    <td class="text-right text-primary">Rp {{ number_format($totalGrandTotal, 0, ',', '.') }}</td>
                    <td class="text-right text-success">
                        Rp {{ number_format($totalPaidAmount, 0, ',', '.') }}
                        @if($totalRemainingDebt > 0)
                            <div class="text-danger" style="font-size: 7.5px;">Piutang: Rp {{ number_format($totalRemainingDebt, 0, ',', '.') }}</div>
                        @endif
                    </td>
                    <td class="text-right text-warning">Rp {{ number_format($totalChangeAmount, 0, ',', '.') }}</td>
                </tr>
            </tfoot>
        @endif
    </table>

    <!-- 4. Rekapitulasi Produk Terjual Selama Shift -->
    @if($soldProducts->count() > 0)
        <div class="section-title">4. Rekapitulasi Item Produk Terjual Selama Shift</div>
        <table class="data-table">
            <thead>
                <tr>
                    <th class="text-center" style="width: 5%;">#</th>
                    <th>Nama Produk</th>
                    <th class="text-right" style="width: 15%;">Harga Jual</th>
                    <th class="text-center" style="width: 14%;">Total Qty</th>
                    <th class="text-right" style="width: 14%;">Diskon Item</th>
                    <th class="text-right" style="width: 16%;">Total Subtotal</th>
                </tr>
            </thead>
            <tbody>
                @foreach($soldProducts as $index => $prod)
                    <tr>
                        <td class="text-center">{{ $index + 1 }}</td>
                        <td class="fw-bold">{{ $prod['product_name'] }}</td>
                        <td class="text-right">Rp {{ number_format($prod['selling_price'], 0, ',', '.') }}</td>
                        <td class="text-center fw-bold">{{ rtrim(rtrim(number_format($prod['qty'], 3, ',', '.'), '0'), ',') }} {{ $prod['unit'] }}</td>
                        <td class="text-right text-muted">{{ $prod['discount'] > 0 ? '-Rp ' . number_format($prod['discount'], 0, ',', '.') : '-' }}</td>
                        <td class="text-right fw-bold">Rp {{ number_format($prod['subtotal'], 0, ',', '.') }}</td>
                    </tr>
                @endforeach
            </tbody>
            <tfoot>
                <tr>
                    <td colspan="5" class="text-right">TOTAL SUBTOTAL PRODUK TERJUAL:</td>
                    <td class="text-right text-primary">Rp {{ number_format($soldProducts->sum('subtotal'), 0, ',', '.') }}</td>
                </tr>
            </tfoot>
        </table>
    @endif

    <!-- 5. Riwayat Mutasi Kas Operasional / Lainnya -->
    @if($nonSaleCashTransactions->count() > 0)
        <div class="section-title">5. Riwayat Mutasi Kas Operasional / Lainnya Selama Shift</div>
        <table class="data-table">
            <thead>
                <tr>
                    <th style="width: 15%;">Waktu</th>
                    <th style="width: 12%;">Tipe Kas</th>
                    <th style="width: 15%;">Kategori</th>
                    <th>Keterangan</th>
                    <th class="text-right" style="width: 16%;">Nominal</th>
                </tr>
            </thead>
            <tbody>
                @foreach($nonSaleCashTransactions as $tx)
                    <tr>
                        <td>{{ $tx->transaction_date ? $tx->transaction_date->format('d/m/Y H:i') : $tx->created_at->format('d/m/Y H:i') }}</td>
                        <td>
                            @if($tx->type === 'in')
                                <span class="badge badge-success">Kas Masuk</span>
                            @else
                                <span class="badge badge-danger">Kas Keluar</span>
                            @endif
                        </td>
                        <td><span class="badge">{{ $tx->category }}</span></td>
                        <td>
                            <div>{{ $tx->description ?? '-' }}</div>
                            @if($tx->reference instanceof \App\Models\Sale && in_array($tx->category, ['receivable_dp', 'change']))
                                <div class="text-muted" style="font-size: 7.5px;">
                                    Uang Dibayar: Rp {{ number_format((float) $tx->reference->paid_amount, 0, ',', '.') }} &bull;
                                    Kembalian: Rp {{ number_format((float) $tx->reference->change_amount, 0, ',', '.') }}
                                </div>
                            @endif
                        </td>
                        <td class="text-right fw-bold {{ $tx->type === 'in' ? 'text-success' : 'text-danger' }}">
                            {{ $tx->type === 'in' ? '+' : '-' }}Rp {{ number_format($tx->amount, 0, ',', '.') }}
                        </td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    @endif

    <!-- Tanda Tangan -->
    <table class="signature-table">
        <tr>
            <td style="width: 50%;">
                <p style="margin-bottom: 45px;">Diserahkan Oleh (Kasir),</p>
                <p class="fw-bold" style="text-decoration: underline; margin-bottom: 2px;">{{ $cashShift->user?->name ?? 'Kasir' }}</p>
            </td>
            <td style="width: 50%;">
                <p style="margin-bottom: 45px;">Diperiksa &amp; Diterima Oleh (Owner / Admin),</p>
                <p class="fw-bold" style="text-decoration: underline; margin-bottom: 2px;">( ........................................ )</p>
            </td>
        </tr>
    </table>
</body>
</html>
