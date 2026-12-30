<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class RentalPackageItem extends Model
{
    use HasFactory;

    protected $fillable = [
        'rental_package_id',
        'rental_item_id',
        'qty',
    ];

    protected function casts(): array
    {
        return [
            'qty' => 'integer',
        ];
    }

    public function package()
    {
        return $this->belongsTo(RentalPackage::class, 'rental_package_id');
    }

    public function item()
    {
        return $this->belongsTo(RentalItem::class, 'rental_item_id');
    }
}
