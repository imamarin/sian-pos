<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Purchase extends Model
{
    use HasFactory;

    protected $fillable = [
        'purchase_number',
        'user_id',
        'supplier_id',
        'purchase_date',
        'subtotal',
        'discount_amount',
        'grand_total',
        'paid_amount',
        'payment_method',
        'dp_payment_method',
        'payment_status',
        'receive_status',
        'due_date',
        'notes',
    ];

    protected function casts(): array
    {
        return [
            'purchase_date' => 'datetime',
            'due_date' => 'date',
            'subtotal' => 'decimal:2',
            'discount_amount' => 'decimal:2',
            'grand_total' => 'decimal:2',
            'paid_amount' => 'decimal:2',
        ];
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function supplier()
    {
        return $this->belongsTo(Supplier::class);
    }

    public function details()
    {
        return $this->hasMany(PurchaseDetail::class);
    }

    public function returns()
    {
        return $this->hasMany(PurchaseReturn::class);
    }

    public function paymentAllocations()
    {
        return $this->hasMany(PayablePaymentAllocation::class);
    }

    public function receipts()
    {
        return $this->hasMany(PurchaseReceipt::class)->latest('receipt_date');
    }

    public function getRemainingDebtAttribute(): float
    {
        return max(0, (float) $this->grand_total - (float) $this->paid_amount);
    }

    public function getTotalOrderedQtyAttribute(): int
    {
        return (int) $this->details->sum('qty');
    }

    public function getTotalReceivedQtyAttribute(): int
    {
        return (int) $this->details->sum('received_qty');
    }

    public function getTotalRemainingQtyAttribute(): int
    {
        return max(0, $this->total_ordered_qty - $this->total_received_qty);
    }

    public function getReceiveStatusLabelAttribute(): string
    {
        return match ($this->receive_status) {
            'received' => 'Sudah Diambil Semua',
            'partial' => 'Diambil Sebagian',
            default => 'Belum Diambil (Di Owner)',
        };
    }
}
