<?php

namespace App\Models;

use App\Traits\LogsActivity;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Schema;

class StockOpnameReason extends Model
{
    use HasFactory, LogsActivity;

    protected string $activityModule = 'stock';
    protected string $activityEntityName = 'pilihan alasan opname';

    protected $fillable = [
        'name',
        'status',
    ];

    protected function casts(): array
    {
        return [
            'status' => 'boolean',
        ];
    }

    public static function defaultReasons(): array
    {
        return [
            'Barang Rusak / Cacat',
            'Barang Hilang / Selisih Kurang',
            'Kadaluarsa (Expired)',
            'Salah Hitung / Kesalahan Input',
            'Pemakaian Operasional Toko',
            'Kelebihan Stok / Bonus Supplier',
            'Tertukar dengan Produk Lain',
        ];
    }

    public static function ensureDefaultsSeeded(): void
    {
        if (!Schema::hasTable('stock_opname_reasons')) {
            return;
        }

        if (self::count() > 0) {
            return;
        }

        foreach (self::defaultReasons() as $name) {
            self::firstOrCreate(
                ['name' => $name],
                ['status' => true]
            );
        }
    }
}

