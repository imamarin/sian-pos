<?php

namespace App\Models;

use App\Traits\LogsActivity;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Unit extends Model
{
    use HasFactory, LogsActivity;

    protected string $activityModule = 'category';
    protected string $activityEntityName = 'satuan produk';

    protected $fillable = [
        'name',
        'short_name',
    ];

    public function products()
    {
        return $this->hasMany(Product::class);
    }
}
