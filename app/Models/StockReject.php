<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class StockReject extends Model
{
    use Concerns\BelongsToWarehouse;

    protected $table = 'stock_rejects';

    protected $fillable = [
        'trx_no',
        'product_id',
        'qty',
        'from_location',
        'reject_date',
        'user_id',
        'note',
    ];

    protected $casts = [
        'reject_date' => 'date',
    ];

    public function product()
    {
        return $this->belongsTo(Product::class);
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }
}