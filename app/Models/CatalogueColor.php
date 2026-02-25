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
     * Products that have this color.
     */
    public function products()
    {
        return $this->morphToMany(
            Product::class,
            'attributable',
            'catalogue_product_attributes',
            'attributable_id',
            'product_id'
        );
    }
}
