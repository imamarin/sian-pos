<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Rental extends Model
{
    use HasFactory;

    protected $fillable = [
        'branch_id',
        'rental_number',
        'type',
        'rental_package_id',
        'package_name',
        'customer_id',
        'customer_name',
        'customer_phone',
        'event_address',
        'sale_id',
        'cash_shift_id',
        'user_id',
        'rental_date',
        'due_date',
        'returned_at',
        'duration_days',
        'material_total',
        'rental_fee_total',
        'service_fee_total',
        'subtotal',
        'deposit_amount',
        'deposit_status',
        'late_fee',
        'damage_fee',
        'grand_total',
        'paid_amount',
        'payment_method',
        'payment_status',
        'status',
        'notes',
        'return_notes',
    ];

    protected function casts(): array
    {
        return [
            'rental_date' => 'datetime',
            'due_date' => 'datetime',
            'returned_at' => 'datetime',
            'duration_days' => 'integer',
            'material_total' => 'decimal:2',
            'rental_fee_total' => 'decimal:2',
            'service_fee_total' => 'decimal:2',
            'subtotal' => 'decimal:2',
            'deposit_amount' => 'decimal:2',
            'late_fee' => 'decimal:2',
            'damage_fee' => 'decimal:2',
            'grand_total' => 'decimal:2',
            'paid_amount' => 'decimal:2',
        ];
    }

    public function branch()
    {
        return $this->belongsTo(Branch::class);
    }

    public function package()
    {
        return $this->belongsTo(RentalPackage::class, 'rental_package_id');
    }

    public function customer()
    {
        return $this->belongsTo(Customer::class);
    }

    public function sale()
    {
        return $this->belongsTo(Sale::class);
    }

    public function cashShift()
    {
        return $this->belongsTo(CashShift::class);
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function equipmentLines()
    {
        return $this->hasMany(RentalEquipmentLine::class);
    }

    public function materialLines()
    {
        return $this->hasMany(RentalMaterialLine::class);
    }

    public function getRemainingPaymentAttribute(): float
    {
        return max(0.0, (float) $this->grand_total - (float) $this->paid_amount);
    }

    public function getIsOverdueAttribute(): bool
    {
        return $this->status === 'active' && $this->due_date && $this->due_date->isPast();
    }
}
