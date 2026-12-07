<!DOCTYPE html>
<html>
<head>
    <meta charset="utf-8">
    <title>Laporan Histori Keluar Masuk Barang</title>
    <style>
        @page { margin: 12mm 10mm; }
        body { font-family: 'Helvetica Neue', Helvetica, Arial, sans-serif; font-size: 9.5px; color: #222; line-height: 1.3; }
        .header-table { width: 100%; border-bottom: 2px solid #222; padding-bottom: 8px; margin-bottom: 12px; }
        .store-title { font-size: 16px; font-weight: bold; color: #111; text-transform: uppercase; }
        .store-sub { font-size: 9px; color: #555; margin-top: 2px; }
        .report-title { font-size: 13px; font-weight: bold; text-align: center; text-transform: uppercase; margin-top: 6px; margin-bottom: 3px; letter-spacing: 0.5px; }
        .report-meta { text-align: center; font-size: 9.5px; color: #555; margin-bottom: 12px; }
        table.summary-table { width: 100%; border-collapse: collapse; margin-bottom: 12px; }
        table.summary-table td { padding: 6px 8px; border: 1px solid #cbd5e1; background: #f8fafc; font-size: 9.5px; }
        table.data-table { width: 100%; border-collapse: collapse; margin-bottom: 15px; }
        table.data-table th { background-color: #f1f5f9; color: #111; padding: 6px 5px; text-align: left; border: 1px solid #94a3b8; font-size: 9px; }
        table.data-table td { padding: 5px; border: 1px solid #cbd5e1; font-size: 8.5px; vertical-align: top; }
        table.data-table tr:nth-child(even) td { background-color: #fafafa; }
        .text-right { text-align: right; }
        .text-center { text-align: center; }
        .fw-bold { font-weight: bold; }
        .text-success { color: #15803d; }
        .text-danger { color: #b91c1c; }
        .signature-table { width: 100%; margin-top: 25px; page-break-inside: avoid; }
        .signature-table td { text-align: center; vertical-align: top; font-size: 9.5px; }
    </style>
</head>
<body>
    @php
        $fmtQty = fn ($val) => rtrim(rtrim(number_format((float) $val, 3, ',', '.'), '0'), ',') ?: '0';
    @endphp
    <table class="header-table">
        <tr>
            <td style="vertical-align: middle;">
                <div class="store-title">{{ $settings['store_name'] }}</div>
                <div class="store-sub">{{ $settings['store_address'] }} &bull; Telp: {{ $settings['store_phone'] }}</div>
            </td>
            <td style="text-align: right; vertical-align: middle; font-size: 9px; color: #666;">
                Dicetak: {{ now()->format('d/m/Y H:i') }}<br>
                Petugas: {{ auth()->user()->name ?? 'Admin' }}
            </td>
        </tr>
    </table>

    <div class="report-title">Laporan Histori Keluar Masuk Barang</div>
    <div class="report-meta">
        Periode:
        @if($startDate && $endDate)
            <strong>{{ $startDate->format('d/m/Y') }}</strong> s/d <strong>{{ $endDate->format('d/m/Y') }}</strong>
        @else
            <strong>Semua Periode</strong>
        @endif
    </div>

    <table class="summary-table">
        <tr>
            <td style="width: 25%;">Total Aktivitas: <strong>{{ number_format($summary['total_events'], 0, ',', '.') }} Catatan</strong></td>
            <td style="width: 25%;">Total Barang Masuk (+): <strong class="text-success">+{{ $fmtQty($summary['total_in']) }} Unit</strong></td>
            <td style="width: 25%;">Total Barang Keluar (-): <strong class="text-danger">-{{ $fmtQty($summary['total_out']) }} Unit</strong></td>
            <td style="width: 25%;">Selisih Bersih: <strong>{{ $summary['net_movement'] > 0 ? '+' : '' }}{{ $fmtQty($summary['net_movement']) }} Unit</strong></td>
        </tr>
    </table>

    <table class="data-table">
        <thead>
            <tr>
                <th style="width: 3%;" class="text-center">#</th>
                <th style="width: 11%;">Tanggal & Jam</th>
                <th style="width: 10%;">Kode SKU</th>
                <th style="width: 18%;">Nama Produk</th>
                <th style="width: 12%;">Jenis Transaksi</th>
                <th style="width: 7%;" class="text-center">Awal</th>
                <th style="width: 8%;" class="text-center">Masuk (+)</th>
                <th style="width: 8%;" class="text-center">Keluar (-)</th>
                <th style="width: 7%;" class="text-center">Akhir</th>
                <th style="width: 8%;">Petugas</th>
                <th style="width: 8%;">Keterangan</th>
            </tr>
        </thead>
        <tbody>
            @forelse($records as $idx => $m)
                @php
                    $unitShort = $m->product?->unit?->short_name ?? 'pcs';
                @endphp
                <tr>
                    <td class="text-center">{{ $idx + 1 }}</td>
                    <td>{{ $m->created_at->format('d/m/Y H:i') }}</td>
                    <td style="font-family: monospace;">{{ $m->product?->sku ?? '-' }}</td>
                    <td class="fw-bold">{{ $m->product?->name ?? 'Produk Dihapus' }}</td>
                    <td>{{ $m->type_label }}</td>
                    <td class="text-center">{{ $fmtQty($m->stock_before) }}</td>
                    <td class="text-center fw-bold text-success">{{ $m->qty_in > 0 ? '+' . $fmtQty($m->qty_in) . ' ' . $unitShort : '-' }}</td>
                    <td class="text-center fw-bold text-danger">
                        @if($m->is_damaged_return)
                            Rusak: {{ $fmtQty($m->qty_out) }}
                        @elseif($m->qty_out > 0)
                            -{{ $fmtQty($m->qty_out) }} {{ $unitShort }}
                        @else
                            -
                        @endif
                    </td>
                    <td class="text-center fw-bold">{{ $fmtQty($m->stock_after) }}</td>
                    <td>{{ $m->user?->name ?? 'Sistem' }}</td>
                    <td>{{ $m->notes ?? '-' }}</td>
                </tr>
            @empty
                <tr>
                    <td colspan="11" class="text-center" style="padding: 15px; color: #888;">Tidak ada data histori keluar masuk barang pada periode ini.</td>
                </tr>
            @endforelse
        </tbody>
        <tfoot>
            <tr class="fw-bold" style="background-color: #f1f5f9;">
                <td colspan="6" class="text-right">TOTAL KESELURUHAN:</td>
                <td class="text-center text-success">+{{ $fmtQty($summary['total_in']) }}</td>
                <td class="text-center text-danger">-{{ $fmtQty($summary['total_out']) }}</td>
                <td colspan="3" class="text-left">Selisih Bersih: {{ $summary['net_movement'] > 0 ? '+' : '' }}{{ $fmtQty($summary['net_movement']) }} Unit</td>
            </tr>
        </tfoot>
    </table>

    <table class="signature-table">
        <tr>
            <td style="width: 50%;">
                <p style="margin-bottom: 45px;">Petugas Gudang / Inventaris,</p>
                <p class="fw-bold" style="text-decoration: underline; margin-bottom: 2px;">{{ auth()->user()->name ?? 'Admin' }}</p>
            </td>
            <td style="width: 50%;">
                <p style="margin-bottom: 45px;">Mengetahui & Menyetujui,</p>
                <p class="fw-bold" style="text-decoration: underline; margin-bottom: 2px;">( .................................................. )</p>
                <span style="color: #666;">Owner / Manajer Toko</span>
            </td>
        </tr>
    </table>
</body>
</html>

