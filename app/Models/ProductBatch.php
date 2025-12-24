<?php

namespace App\Models;

use App\Traits\LogsActivity;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * Class ProductBatch
 * Each variant can have multiple batches.
 */
class ProductBatch extends Model
{
    use HasFactory,LogsActivity;

    protected $fillable = [
        'product_id',
        'has_variation',
        'batch_number',
        'manufacture_date',
        'expiry_date',
        'quantity',
        'warehouse_location',
        'rack_number',
        'base_price',
        'lot_number',
        'purchase_price',
        'selling_price',
        'applicable_tax',
        'supplier_id',
        'received_date',
        'received_by',
        'status',
        'remarks',
    ];

    protected $casts = [
        'manufacture_date' => 'date',
        'expiry_date' => 'date',
        'received_date' => 'date',
        'quantity' => 'integer',
        'base_price' => 'decimal:2',
        'purchase_price' => 'decimal:2',
        'selling_price' => 'decimal:2',
        'applicable_tax' => 'decimal:2',
    ];

    // 🔗 Relationships
    // public function variant()
    // {
    //     return $this->belongsTo(ProductVariant::class, 'variant_id');
    // }

    // ProductBatch.php
    public function product()
    {
        return $this->belongsTo(Product::class, 'product_id');
    }

    public function Batchvariants()
    {
        return $this->hasMany(BatchVariant::class, 'product_batch_id');
    }

    public function stockMovements()
    {
        return $this->morphMany(StockMovement::class, 'reference');
    }

    public function prices()
    {
        return $this->hasMany(ProductPrice::class, 'batch_id');
    }

    public function supplier()
    {
        return $this->belongsTo(Supplier::class)->withTrashed();
    }
}
