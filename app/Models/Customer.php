<?php

namespace App\Models;

use App\Traits\LogsActivity;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Customer extends Model
{
    use HasFactory, LogsActivity;

    protected string $activityModule = 'customer';
    protected string $activityEntityName = 'pelanggan';

    protected $fillable = [
        'code',
        'name',
        'phone',
        'email',
        'address',
        'member_level',
        'points',
        'status',
    ];

    protected function casts(): array
    {
        return [
            'points' => 'integer',
            'status' => 'boolean',
        ];
    }

    public function sales()
    {
        return $this->hasMany(Sale::class);
    }

    public function receivablePayments()
    {
        return $this->hasMany(ReceivablePayment::class);
    }

    public function pointHistories()
    {
        return $this->hasMany(CustomerPointHistory::class);
    }

    public function levelConfig()
    {
        return $this->belongsTo(MemberLevel::class, 'member_level', 'slug');
    }
}
