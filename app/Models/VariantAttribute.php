<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use App\Traits\LogsActivity;

/**
 * Class VariantAttribute
 *
 * Represents an attribute group for product variants (e.g., Size, Color).
 */
class VariantAttribute extends Model
{
    use HasFactory,LogsActivity;

    protected $fillable = ['name', 'display_order'];

    /** A variant attribute has many possible values. */
    public function values()
    {
        return $this->hasMany(VariantValue::class, 'attribute_id');
    }
}
