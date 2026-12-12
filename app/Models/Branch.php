<?php

namespace App\Models;

use App\Traits\LogsActivity;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Schema;

class Branch extends Model
{
    use HasFactory, LogsActivity;

    protected string $activityModule = 'user';
    protected string $activityEntityName = 'cabang';

    protected $fillable = [
        'code',
        'name',
        'address',
        'phone',
        'email',
        'receipt_footer',
        'is_headquarters',
        'status',
    ];

    protected function casts(): array
    {
        return [
            'is_headquarters' => 'boolean',
            'status' => 'boolean',
        ];
    }

    public function users()
    {
        return $this->hasMany(User::class);
    }

    public function products()
    {
        return $this->hasMany(Product::class);
    }

    public function sales()
    {
        return $this->hasMany(Sale::class);
    }

    public function cashShifts()
    {
        return $this->hasMany(CashShift::class);
    }

    public function stockMovements()
    {
        return $this->hasMany(StockMovement::class);
    }

    public function purchaseReceipts()
    {
        return $this->hasMany(PurchaseReceipt::class);
    }

    /**
     * Pastikan selalu tersedia minimal 1 cabang pusat (CBG-01).
     */
    public static function ensureDefaultBranch(): ?self
    {
        if (!Schema::hasTable('branches')) {
            return null;
        }

        $hq = self::where('is_headquarters', true)->first() ?? self::orderBy('id')->first();
        if ($hq) {
            return $hq;
        }

        return self::create([
            'code' => 'CBG-01',
            'name' => Setting::get('store_name', 'Toko Pusat') . ' (Pusat)',
            'address' => Setting::get('store_address', 'Jl. Toko Pusat'),
            'phone' => Setting::get('store_phone', '-'),
            'email' => Setting::get('store_email', null),
            'receipt_footer' => Setting::get('receipt_footer', 'Terima kasih atas kunjungan Anda!'),
            'is_headquarters' => true,
            'status' => true,
        ]);
    }

    public static function generateNextCode(): string
    {
        $max = 0;
        foreach (self::pluck('code') as $code) {
            if (preg_match('/^CBG-(\d+)$/i', (string) $code, $m)) {
                $max = max($max, (int) $m[1]);
            }
        }
        $next = $max + 1;
        $candidate = 'CBG-' . str_pad((string) $next, 2, '0', STR_PAD_LEFT);
        while (self::where('code', $candidate)->exists()) {
            $next++;
            $candidate = 'CBG-' . str_pad((string) $next, 2, '0', STR_PAD_LEFT);
        }

        return $candidate;
    }
}

