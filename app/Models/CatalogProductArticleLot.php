<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use App\Traits\LogsActivity;
use App\Traits\HasStockCheck;

class CatalogProductArticleLot extends Model
{
    use HasFactory,LogsActivity,HasStockCheck;
    protected $fillable = [
        'article_id',
        'lot_number',
        'quantity',
        'description',
        'supplier_id',
        'is_active',
    ];

    /**
     * Link back to parent article
     */
    public function article()
    {
        return $this->belongsTo(CatalogProductArticle::class);
    }
    
    public function supplier()
    {
        return $this->belongsTo(Supplier::class);
    }

    /**
     * Warehouse locations for this lot (polymorphic).
     */
    public function warehouseLocations()
    {
        return $this->morphMany(WarehouseLocation::class, 'locatable');
    }

    /** Stock lots where this catalog lot is the itemable. */
    public function stockLots()
    {
        return $this->morphMany(StockLot::class, 'itemable');
    }
    /** Stock lots with remaining quantity > 0. */
    public function activeStockLots()
    {
        return $this->morphMany(StockLot::class, 'itemable')->where('remaining_qty', '>', 0);
    }

}
