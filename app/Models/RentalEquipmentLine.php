<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class RentalEquipmentLine extends Model
{
    use HasFactory;

    protected $fillable = [
        'rental_id',
        'rental_item_id',
        'item_name',
        'qty',
        'unit_rate',
        'subtotal',
        'returned_good_qty',
        'returned_damaged_qty',
        'returned_lost_qty',
        'condition_notes',
    ];

    protected function casts(): array
    {
        return [
            'qty' => 'integer',
            'unit_rate' => 'decimal:2',
            'subtotal' => 'decimal:2',
            'returned_good_qty' => 'integer',
            'returned_damaged_qty' => 'integer',
            'returned_lost_qty' => 'integer',
        ];
    }

    public function rental()
    {
        return $this->belongsTo(Rental::class);
    }

    public function item()
    {
        return $this->belongsTo(RentalItem::class, 'rental_item_id');
    }
}
