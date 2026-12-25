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
        table.data-table th { background-color: #f1f5f9; color: #111; padding: 5px; text-align: left; border: 1px solid #94a3b8; font-size: 8.8px; }
        table.data-table td { padding: 5px; border: 1px solid #cbd5e1; font-size: 8.5px; vertical-align: top; }
        table.data-table tr:nth-child(even) td { background-color: #fafafa; }
        .text-right { text-align: right; }
        .text-center { text-align: center; }
        .fw-bold { font-weight: bold; }
        .meta-line { font-size: 7.8px; color: #64748b; margin-top: 2px; }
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
            <td style="width: 50%;">Jumlah Pembayaran: <strong>{{ number_format(count($rows), 0, ',', '.') }} Transaksi</strong></td>
            <td style="width: 50%;" class="text-right">Total Pelunasan: <strong>Rp {{ number_format($totalAmount, 0, ',', '.') }}</strong></td>
        </tr>
    </table>

    <table class="data-table">
        <thead>
            <tr>
                <th style="width: 4%;" class="text-center">#</th>
                <th style="width: 17%;">No. Kwitansi &amp; Jam</th>
                <th style="width: 18%;">Pelanggan</th>
                <th style="width: 10%;" class="text-center">Metode</th>
                <th>Nota yang Dilunasi / Catatan</th>
                <th style="width: 12%;">Petugas</th>
                <th style="width: 14%;" class="text-right">Total Bayar</th>
            </tr>
        </thead>
        <tbody>
            @forelse($rows as $idx => $r)
                <tr>
                    <td class="text-center">{{ $idx + 1 }}</td>
                    <td>
                        <div class="fw-bold">{{ $r['payment_number'] }}</div>
                        <div class="meta-line">{{ $r['date_time'] }}</div>
                    </td>
                    <td>
                        <div class="fw-bold">{{ $r['customer_name'] }}</div>
                        @if(!empty($r['customer_code']))
                            <div class="meta-line">{{ $r['customer_code'] }}</div>
                        @endif
                    </td>
                    <td class="text-center fw-bold">{{ $r['payment_method'] }}</td>
                    <td>
                        @foreach($r['allocations'] as $alloc)
                            <div>{{ $alloc['invoice_number'] }}: <strong>Rp {{ number_format($alloc['amount'], 0, ',', '.') }}</strong></div>
                        @endforeach
                        @if(!empty($r['notes']))
                            <div class="meta-line">Catatan: {{ $r['notes'] }}</div>
                        @endif
                    </td>
                    <td>{{ $r['user_name'] }}</td>
                    <td class="text-right fw-bold">Rp {{ number_format($r['total_paid'], 0, ',', '.') }}</td>
                </tr>
            @empty
                <tr>
                    <td colspan="7" class="text-center" style="padding: 15px; color: #888;">Tidak ada data pelunasan piutang pada tanggal ini.</td>
                </tr>
            @endforelse
        </tbody>
        <tfoot>
            <tr class="fw-bold" style="background-color: #f1f5f9;">
                <td colspan="6" class="text-right">TOTAL PELUNASAN TANGGAL INI:</td>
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
