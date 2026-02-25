<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use App\Traits\LogsActivity;
class CatalogueProductAttribute extends Model
{
    use HasFactory,LogsActivity;
    protected $fillable = [
        'product_id',
        'attributable_id',
        'attributable_type',
    ];
    /**
     * Parent product.
     */
    public function product()
    {
        return $this->belongsTo(Product::class);
    }
    /**
     * Polymorphic attribute (Color or Shape).
     */
    public function attributable()
    {
        return $this->morphTo();
    }
}
