<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use App\Traits\LogsActivity;
class CatalogProductArticle extends Model
{
    use HasFactory,LogsActivity;

    protected $fillable = [
        'product_id',
        'article_number',
        'design_name',
        'color',
        'is_active',
    ];

    /**
     * Link back to parent product
     */
    public function product()
    {
        return $this->belongsTo(Product::class);
    }

    /**
     * Polymorphic images relationship
     */
    public function images()
    {
        return $this->morphMany(Image::class, 'imageable');
    }

    /**
     * Primary image shortcut
     */
    public function primaryImage()
    {
        return $this->morphOne(Image::class, 'imageable')
            ->where('is_primary', true);
    }

    /**
     * Relation to article lots (if implemented)
     */
    public function lots()
    {
        return $this->hasMany(
            CatalogProductArticleLot::class,
            'article_id', // 👈 ACTUAL column name in DB
            'id'
        );
    }


    public function activeLots()
    {
        return $this->hasMany(CatalogProductArticleLot::class, 'article_id','id')
            ->where('is_active', true);
    }

    public function getCurrentStockAttribute()
    {
        return $this->activeLots()->sum('quantity');
    }

    public function catalogueAttribute()
    {
        return $this->hasMany(CatalogueProductAttribute::class, 'article_id');
    }

    /**
     * Article Colors
     */
    public function colors()
    {
        return $this->morphedByMany(
            CatalogueColor::class,
            'attributable',
            'catalogue_product_attributes',
            'article_id'
        );
    }

    public function shapes()
    {
        return $this->morphedByMany(
            CatalogueShape::class,
            'attributable',
            'catalogue_product_attributes',
            'article_id'
        );
    }
}

?>