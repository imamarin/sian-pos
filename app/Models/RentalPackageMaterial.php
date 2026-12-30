<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class RentalPackageMaterial extends Model
{
    use HasFactory;

    protected $fillable = [
        'rental_package_id',
        'product_id',
        'qty',
        'unit_price',
        'subtotal',
    ];

    protected function casts(): array
    {
        return [
            'qty' => 'decimal:3',
            'unit_price' => 'decimal:2',
            'subtotal' => 'decimal:2',
        ];
    }

    public function package()
    {
        return $this->belongsTo(RentalPackage::class, 'rental_package_id');
    }

    public function product()
    {
        return $this->belongsTo(Product::class);
    }
}
