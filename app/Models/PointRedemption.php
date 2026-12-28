<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class PointRedemption extends Model
{
    use HasFactory;

    protected $fillable = [
        'branch_id',
        'redemption_number',
        'customer_id',
        'point_reward_id',
        'reward_name',
        'product_id',
        'product_qty',
        'quantity',
        'points_used',
        'user_id',
        'redeemed_at',
        'notes',
    ];

    protected function casts(): array
    {
        return [
            'product_qty' => 'decimal:3',
            'quantity' => 'integer',
            'points_used' => 'integer',
            'redeemed_at' => 'datetime',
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

    public function reward()
    {
        return $this->belongsTo(PointReward::class, 'point_reward_id');
    }

    public function product()
    {
        return $this->belongsTo(Product::class);
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function history()
    {
        return $this->hasOne(CustomerPointHistory::class);
    }
}
