<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * Class ProductPrice
 * Defines batch-based pricing per customer type.
 */
class ProductPrice extends Model
{
    use HasFactory;

    protected $fillable = [
        'customer_type_id',
        'product_id',
        'price',
        'effective_from',
        'effective_to',
    ];

    protected $casts = [
        'price' => 'decimal:2',
        'effective_from' => 'datetime',
        'effective_to' => 'datetime',
    ];

    // 🔗 Relationships
    public function customerType()
    {
        return $this->belongsTo(CustomerType::class, 'customer_type_id');
    }

    // public function batch()
    // {
    //     return $this->belongsTo(ProductBatch::class, 'batch_id');
    // }

    public function product()
    {
        return $this->belongsTo(Product::class, 'product_id');
    }
}
