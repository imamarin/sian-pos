<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class RentalItem extends Model
{
    use HasFactory;

    protected $fillable = [
        'branch_id',
        'code',
        'name',
        'category',
        'total_qty',
        'available_qty',
        'rented_qty',
        'damaged_qty',
        'daily_rate',
        'replacement_fee',
        'description',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'total_qty' => 'integer',
            'available_qty' => 'integer',
            'rented_qty' => 'integer',
            'damaged_qty' => 'integer',
            'daily_rate' => 'decimal:2',
            'replacement_fee' => 'decimal:2',
            'is_active' => 'boolean',
        ];
    }

    public function branch()
    {
        return $this->belongsTo(Branch::class);
    }

    public function packageItems()
    {
        return $this->hasMany(RentalPackageItem::class);
    }

    public function rentalLines()
    {
        return $this->hasMany(RentalEquipmentLine::class);
    }
}
