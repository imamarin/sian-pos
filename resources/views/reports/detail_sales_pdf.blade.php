<!DOCTYPE html>
<html>
<head>
    <meta charset="utf-8">
    <title>{{ $title }}</title>
    <style>
        @page { margin: 12mm 10mm; }
        body { font-family: 'Helvetica Neue', Helvetica, Arial, sans-serif; font-size: 9.5px; color: #222; line-height: 1.3; }
        .header-table { width: 100%; border-bottom: 2px solid #222; padding-bottom: 8px; margin-bottom: 10px; }
        .store-title { font-size: 15px; font-weight: bold; color: #111; text-transform: uppercase; }
        .store-sub { font-size: 8.5px; color: #555; margin-top: 2px; }
        .report-title { font-size: 12.5px; font-weight: bold; text-align: center; text-transform: uppercase; margin-top: 4px; margin-bottom: 2px; letter-spacing: 0.4px; }
        .report-meta { text-align: center; font-size: 9px; color: #555; margin-bottom: 10px; }
        table.summary-table { width: 100%; border-collapse: collapse; margin-bottom: 10px; }
        table.summary-table td { padding: 5px 8px; border: 1px solid #cbd5e1; background: #f8fafc; font-size: 9px; }
        table.data-table { width: 100%; border-collapse: collapse; margin-bottom: 14px; }
        table.data-table th { background-color: #f1f5f9; color: #111; padding: 5px 5px; text-align: left; border: 1px solid #94a3b8; font-size: 8.8px; }
        table.data-table td { padding: 5px; border: 1px solid #cbd5e1; font-size: 8.5px; vertical-align: top; }
        table.data-table tr:nth-child(even) td { background-color: #fafafa; }
        .text-right { text-align: right; }
        .text-center { text-align: center; }
        .fw-bold { font-weight: bold; }
        .text-muted { color: #64748b; }
        .text-danger { color: #b91c1c; }
        .text-success { color: #15803d; }
        .item-line { margin-bottom: 2px; }
        .meta-line { font-size: 7.8px; color: #64748b; margin-top: 2px; }
        .extras-line { font-size: 7.8px; color: #475569; margin-top: 3px; padding-top: 2px; border-top: 1px dashed #cbd5e1; }
        .signature-table { width: 100%; margin-top: 24px; page-break-inside: avoid; }
        .signature-table td { text-align: center; vertical-align: top; font-size: 9px; }
    </style>
</head>
<body>
    <table class="header-table">
        <tr>
            <td style="vertical-align: middle;">
                <div class="store-title">{{ $settings['store_name'] }}</div>
                <div class="store-sub">{{ $settings['store_address'] }} &bull; Telp: {{ $settings['store_phone'] }}</div>
            </td>
            <td style="text-align: right; vertical-align: middle; font-size: 8.5px; color: #666;">
                Dicetak: {{ now()->format('d/m/Y H:i') }}<br>
                Petugas: {{ auth()->user()->name ?? 'Admin' }}
            </td>
        </tr>
    </table>

    <div class="report-title">{{ $title }}</div>
    <div class="report-meta">{{ $subtitle }}</div>

    <table class="summary-table">
        <tr>
            <td style="width: 50%;">Jumlah Transaksi: <strong>{{ number_format(count($rows), 0, ',', '.') }} Transaksi</strong></td>
            <td style="width: 50%;" class="text-right">{{ $totalLabel }}: <strong>Rp {{ number_format($totalAmount, 0, ',', '.') }}</strong></td>
        </tr>
    </table>

    <table class="data-table">
        <thead>
            <tr>
                <th style="width: 4%;" class="text-center">#</th>
                <th style="width: 17%;">Tanggal &amp; No. Nota</th>
                <th style="width: 16%;">Customer</th>
                <th>Barang yang Dibeli</th>
                <th style="width: 12%;" class="text-center">Metode / Status</th>
                <th style="width: 13%;" class="text-right">Nominal</th>
            </tr>
        </thead>
        <tbody>
            @forelse($rows as $idx => $r)
                @php
                    $statusLabel = match($r['payment_status']) {
                        'paid' => 'Lunas',
                        'partial' => 'Sebagian',
                        default => 'Belum Lunas',
                    };
                @endphp
                <tr>
                    <td class="text-center">{{ $idx + 1 }}</td>
                    <td>
                        <div class="fw-bold">{{ $r['invoice_number'] }}</div>
                        <div class="meta-line">{{ $r['date_label'] }}</div>
                        <div class="meta-line">Kasir: {{ $r['cashier_name'] }}</div>
                    </td>
                    <td>
                        <div class="fw-bold">{{ $r['customer_name'] }}</div>
                        @if(!empty($r['customer_level']))
                            <div class="meta-line">Level: {{ $r['customer_level'] }}</div>
                        @endif
                        @if(!empty($r['customer_phone']))
                            <div class="meta-line">{{ $r['customer_phone'] }}</div>
                        @endif
                    </td>
                    <td>
                        @foreach($r['items'] as $item)
                            @php
                                $qtyText = fmod((float) $item['qty'], 1.0) == 0.0
                                    ? number_format((float) $item['qty'], 0, ',', '.')
                                    : rtrim(rtrim(number_format((float) $item['qty'], 3, ',', '.'), '0'), ',');
                            @endphp
                            <div class="item-line">
                                <strong>{{ $item['name'] }}</strong>
                                ({{ $qtyText }} {{ $item['unit'] }} &times; Rp {{ number_format($item['price'], 0, ',', '.') }})
                                @if(($item['discount'] ?? 0) > 0)
                                    <span class="text-danger">[diskon -Rp {{ number_format($item['discount'], 0, ',', '.') }}]</span>
                                @endif
                                — <strong>Rp {{ number_format($item['subtotal'], 0, ',', '.') }}</strong>
                            </div>
                        @endforeach

                        @php
                            $extras = [];
                            if (($r['discount_amount'] ?? 0) > 0) {
                                $extras[] = 'Diskon Nota: -Rp ' . number_format($r['discount_amount'], 0, ',', '.');
                            }
                            if (($r['voucher_discount'] ?? 0) > 0) {
                                $vCode = !empty($r['voucher_code']) ? " ({$r['voucher_code']})" : '';
                                $extras[] = "Voucher{$vCode}: -Rp " . number_format($r['voucher_discount'], 0, ',', '.');
                            }
                            if (($r['shipping_cost'] ?? 0) > 0) {
                                $extras[] = 'Ongkir: +Rp ' . number_format($r['shipping_cost'], 0, ',', '.');
                            }
                            if (($r['tax_amount'] ?? 0) > 0) {
                                $extras[] = 'PPN: Rp ' . number_format($r['tax_amount'], 0, ',', '.');
                            }
                        @endphp
                        @if(!empty($extras))
                            <div class="extras-line">{{ implode(' | ', $extras) }}</div>
                        @endif
                    </td>
                    <td class="text-center">
                        <div class="fw-bold">{{ $r['payment_method'] }}</div>
                        <div class="meta-line">{{ $statusLabel }}</div>
                        @if(!empty($r['is_split']))
                            <div class="meta-line" style="color: #b45309;"><strong>Split Payment</strong></div>
                        @endif
                    </td>
                    <td class="text-right">
                        <div class="fw-bold">Rp {{ number_format($r['amount'], 0, ',', '.') }}</div>
                        @if(($r['returned_amount'] ?? 0) > 0)
                            <div class="meta-line" style="text-decoration: line-through;">Rp {{ number_format($r['gross_total'], 0, ',', '.') }}</div>
                            <div class="meta-line text-danger">Retur: -Rp {{ number_format($r['returned_amount'], 0, ',', '.') }}</div>
                        @elseif(!empty($r['is_split']))
                            <div class="meta-line">Total Nota: Rp {{ number_format($r['gross_total'], 0, ',', '.') }}</div>
                            @if(!empty($r['split_note']))
                                <div class="meta-line">{{ $r['split_note'] }}</div>
                            @endif
                        @endif
                    </td>
                </tr>
            @empty
                <tr>
                    <td colspan="6" class="text-center" style="padding: 15px; color: #888;">Tidak ada data transaksi.</td>
                </tr>
            @endforelse
        </tbody>
        <tfoot>
            <tr class="fw-bold" style="background-color: #f1f5f9;">
                <td colspan="5" class="text-right">{{ strtoupper($totalLabel) }}:</td>
                <td class="text-right">Rp {{ number_format($totalAmount, 0, ',', '.') }}</td>
            </tr>
        </tfoot>
    </table>

    <table class="signature-table">
        <tr>
            <td style="width: 50%;">
                <p style="margin-bottom: 45px;">Disiapkan Oleh,</p>
                <p class="fw-bold" style="text-decoration: underline; margin-bottom: 2px;">{{ auth()->user()->name ?? 'Admin' }}</p>
                <span style="color: #666;">Bagian Kasir / Keuangan</span>
            </td>
            <td style="width: 50%;">
                <p style="margin-bottom: 45px;">Mengetahui &amp; Menyetujui,</p>
                <p class="fw-bold" style="text-decoration: underline; margin-bottom: 2px;">( .................................................. )</p>
                <span style="color: #666;">Owner / Manajer Toko</span>
            </td>
        </tr>
    </table>
</body>
</html>
