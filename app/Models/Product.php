<?php

namespace App\Models;

use App\Traits\LogsActivity;
use App\Traits\HasStockCheck;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * Class Product
 * Represents the base product — all items have variants.
 */
class Product extends Model
{
    use HasFactory, LogsActivity, HasStockCheck;

    protected $fillable = [
        'name',
        'sku_prefix',
        'product_type_id',
        'category_id',
        'brand_id',
        'supplier_id', // single supplier for each product 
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
    ];

    protected $casts = [
        'applicable_tax' => 'decimal:2',
        'is_variant_product' => 'boolean',
        'base_unit_value' => 'integer',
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

    public function defaultSupplier()
    {
        return $this->belongsTo(Supplier::class, 'supplier_id')->withTrashed();
    }

    /**
     * Dynamic supplier accessor — resolves from latest purchase first,
     * then falls back to the default supplier.
     */
    public function getSupplierAttribute()
    {
        // 1️⃣ Check latest purchase for this product
        $latestPurchaseItem = PurchaseItem::where('itemable_type', static::class)
            ->where('itemable_id', $this->id)
            ->whereHas('purchase.supplier')
            ->with('purchase.supplier')
            ->join('purchases', 'purchases.id', '=', 'purchase_items.purchase_id')
            ->orderBy('purchases.invoice_date', 'desc')
            ->select('purchase_items.*')
            ->first();

        if ($latestPurchaseItem?->purchase?->supplier) {
            return $latestPurchaseItem->purchase->supplier;
        }

        // 2️⃣ Check latest purchase for product variants
        $variantIds = $this->variants->pluck('id');

        if ($variantIds->isNotEmpty()) {
            $latestVariantPurchaseItem = PurchaseItem::where('itemable_type', ProductVariant::class)
                ->whereIn('itemable_id', $variantIds)
                ->whereHas('purchase.supplier')
                ->with('purchase.supplier')
                ->join('purchases', 'purchases.id', '=', 'purchase_items.purchase_id')
                ->orderBy('purchases.invoice_date', 'desc')
                ->select('purchase_items.*')
                ->first();

            if ($latestVariantPurchaseItem?->purchase?->supplier) {
                return $latestVariantPurchaseItem->purchase->supplier;
            }
        }
        // 3️⃣ Fallback to default supplier
        return $this->getRelationValue('defaultSupplier');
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

    public function catalogueAttribute()
    {
        return $this->hasMany(CatalogueProductAttribute::class);
    }
    /**
     * Product Colors
     */
    public function colors()
    {
        return $this->morphedByMany(
            CatalogueColor::class,
            'attributable',
            'catalogue_product_attributes'
        );
    }

    public function shapes()
    {
        return $this->morphedByMany(
            CatalogueShape::class,
            'attributable',
            'catalogue_product_attributes'
        );
    }
}
