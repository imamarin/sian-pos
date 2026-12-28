<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class CustomerPointHistory extends Model
{
    use HasFactory;

    protected $fillable = [
        'branch_id',
        'customer_id',
        'sale_id',
        'sale_return_id',
        'point_redemption_id',
        'user_id',
        'type',
        'points',
        'balance_before',
        'balance_after',
        'basis_mode',
        'basis_amount',
        'basis_qty',
        'description',
    ];

    protected function casts(): array
    {
        return [
            'points' => 'integer',
            'balance_before' => 'integer',
            'balance_after' => 'integer',
            'basis_amount' => 'decimal:2',
            'basis_qty' => 'decimal:3',
        ];
    }

    public function branch()
    {
        return $this->belongsTo(Branch::class);
    }

    public function customer()
    {
        return $this->belongsTo(Customer::class);
    }

    public function sale()
    {
        return $this->belongsTo(Sale::class);
    }

    public function saleReturn()
    {
        return $this->belongsTo(SaleReturn::class);
    }

    public function pointRedemption()
    {
        return $this->belongsTo(PointRedemption::class);
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }
}
