<?php

namespace App\Models;

use App\Traits\LogsActivity;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Voucher extends Model
{
    use HasFactory, LogsActivity;

    protected string $activityModule = 'voucher';
    protected string $activityEntityName = 'voucher';
    protected array $activityIgnoredAttributes = ['used_count'];

    public function getActivitySubjectLabel(): string
    {
        return "{$this->code} ({$this->name})";
    }

    protected $fillable = [
        'code',
        'name',
        'batch_code',
        'type',
        'value',
        'max_discount',
        'max_qty',
        'min_purchase',
        'scope_type',
        'usage_limit',
        'used_count',
        'per_customer_limit',
        'branch_id',
        'member_only',
        'member_level',
        'valid_from',
        'valid_until',
        'status',
        'notes',
        'created_by',
    ];

    protected function casts(): array
    {
        return [
            'value' => 'decimal:2',
            'max_discount' => 'decimal:2',
            'max_qty' => 'integer',
            'min_purchase' => 'decimal:2',
            'usage_limit' => 'integer',
            'used_count' => 'integer',
            'per_customer_limit' => 'integer',
            'member_only' => 'boolean',
            'valid_from' => 'datetime',
            'valid_until' => 'datetime',
            'status' => 'boolean',
        ];
    }

    public function branch()
    {
        return $this->belongsTo(Branch::class);
    }

    public function creator()
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function targets()
    {
        return $this->hasMany(VoucherTarget::class);
    }

    public function usages()
    {
        return $this->hasMany(VoucherUsage::class);
    }

    public function getTypeLabelAttribute(): string
    {
        return match ($this->type) {
            'percentage' => 'Diskon Persen (%)',
            'free_item' => 'Tukar Produk Gratis',
            default => 'Potongan Nominal (Rp)',
        };
    }

    public function getScopeLabelAttribute(): string
    {
        return match ($this->scope_type) {
            'category' => 'Kategori Tertentu',
            'product' => 'Produk Tertentu',
            default => 'Semua Produk',
        };
    }

    public function getValueDisplayAttribute(): string
    {
        if ($this->type === 'percentage') {
            $pct = rtrim(rtrim(number_format((float) $this->value, 2, ',', '.'), '0'), ',');
            $txt = "Diskon {$pct}%";
            if (!is_null($this->max_discount) && (float) $this->max_discount > 0) {
                $txt .= ' (Maks Rp ' . number_format((float) $this->max_discount, 0, ',', '.') . ')';
            }
            return $txt;
        }

        if ($this->type === 'free_item') {
            $qty = max(1, (int) $this->max_qty);
            return "Gratis {$qty} Item";
        }

        return 'Rp ' . number_format((float) $this->value, 0, ',', '.');
    }

    public function getRemainingQuotaAttribute(): ?int
    {
        if (is_null($this->usage_limit)) {
            return null;
        }

        return max(0, (int) $this->usage_limit - (int) $this->used_count);
    }

    public function getComputedStatusAttribute(): string
    {
        if (!$this->status) {
            return 'inactive';
        }
        if (!is_null($this->usage_limit) && $this->used_count >= $this->usage_limit) {
            return 'exhausted';
        }
        $now = now();
        if ($this->valid_until && $now->gt($this->valid_until)) {
            return 'expired';
        }
        if ($this->valid_from && $now->lt($this->valid_from)) {
            return 'scheduled';
        }

        return 'active';
    }
}

