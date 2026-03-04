<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use App\Traits\LogsActivity;

class PurchaseItemReceiving extends Model
{
    use LogsActivity;
    protected $fillable = [
        'purchase_item_id',
        'received_quantity',
        'purchase_price',
        'sale_prices',
        'received_at',
        'batch_no',
        'remarks',
    ];

    protected $casts = [
        'received_at' => 'datetime',
        'sale_prices' => 'array',
    ];

    /*
    |--------------------------------------------------------------------------
    | Relationships
    |--------------------------------------------------------------------------
    */

    public function purchaseItem(): BelongsTo
    {
        return $this->belongsTo(PurchaseItem::class);
    }


}
