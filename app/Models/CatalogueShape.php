<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use App\Traits\LogsActivity;
class CatalogueShape extends Model
{
    use HasFactory,LogsActivity;

    protected $fillable = [
        'name',
    ];

    /**
     * Articles that have this shape.
     */
    public function articles()
    {
        return $this->morphToMany(
            CatalogProductArticle::class,
            'attributable',
            'catalogue_product_attributes',
            'attributable_id',
            'article_id'
        );
    }
}
