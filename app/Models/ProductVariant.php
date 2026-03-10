<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use App\Traits\LogsActivity;
use App\Traits\HasStockCheck;

/**
 * Class ProductVariant
 *
 * Represents a unique SKU/variant of a product.
 */
class ProductVariant extends Model
{
    use HasFactory,LogsActivity,HasStockCheck;

    protected $fillable = [
        'product_id',
        'variant_value_id',
        'sku',
        'is_active',
    ];

    /** The base product this variant belongs to. */
    public function product()
    {
        return $this->belongsTo(Product::class);
    }

    /** The specific attribute value defining this variant. */
    public function value()
    {
        return $this->belongsTo(VariantValue::class, 'variant_value_id');
    }

    /** Images associated with this variant. */
    public function images()
    {
        return $this->morphMany(Image::class, 'imageable');
    }

    /** Inventory record for this variant. */
    public function inventory()
    {
        return $this->hasOne(Inventory::class, 'variant_id');
    }

    /** Batches belonging to this variant. */
    public function batches()
    {
        return $this->hasMany(ProductBatch::class, 'variant_id');
    }

    /** Stock lots where this variant is the itemable. */
    public function stockLots()
    {
        return $this->morphMany(StockLot::class, 'itemable');
    }

    /** Stock lots with remaining quantity > 0. */
    public function activeStockLots()
    {
        return $this->morphMany(StockLot::class, 'itemable')->where('remaining_qty', '>', 0);
    }

    /** Price lists for different customer types. */
    // public function prices()
    // {
    //     return $this->hasMany(ProductPrice::class, 'variant_id');
    // }

    /** Sales items sold for this variant. */
    // public function saleItems()
    // {
    //     return $this->hasMany(SaleItem::class, 'variant_id');
    // }
}
