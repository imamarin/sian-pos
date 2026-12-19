<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class CashShift extends Model
{
    use HasFactory;

    protected $fillable = [
        'branch_id',
        'user_id',
        'opening_cash',
        'closing_cash_system',
        'closing_cash_actual',
        'difference',
        'opened_at',
        'closed_at',
        'status',
        'notes',
        'overage_reason',
        'overage_notes',
        'overage_acknowledged_at',
        'overage_acknowledged_by',
    ];

    protected function casts(): array
    {
        return [
            'opening_cash' => 'decimal:2',
            'closing_cash_system' => 'decimal:2',
            'closing_cash_actual' => 'decimal:2',
            'difference' => 'decimal:2',
            'opened_at' => 'datetime',
            'closed_at' => 'datetime',
            'overage_acknowledged_at' => 'datetime',
        ];
    }

    public function branch()
    {
        return $this->belongsTo(Branch::class);
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function sales()
    {
        return $this->hasMany(Sale::class);
    }

    public function transactions()
    {
        return $this->hasMany(CashTransaction::class);
    }

    public function overageAcknowledgedBy()
    {
        return $this->belongsTo(User::class, 'overage_acknowledged_by');
    }

    public function isOpen(): bool
    {
        return $this->status === 'open';
    }

    public function hasOverage(): bool
    {
        return $this->status === 'closed' && (float) $this->difference > 0;
    }

    public function isOverageAcknowledged(): bool
    {
        return $this->overage_acknowledged_at !== null;
    }
}
