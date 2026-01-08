<?php

namespace App\Models;
use Illuminate\Database\Eloquent\Model;


class SaleItem extends Model
{
    protected $fillable = [
        "sale_id",
        "variant_id",
        'is_borrowed_item',
        'borrow_item_id',
        "quantity",
        "unit_price",
        "total_price",
        "tax_rate",
        "tax_amount"
    ];
    public function sale()
    {
        return $this->belongsTo(Sale::class);
    }
    public function variant()
    {
        return $this->belongsTo(ProductVariant::class, 'variant_id');
    }
    public function borrowItem()
    {
        return $this->belongsTo(BorrowItem::class,'borrow_item_id');
    }
    public function returns()
    {
        return $this->hasMany(PosReturnItem::class, 'sale_item_id');
    }
}
