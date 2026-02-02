<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\CatalogProductArticleLot;
class PurchaseItem extends Model
{
    protected $fillable = [
        'purchase_id',
        'itemable_id',
        'itemable_type',
        'batch_id',
        'quantity',
        'received_quantity',
        'purchase_price',
        'sale_price',
        'tax_percent',
        'status',
    ];

    /* ==========================
     | Core Relationships
     ========================== */
    public function purchase()
    {
        return $this->belongsTo(Purchase::class);
    }
    public function itemable()
    {
        return $this->morphTo();
    }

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

    /* ==========================
     | Accessors (SAFE)
    ============================*/
    public function displayName(): string
    {
        if ($this->isVariant()) {
            return $this->itemable?->product?->name
                ?? 'Unknown Variant Product';
        }
        if ($this->isProduct()) {
            return $this->itemable?->name
                ?? 'Unknown Product';
        }
        if ($this->isCatalogueLot()) {
            $lot = $this->itemable;
            return trim(implode(' ', array_filter([
                $lot?->article?->product?->name,
                $lot?->article?->article_number,
                $lot?->lot_number,
            ]))) ?: 'Unknown Lot Product';
        }
        return 'Unknown Item';
    }

    public function getProductVariationAttribute()
    {
        return $this->isVariant() ? $this->itemable : null;
    }

    public function getProductAttribute()
    {
        return $this->isProduct() ? $this->itemable : null;
    }

    public function getCatalogueLotAttribute()
    {
        return $this->isCatalogueLot() ? $this->itemable : null;
    }

    /* ==========================
     | Type Guards
     ========================== */

    public function isVariant(): bool
    {
        return $this->itemable_type === ProductVariant::class;
    }

    public function isProduct(): bool
    {
        return $this->itemable_type === Product::class;
    }

    public function isCatalogueLot(): bool
    {
        return $this->itemable_type === CatalogProductArticleLot::class;
    }



    /* ==========================
     | Quantities
     ========================== */

    public function totalReturnsQuantity()
    {
        return $this->returns()->sum('quantity');
    }

    public function totalReceivedQuantity()
    {
        return (string) $this->receivings()->sum('received_quantity');
    }

    public function remainingQuantity()
    {
        return $this->quantity - ($this->totalReceivedQuantity() - $this->totalReturnsQuantity());
    }
}