<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class SaleItem extends Model
{
    protected $fillable = [
        'sale_id',
        'quantity',
        'unit_price',
        'total_price',
        'tax_rate',
        'tax_amount',
        'itemable_id',
        'itemable_type',
    ];

    /* ===============================
     | Core Relationships
     =============================== */

    public function sale()
    {
        return $this->belongsTo(Sale::class);
    }

    public function itemable()
    {
        return $this->morphTo();
    }

    public function returns()
    {
        return $this->hasMany(PosReturnItem::class, 'sale_item_id');
    }

    /* ===============================
     | Backward Compatibility Accessors
     | (DO NOT REMOVE)
     =============================== */

    public function getVariantAttribute()
    {
        return $this->isVariant() ? $this->itemable : null;
    }

    public function getBorrowItemAttribute()
    {
        return $this->isBorrowed() ? $this->itemable : null;
    }

    public function getCatalogueLotAttribute()
    {
        return $this->isCatalogue() ? $this->itemable : null;
    }

    /* ===============================
     | Type Guards (Single Source of Truth)
     =============================== */

    public function isVariant(): bool
    {
        return $this->itemable_type === ProductVariant::class;
    }

    public function isBorrowed(): bool
    {
        return $this->itemable_type === BorrowItem::class;
    }

    public function isCatalogue(): bool
    {
        return $this->itemable_type === CatalogProductArticleLot::class;
    }
}
