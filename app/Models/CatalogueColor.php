<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use App\Traits\LogsActivity;
class CatalogueColor extends Model
{
    use HasFactory,LogsActivity;

    protected $fillable = [
        'name',
        'hex_code',
    ];

    /**
     * Articles that have this color.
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
