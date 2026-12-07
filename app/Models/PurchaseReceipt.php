<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class PurchaseReceipt extends Model
{
    use HasFactory;

    protected $fillable = [
        'receipt_number',
        'purchase_id',
        'user_id',
        'receipt_date',
        'notes',
    ];

    protected function casts(): array
    {
        return [
            'receipt_date' => 'datetime',
        ];
    }

    public function purchase()
    {
        return $this->belongsTo(Purchase::class);
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function details()
    {
        return $this->hasMany(PurchaseReceiptDetail::class);
    }

    public function getTotalQtyReceivedAttribute(): int
    {
        return (int) $this->details->sum('qty_received');
    }
}

