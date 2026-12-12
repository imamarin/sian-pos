<?php

namespace App\Models;

use App\Support\BranchContext;
use App\Traits\LogsActivity;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class Product extends Model
{
    use HasFactory, SoftDeletes, LogsActivity;

    protected string $activityModule = 'product';
    protected string $activityEntityName = 'produk';
    protected array $activityIgnoredAttributes = ['stock'];

    public function describeActivityUpdate(array $old, array $new): string
    {
        $parts = [];
        if (array_key_exists('cost_price', $new)) {
            $parts[] = 'HPP: Rp ' . number_format((float) ($old['cost_price'] ?? 0), 0, ',', '.') . ' → Rp ' . number_format((float) $new['cost_price'], 0, ',', '.');
        }
        if (array_key_exists('selling_price', $new)) {
            $parts[] = 'Harga Jual: Rp ' . number_format((float) ($old['selling_price'] ?? 0), 0, ',', '.') . ' → Rp ' . number_format((float) $new['selling_price'], 0, ',', '.');
        }
        $suffix = !empty($parts) ? ' (' . implode(', ', $parts) . ')' : '';

        return "Mengubah produk: {$this->name} [{$this->sku}]{$suffix}";
    }

    protected static function booted(): void
    {
        static::creating(function (Product $product) {
            if (empty($product->branch_id)) {
                $product->branch_id = BranchContext::operationalBranchId();
            }
        });
    }

    protected $fillable = [
        'branch_id',
        'category_id',
        'unit_id',
        'sku',
        'barcode',
        'name',
        'cost_price',
        'selling_price',
        'stock',
        'min_stock',
        'image',
        'status',
        'discount_type',
        'discount_value',
        'price_silver',
        'price_gold',
        'price_platinum',
        'member_prices',
    ];

    protected $appends = [
        'has_discount',
        'unit_discount',
        'final_price',
        'resolved_member_prices',
    ];

    protected function casts(): array
    {
        return [
            'cost_price' => 'decimal:2',
            'selling_price' => 'decimal:2',
            'price_silver' => 'decimal:2',
            'price_gold' => 'decimal:2',
            'price_platinum' => 'decimal:2',
            'member_prices' => 'array',
            'discount_value' => 'decimal:2',
            'stock' => 'float',
            'min_stock' => 'float',
            'status' => 'boolean',
        ];
    }

    public function getResolvedMemberPricesAttribute(): array
    {
        $raw = is_array($this->member_prices) ? $this->member_prices : [];
        $prices = [];

        foreach ($raw as $slug => $val) {
            $num = (float) $val;
            if ($num > 0) {
                $prices[strtolower((string) $slug)] = $num;
            }
        }

        if (!is_null($this->price_silver) && (float) $this->price_silver > 0 && !isset($prices['reseller'])) {
            $prices['reseller'] = (float) $this->price_silver;
        }
        if (!is_null($this->price_gold) && (float) $this->price_gold > 0 && !isset($prices['dapur'])) {
            $prices['dapur'] = (float) $this->price_gold;
        }

        return $prices;
    }

    public function hasAnyMemberPrice(): bool
    {
        return !empty($this->resolved_member_prices);
    }

    public function getPriceForLevel(?string $level): float
    {
        $normalized = strtolower(trim((string) $level));
        if ($normalized === 'silver') {
            $normalized = 'reseller';
        } elseif ($normalized === 'gold') {
            $normalized = 'dapur';
        }

        $prices = $this->resolved_member_prices;
        if (isset($prices[$normalized]) && (float) $prices[$normalized] > 0) {
            return (float) $prices[$normalized];
        }

        return (float) $this->selling_price;
    }

    public function getHasDiscountAttribute(): bool
    {
        return (float) $this->discount_value > 0;
    }

    public function getUnitDiscountAttribute(): float
    {
        if (!$this->has_discount) {
            return 0;
        }

        if ($this->discount_type === 'percentage') {
            return round(((float) $this->selling_price * (float) $this->discount_value) / 100, 2);
        }

        return min((float) $this->selling_price, (float) $this->discount_value);
    }

    public function getFinalPriceAttribute(): float
    {
        return max(0, (float) $this->selling_price - $this->unit_discount);
    }

    public function branch()
    {
        return $this->belongsTo(Branch::class);
    }

    public function category()
    {
        return $this->belongsTo(Category::class);
    }

    public function unit()
    {
        return $this->belongsTo(Unit::class);
    }

    public function saleDetails()
    {
        return $this->hasMany(SaleDetail::class);
    }

    public function purchaseDetails()
    {
        return $this->hasMany(PurchaseDetail::class);
    }

    public function stockMovements()
    {
        return $this->hasMany(StockMovement::class);
    }

    public function scopeActive($query)
    {
        return $query->where('status', true);
    }

    public function scopeLowStock($query)
    {
        return $query->whereRaw('stock <= min_stock');
    }

    public function getProfitMarginAttribute()
    {
        return $this->selling_price - $this->cost_price;
    }
}
