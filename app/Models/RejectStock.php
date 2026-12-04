<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class RejectStock extends Model
{
    use Concerns\BelongsToWarehouse;

    protected $table = 'reject_stocks';

    protected $fillable = [
        'product_id',
        'from_location',
        'qty',
    ];

    public $timestamps = true;

    public function product()
    {
        return $this->belongsTo(Product::class);
    }
}