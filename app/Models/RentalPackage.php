<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class RentalPackage extends Model
{
    use HasFactory;

    protected $fillable = [
        'branch_id',
        'code',
        'name',
        'material_total',
        'rental_fee',
        'service_fee',
        'total_price',
        'default_deposit',
        'description',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'material_total' => 'decimal:2',
            'rental_fee' => 'decimal:2',
            'service_fee' => 'decimal:2',
            'total_price' => 'decimal:2',
            'default_deposit' => 'decimal:2',
            'is_active' => 'boolean',
        ];
    }

    public function branch()
    {
        return $this->belongsTo(Branch::class);
    }

    public function materials()
    {
        return $this->hasMany(RentalPackageMaterial::class);
    }

    public function items()
    {
        return $this->hasMany(RentalPackageItem::class);
    }

    public function rentals()
    {
        return $this->hasMany(Rental::class);
    }
}
