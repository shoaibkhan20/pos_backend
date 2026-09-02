<?php

namespace App\Models;

use App\Traits\HasStockCheck;
use App\Traits\LogsActivity;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Class Product
 * Represents the base product — all items have variants.
 */
class Product extends Model
{
    use HasFactory, HasStockCheck, LogsActivity, SoftDeletes;

    protected $fillable = [
        'name',
        'sku_prefix',
        'product_type_id',
        'category_id',
        'brand_id',
        'unit_id',
        'unit_value',
        'base_unit_name',
        'base_unit_value',
        'description',
        'tax_type_id',
        'applicable_tax',
        'article_number',
        'book_number',
        'is_variant_product',
        'barcode',
        'expiry_threshold',
    ];

    protected $casts = [
        'applicable_tax' => 'decimal:2',
        'is_variant_product' => 'boolean',
        'base_unit_value' => 'integer',
        'expiry_threshold' => 'integer',
    ];

    // 🔗 Relationships
    public function type()
    {
        return $this->belongsTo(ProductType::class, 'product_type_id');
    }

    public function category()
    {
        return $this->belongsTo(Category::class);
    }

    public function brand()
    {
        return $this->belongsTo(Brand::class);
    }
    // Product.php

    /**
     * Get all unique active suppliers from the product's active stock lots.
     */
    public function getActiveSuppliersAttribute()
    {
        // 1. Gather all suppliers from active stock lots of variants
        $variantSuppliers = $this->variants->flatMap(function ($variant) {
            return $variant->activeStockLots->map(fn ($lot) => $lot->supplier);
        });

        // 2. Gather all suppliers from active stock lots of catalogue article lots
        $catalogueSuppliers = $this->articles->flatMap(function ($article) {
            return $article->activeLots->flatMap(function ($lot) {
                return $lot->activeStockLots->map(fn ($stockLot) => $stockLot->supplier);
            });
        });

        return $variantSuppliers->concat($catalogueSuppliers)->filter()->unique('id')->values();
    }

    /**
     * Dynamic supplier accessor — returns the first active supplier for backward compatibility.
     */
    public function getSupplierAttribute()
    {
        return $this->active_suppliers->first();
    }

    public function unit()
    {
        return $this->belongsTo(Unit::class);
    }

    public function unitConversion()
    {
        return $this->hasOne(UnitConversion::class);
    }

    public function taxType()
    {
        return $this->belongsTo(TaxType::class, 'tax_type_id');
    }

    public function variants()
    {
        return $this->hasMany(ProductVariant::class);
    }

    // ✅ Optional shortcut to get single/default variant
    public function defaultVariant()
    {
        return $this->hasOne(ProductVariant::class, 'product_id')
            ->whereNull('variant_value_id'); // non-variant product has no variant_value_id
    }

    public function logs()
    {
        return $this->morphMany(ActivityLog::class, 'model');
    }

    public function prices()
    {
        return $this->hasMany(ProductPrice::class, 'product_id');
    }

    public function inventories()
    {
        return $this->hasManyThrough(Inventory::class, ProductVariant::class, 'product_id', 'variant_id');
    }

    public function batches()
    {
        return $this->hasMany(ProductBatch::class, 'product_id');
    }

    public function latestBatch()
    {
        return $this->hasOne(ProductBatch::class, 'product_id')->latestOfMany();
    }

    // public function images()
    // {
    //     return $this->hasManyThrough(
    //         ProductImage::class,          // Final table
    //         ProductVariant::class,        // Intermediate table
    //         'product_id',                 // Foreign key on ProductVariant
    //         'variant_id',                 // Foreign key on ProductImage
    //         'id',                         // Local key on Product
    //         'id'                          // Local key on ProductVariant
    //     );
    // }

    public function images()
    {
        return $this->morphMany(Image::class, 'imageable');
    }

    public function articles()
    {
        return $this->hasMany(CatalogProductArticle::class);
    }

    public function tags()
    {
        return $this->morphToMany(Tag::class, 'taggable');
    }

    public function colors()
    {
        return $this->tags()->where('type', 'color');
    }

    public function shapes()
    {
        return $this->tags()->where('type', 'shape');
    }
}
