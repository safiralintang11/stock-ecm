<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class MainStock extends Model
{
    use Concerns\BelongsToWarehouse;

    protected $fillable = [
        'product_id',
        'qty',
    ];

    public function product()
    {
        return $this->belongsTo(Product::class);
    }
}
