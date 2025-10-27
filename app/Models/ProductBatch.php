<?php

namespace App\Models;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use App\Traits\LogsActivity;
/**
 * Class ProductBatch
 * Each variant can have multiple batches.
 */
class ProductBatch extends Model
{
    use HasFactory,LogsActivity;
    protected $fillable = [
        'variant_id',
        'batch_number',
        'manufacture_date',
        'expiry_date',
        'quantity',
        'base_price',
        'lot_number',
        'rack_number',
        'warehouse_location'
    ];
    protected $casts = [
        'manufacture_date' => 'date',
        'expiry_date' => 'date',
        'quantity' => 'integer',
    ];
    // 🔗 Relationships
    public function variant()
    {
        return $this->belongsTo(ProductVariant::class, 'variant_id');
    }
    // public function stockMovements()
    // {
    //     return $this->hasMany(StockMovement::class, 'batch_id');
    // }
    public function prices()
    {
        return $this->hasMany(ProductPrice::class, 'batch_id');
    }
}
