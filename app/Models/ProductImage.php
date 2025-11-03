<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * Class ProductImage
 *
 * Stores variant-specific images.
 */
class ProductImage extends Model
{
    use HasFactory;

    protected $fillable = [
        'variant_id',
        'product_id',
        'image_url',
        'display_order',
        'is_primary',
    ];

    /** The variant that this image belongs to. */
    public function variant()
    {
        return $this->belongsTo(ProductVariant::class, 'variant_id');
    }
}
