<!DOCTYPE html>
<html>
<head>
    <meta charset="utf-8">
    <title>Laporan Penyewaan Alat Grill</title>
    <style>
        @page { margin: 12mm 10mm; }
        body { font-family: 'Helvetica Neue', Helvetica, Arial, sans-serif; font-size: 9.5px; color: #222; line-height: 1.3; }
        .header-table { width: 100%; border-bottom: 2px solid #222; padding-bottom: 8px; margin-bottom: 10px; }
        .store-title { font-size: 15px; font-weight: bold; text-transform: uppercase; }
        .store-sub { font-size: 8.5px; color: #555; }
        .report-title { font-size: 12.5px; font-weight: bold; text-align: center; text-transform: uppercase; margin: 4px 0 2px; }
        .report-meta { text-align: center; font-size: 9px; color: #555; margin-bottom: 10px; }
        table.summary-table, table.data-table { width: 100%; border-collapse: collapse; margin-bottom: 12px; }
        table.summary-table td { padding: 5px 8px; border: 1px solid #cbd5e1; background: #f8fafc; font-size: 9px; }
        table.data-table th { background: #f1f5f9; padding: 5px; border: 1px solid #94a3b8; font-size: 8.8px; text-align: left; }
        table.data-table td { padding: 5px; border: 1px solid #cbd5e1; font-size: 8.5px; }
        .text-right { text-align: right; }
        .text-center { text-align: center; }
        .fw-bold { font-weight: bold; }
    </style>
</head>
<body>
    <table class="header-table">
        <tr>
            <td>
                <div class="store-title">{{ $settings['store_name'] }}</div>
                <div class="store-sub">{{ $settings['store_address'] }} &bull; Telp: {{ $settings['store_phone'] }}</div>
            </td>
            <td style="text-align: right; font-size: 8.5px; color: #666;">
                Dicetak: {{ now()->format('d/m/Y H:i') }}<br>
                Petugas: {{ auth()->user()->name ?? 'Admin' }}
            </td>
        </tr>
    </table>

    <div class="report-title">Laporan Penyewaan Alat Grill</div>
    <div class="report-meta">Periode: <strong>{{ $startDate->format('d/m/Y') }}</strong> s/d <strong>{{ $endDate->format('d/m/Y') }}</strong></div>

    <table class="summary-table">
        <tr>
            <td style="width: 25%;">Sewa Alat: <strong>Rp {{ number_format($summary['rental_fee_total'], 0, ',', '.') }}</strong></td>
            <td style="width: 25%;">Jasa Pelayanan: <strong>Rp {{ number_format($summary['service_fee_total'], 0, ',', '.') }}</strong></td>
            <td style="width: 25%;">Denda: <strong>Rp {{ number_format($summary['fees_total'], 0, ',', '.') }}</strong></td>
            <td style="width: 25%;">Bahan (Ref. Penjualan): <strong>Rp {{ number_format($summary['material_total'], 0, ',', '.') }}</strong></td>
        </tr>
    </table>

    <table class="data-table">
        <thead>
            <tr>
                <th class="text-center">#</th>
                <th>No. Sewa</th>
                <th>Tgl Sewa</th>
                <th>Pelanggan</th>
                <th>Tipe / Paket</th>
                <th class="text-center">Status</th>
                <th class="text-right">Bahan (Ref.)</th>
                <th class="text-right">Sewa Alat</th>
                <th class="text-right">Jasa</th>
                <th class="text-right">Denda</th>
                <th class="text-right">Grand Total</th>
            </tr>
        </thead>
        <tbody>
            @forelse($rentals as $idx => $r)
                <tr>
                    <td class="text-center">{{ $idx + 1 }}</td>
                    <td class="fw-bold">{{ $r->rental_number }}</td>
                    <td>{{ $r->rental_date->format('d/m/Y') }}</td>
                    <td>{{ $r->customer_name }}</td>
                    <td>{{ $r->type === 'package' ? $r->package_name : 'Alat Saja' }}</td>
                    <td class="text-center">{{ $r->status === 'returned' ? 'Kembali' : 'Aktif' }}</td>
                    <td class="text-right">Rp {{ number_format($r->material_total, 0, ',', '.') }}</td>
                    <td class="text-right">Rp {{ number_format($r->rental_fee_total, 0, ',', '.') }}</td>
                    <td class="text-right">Rp {{ number_format($r->service_fee_total, 0, ',', '.') }}</td>
                    <td class="text-right">Rp {{ number_format($r->late_fee + $r->damage_fee, 0, ',', '.') }}</td>
                    <td class="text-right fw-bold">Rp {{ number_format($r->grand_total, 0, ',', '.') }}</td>
                </tr>
            @empty
                <tr><td colspan="11" class="text-center">Belum ada transaksi sewa pada periode ini.</td></tr>
            @endforelse
        </tbody>
        <tfoot>
            <tr class="fw-bold" style="background: #f1f5f9;">
                <td colspan="6" class="text-right">TOTAL:</td>
                <td class="text-right">Rp {{ number_format($summary['material_total'], 0, ',', '.') }}</td>
                <td class="text-right">Rp {{ number_format($summary['rental_fee_total'], 0, ',', '.') }}</td>
                <td class="text-right">Rp {{ number_format($summary['service_fee_total'], 0, ',', '.') }}</td>
                <td class="text-right">Rp {{ number_format($summary['fees_total'], 0, ',', '.') }}</td>
                <td class="text-right">Rp {{ number_format($summary['grand_total'], 0, ',', '.') }}</td>
            </tr>
        </tfoot>
    </table>
</body>
</html>
