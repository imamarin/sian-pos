<?php

namespace App\Models;

use App\Traits\LogsActivity;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Schema;

class MemberLevel extends Model
{
    use HasFactory, LogsActivity;

    protected string $activityModule = 'customer';
    protected string $activityEntityName = 'level member';

    protected $fillable = [
        'name',
        'slug',
        'code_prefix',
        'badge_color',
        'description',
        'is_default',
        'can_have_special_price',
        'sort_order',
    ];

    protected function casts(): array
    {
        return [
            'is_default' => 'boolean',
            'can_have_special_price' => 'boolean',
            'sort_order' => 'integer',
        ];
    }

    public function customers()
    {
        return $this->hasMany(Customer::class, 'member_level', 'slug');
    }

    public static function badgeColorOptions(): array
    {
        return [
            'secondary' => ['label' => 'Abu-abu (Default)', 'class' => 'bg-secondary-subtle text-secondary border border-secondary-subtle'],
            'info' => ['label' => 'Biru Muda (Info)', 'class' => 'bg-info-subtle text-info border border-info-subtle'],
            'warning' => ['label' => 'Kuning / Emas (Warning)', 'class' => 'bg-warning-subtle text-warning-emphasis border border-warning-subtle'],
            'success' => ['label' => 'Hijau (Success)', 'class' => 'bg-success-subtle text-success border border-success-subtle'],
            'primary' => ['label' => 'Biru Utama (Primary)', 'class' => 'bg-primary-subtle text-primary border border-primary-subtle'],
            'danger' => ['label' => 'Merah (Danger)', 'class' => 'bg-danger-subtle text-danger border border-danger-subtle'],
            'dark' => ['label' => 'Hitam / VIP (Dark)', 'class' => 'bg-dark text-warning border border-warning'],
        ];
    }

    public function getBadgeClassAttribute(): string
    {
        $options = self::badgeColorOptions();
        return $options[$this->badge_color]['class'] ?? $options['primary']['class'];
    }

    /**
     * Pastikan data default Level Member tersedia di database.
     */
    public static function ensureDefaultsSeeded(): void
    {
        if (!Schema::hasTable('member_levels')) {
            return;
        }

        if (self::count() > 0) {
            return;
        }

        $defaults = [
            [
                'name' => 'Regular',
                'slug' => 'regular',
                'code_prefix' => 'REG',
                'badge_color' => 'secondary',
                'description' => 'Pelanggan umum / standar (menggunakan harga jual normal)',
                'is_default' => true,
                'can_have_special_price' => false,
                'sort_order' => 1,
            ],
            [
                'name' => 'Reseller',
                'slug' => 'reseller',
                'code_prefix' => 'RSL',
                'badge_color' => 'info',
                'description' => 'Mitra reseller dengan harga khusus reseller',
                'is_default' => false,
                'can_have_special_price' => true,
                'sort_order' => 2,
            ],
            [
                'name' => 'Dapur',
                'slug' => 'dapur',
                'code_prefix' => 'DPR',
                'badge_color' => 'warning',
                'description' => 'Mitra dapur dengan harga khusus dapur',
                'is_default' => false,
                'can_have_special_price' => true,
                'sort_order' => 3,
            ],
        ];

        foreach ($defaults as $lvl) {
            self::firstOrCreate(['slug' => $lvl['slug']], $lvl);
        }
    }

    /**
     * Ambil seluruh daftar MemberLevel terurut.
     */
    public static function allOrdered()
    {
        self::ensureDefaultsSeeded();
        return self::orderBy('sort_order')->orderBy('id')->get();
    }

    /**
     * Ambil MemberLevel yang memiliki Harga Khusus pada Produk (can_have_special_price = true).
     */
    public static function tierPriceLevels()
    {
        self::ensureDefaultsSeeded();
        return self::where('can_have_special_price', true)->orderBy('sort_order')->orderBy('id')->get();
    }

    /**
     * Generate kode pelanggan berikutnya berdasarkan kode prefix level (nomor urut dihitung per masing-masing level).
     * Contoh: REG-001, REG-002, RSL-001, DPR-001.
     */
    public static function generateNextCustomerCode(?string $levelSlug = 'regular', ?int $excludeCustomerId = null): string
    {
        self::ensureDefaultsSeeded();

        $normalized = strtolower(trim((string) ($levelSlug ?: 'regular')));
        if ($normalized === 'silver') {
            $normalized = 'reseller';
        } elseif (in_array($normalized, ['gold', 'platinum'], true)) {
            $normalized = 'dapur';
        }

        $level = Schema::hasTable('member_levels')
            ? self::where('slug', $normalized)->first()
            : null;

        if ($level && !empty($level->code_prefix)) {
            $prefix = strtoupper(trim($level->code_prefix));
        } else {
            $fallbackPrefixes = [
                'regular' => 'REG',
                'reseller' => 'RSL',
                'dapur' => 'DPR',
            ];
            $prefix = $fallbackPrefixes[$normalized] ?? strtoupper(substr(preg_replace('/[^a-zA-Z0-9]/', '', $normalized) ?: 'REG', 0, 3));
        }

        // Hitung nomor urut tertinggi untuk level/prefix ini
        $existingCodes = Customer::query()
            ->when($excludeCustomerId, fn ($q) => $q->where('id', '!=', $excludeCustomerId))
            ->where(function ($q) use ($prefix, $normalized) {
                $q->where('code', 'like', $prefix . '-%')
                  ->orWhere('member_level', $normalized);
            })
            ->pluck('code');

        $maxNumber = 0;
        $pattern = '/^' . preg_quote($prefix, '/') . '-(\d+)$/i';

        foreach ($existingCodes as $code) {
            if (preg_match($pattern, (string) $code, $matches)) {
                $num = (int) $matches[1];
                if ($num > $maxNumber) {
                    $maxNumber = $num;
                }
            }
        }

        $nextNumber = $maxNumber + 1;
        $candidate = $prefix . '-' . str_pad((string) $nextNumber, 3, '0', STR_PAD_LEFT);

        while (Customer::where('code', $candidate)
            ->when($excludeCustomerId, fn ($q) => $q->where('id', '!=', $excludeCustomerId))
            ->exists()) {
            $nextNumber++;
            $candidate = $prefix . '-' . str_pad((string) $nextNumber, 3, '0', STR_PAD_LEFT);
        }

        return $candidate;
    }

    /**
     * Rapikan/urutkan ulang kode pelanggan untuk suatu level (misal saat prefix level diubah).
     */
    public function reindexCustomerCodes(): void
    {
        $prefix = strtoupper(trim($this->code_prefix));
        $customers = Customer::where('member_level', $this->slug)
            ->orderBy('code')
            ->orderBy('id')
            ->get();

        // Langkah 1: set kode sementara untuk menghindari bentrok unique key saat reindex
        foreach ($customers as $cust) {
            $cust->update(['code' => 'TMP-' . $prefix . '-' . $cust->id]);
        }

        // Langkah 2: set nomor urut bersih 001, 002, dst. sesuai urutan kode sebelumnya
        foreach ($customers->values() as $idx => $cust) {
            $seq = $idx + 1;
            $newCode = $prefix . '-' . str_pad((string) $seq, 3, '0', STR_PAD_LEFT);
            while (Customer::where('code', $newCode)->where('id', '!=', $cust->id)->exists()) {
                $seq++;
                $newCode = $prefix . '-' . str_pad((string) $seq, 3, '0', STR_PAD_LEFT);
            }
            $cust->update(['code' => $newCode]);
        }
    }
}
