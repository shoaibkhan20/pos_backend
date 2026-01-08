<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class PurchaseItem extends Model
{
    protected $fillable = [
        'purchase_id',
        'product_id',
        'variant_id',
        'batch_id',
        'quantity',
        'received_quantity',
        'purchase_price',
        'sale_price',
        'tax_percent',
        'status',
    ];
    /* -------------------------
     | Relationships
     |-------------------------- */
    // Belongs to Purchase

    public function purchase()
    {
        return $this->belongsTo(Purchase::class);
    }

    // Belongs to Product
    public function product()
    {
        return $this->belongsTo(Product::class);
    }

    public function productVariation()
    {
        return $this->belongsTo(ProductVariant::class, 'variant_id');
    }

    // Belongs to Batch (optional at creation)
    public function batch()
    {
        return $this->belongsTo(ProductBatch::class);
    }

    public function receivings()
    {
        return $this->hasMany(PurchaseItemReceiving::class);
    }

    public function returns()
    {
        return $this->hasMany(PurchaseItemReturn::class);
    }

    public function totalReturnsQuantity()
    {
        return $this->returns()->sum('quantity');
    }
    
    public function totalReceivedQuantity()
    {
        return $this->receivings()->sum('received_quantity');
    }
    
    public function remainingQuantity()
    {
        return $this->quantity - ($this->totalReceivedQuantity() - $this->totalReturnsQuantity());
    }
}