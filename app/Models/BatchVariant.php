<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class BatchVariant extends Model
{
    protected $fillable = [
        "product_batch_id",
        "variant_id",
        "quantity",
        "base_price",
        "selling_price",
        "applicable_tax"
    ];

    public function batch()
    {
        return $this->belongsTo(ProductBatch::class, 'product_batch_id');
    }

    public function variant()
    {
        return $this->belongsTo(ProductVariant::class, 'variant_id');
    }
}
