<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class StockLot extends Model
{
    protected $fillable = [
        'itemable_type',
        'itemable_id',
        'quantity',
        'remaining_qty',
        'cost_price',
        'source',
    ];

    public function itemable()
    {
        return $this->morphTo();
    }
}
