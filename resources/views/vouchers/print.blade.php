<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Cetak Kupon Voucher Barcode</title>
    <style>
        @page {
            size: A4 portrait;
            margin: 10mm;
        }
        * { box-sizing: border-box; }
        body {
            font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, Arial, sans-serif;
            margin: 0;
            padding: 16px;
            background: #f1f5f9;
            color: #0f172a;
        }
        .toolbar {
            max-width: 210mm;
            margin: 0 auto 16px auto;
            background: #fff;
            border: 1px solid #cbd5e1;
            border-radius: 10px;
            padding: 12px 16px;
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: 12px;
        }
        .btn-print {
            background: #4f46e5;
            color: #fff;
            border: none;
            padding: 8px 18px;
            border-radius: 8px;
            font-weight: 600;
            cursor: pointer;
            font-size: 13px;
        }
        .btn-back {
            background: #fff;
            color: #334155;
            border: 1px solid #cbd5e1;
            padding: 8px 14px;
            border-radius: 8px;
            text-decoration: none;
            font-size: 13px;
        }
        .sheet {
            max-width: 210mm;
            margin: 0 auto;
            display: grid;
            grid-template-columns: repeat(2, 1fr);
            gap: 10px;
        }
        .coupon {
            background: #fff;
            border: 2px dashed #475569;
            border-radius: 10px;
            padding: 12px 14px;
            display: flex;
            flex-direction: column;
            justify-content: space-between;
            page-break-inside: avoid;
            break-inside: avoid;
        }
        .coupon-top {
            display: flex;
            justify-content: space-between;
            align-items: flex-start;
            border-bottom: 1px solid #e2e8f0;
            padding-bottom: 6px;
            margin-bottom: 8px;
        }
        .store-name {
            font-size: 11px;
            font-weight: 700;
            text-transform: uppercase;
            color: #4f46e5;
            letter-spacing: 0.4px;
        }
        .voucher-type {
            font-size: 9px;
            font-weight: 700;
            background: #eef2ff;
            color: #4338ca;
            padding: 2px 7px;
            border-radius: 99px;
            text-transform: uppercase;
        }
        .voucher-title {
            font-size: 12px;
            font-weight: 700;
            margin-bottom: 3px;
        }
        .voucher-value {
            font-size: 20px;
            font-weight: 800;
            color: #0f172a;
            margin: 4px 0;
        }
        .voucher-value.free-item {
            color: #059669;
        }
        .voucher-meta {
            font-size: 9.5px;
            color: #475569;
            line-height: 1.4;
            margin-bottom: 8px;
        }
        .barcode-box {
            text-align: center;
            background: #f8fafc;
            border: 1px solid #e2e8f0;
            border-radius: 6px;
            padding: 6px 8px 4px 8px;
        }
        .barcode-box svg {
            max-width: 100%;
            height: 36px;
        }
        .barcode-code {
            font-family: 'Courier New', Courier, monospace;
            font-size: 12px;
            font-weight: 700;
            letter-spacing: 1.2px;
            margin-top: 2px;
        }
        @media print {
            body {
                background: #fff;
                padding: 0;
            }
            .toolbar {
                display: none !important;
            }
            .sheet {
                max-width: 100%;
            }
        }
    </style>
</head>
<body>
    <div class="toolbar">
        <div>
            <strong>Cetak Kupon Voucher Barcode</strong>
            <span style="font-size: 12px; color: #64748b; margin-left: 8px;">({{ $coupons->count() }} kupon siap cetak)</span>
        </div>
        <div style="display: flex; gap: 8px;">
            <a href="{{ route('vouchers.index') }}" class="btn-back">Kembali</a>
            <button type="button" class="btn-print" onclick="window.print()">Cetak Kupon (A4)</button>
        </div>
    </div>

    <div class="sheet">
        @forelse($coupons as $item)
            @php $v = $item['voucher']; @endphp
            <div class="coupon">
                <div>
                    <div class="coupon-top">
                        <div class="store-name">{{ $v->branch?->name ?? $storeProfile['store_name'] }}</div>
                        <div class="voucher-type">{{ $v->type_label }}</div>
                    </div>
                    <div class="voucher-title">{{ $v->name }}</div>
                    <div class="voucher-value {{ $v->type === 'free_item' ? 'free-item' : '' }}">
                        {{ $v->value_display }}
                    </div>
                    <div class="voucher-meta">
                        <div>{{ $item['target_summary'] }}</div>
                        @if((float) $v->min_purchase > 0)
                            <div>Min. belanja: Rp {{ number_format($v->min_purchase, 0, ',', '.') }}</div>
                        @endif
                        <div>
                            @if($v->valid_until)
                                Berlaku s/d {{ $v->valid_until->format('d/m/Y') }}
                            @else
                                Tanpa batas kedaluwarsa
                            @endif
                            &bull; {{ $v->branch?->name ?? 'Semua Cabang' }}
                        </div>
                        @if($v->notes)
                            <div><em>{{ $v->notes }}</em></div>
                        @endif
                    </div>
                </div>
                <div class="barcode-box">
                    {!! $item['barcode_svg'] !!}
                    <div class="barcode-code">{{ $v->code }}</div>
                </div>
            </div>
        @empty
            <div style="grid-column: 1 / -1; text-align: center; padding: 40px; background: #fff; border-radius: 10px;">
                Tidak ada kupon voucher yang dipilih untuk dicetak.
            </div>
        @endforelse
    </div>
</body>
</html>

