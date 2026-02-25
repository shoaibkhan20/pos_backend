<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use App\Traits\LogsActivity;

/**
 * Class VariantValue
 *
 * Represents a specific value for an attribute (e.g., "Small", "Red").
 */
class VariantValue extends Model
{
    use HasFactory,LogsActivity;

    protected $fillable = ['attribute_id', 'value', 'display_order'];

    /** Each value belongs to a variant attribute. */
    public function attribute()
    {
        return $this->belongsTo(VariantAttribute::class, 'attribute_id');
    }
    
    /** Each value can be used by many product variants. */
    public function variants()
    {
        return $this->hasMany(ProductVariant::class, 'variant_value_id');
    }
}
