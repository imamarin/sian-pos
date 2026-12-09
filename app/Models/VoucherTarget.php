<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class VoucherTarget extends Model
{
    use HasFactory;

    protected $fillable = [
        'voucher_id',
        'category_id',
        'product_id',
        'product_sku',
        'product_name',
    ];

    public function voucher()
    {
        return $this->belongsTo(Voucher::class);
    }

    public function category()
    {
        return $this->belongsTo(Category::class);
    }

    public function product()
    {
        return $this->belongsTo(Product::class);
    }
}

