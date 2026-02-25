<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use App\Traits\LogsActivity;

class PosReturnItem extends Model
{
    use HasFactory,LogsActivity;
    protected $table = 'pos_return_items';
    protected $fillable = [
        'return_id',
        'sale_item_id',
        'product_id',
        'quantity',
        'unit_price',
        'subtotal',
    ];
    /**
     * The parent return
     */
    public function posReturn()
    {
        return $this->belongsTo(PosReturn::class, 'return_id');
    }

    /**
     * The original sale item
     */
    public function saleItem()
    {
        return $this->belongsTo(SaleItem::class, 'sale_item_id');
    }

    /**
     * The returned product
     */
    public function product()
    {
        return $this->belongsTo(Product::class);
    }
}
