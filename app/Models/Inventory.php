<?php

namespace App\Models;

use App\Traits\LogsActivity;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * Class Inventory
 *
 * Maintains current stock level for each product variant.
 */
class Inventory extends Model
{
    use HasFactory, LogsActivity;

    public function logs()
    {
        return $this->morphMany(ActivityLog::class, 'model');
    }

    protected $fillable = [
        'variant_id',
        'current_stock',
        'low_stock_threshold',
        'reorder_level',
        'last_restocked',
    ];

    /** The variant this inventory record belongs to. */
    public function variant()
    {
        return $this->belongsTo(ProductVariant::class, 'variant_id');
    }
}
