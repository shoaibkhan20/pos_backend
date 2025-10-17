<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use App\Traits\LogsActivity;
/**
 * Class StockMovement
 *
 * Represents any stock adjustment or movement in the system.
 * Used for purchases (in), sales (out), and manual adjustments.
 */
class StockMovement extends Model
{
    use LogsActivity , HasFactory;

    protected $fillable = [
        'variant_id',
        'batch_id',
        'movement_type',
        'quantity',
        'reference_type',
    ];

    protected $casts = [
        'quantity' => 'integer',
        'movement_type' => 'string',
    ];

    /**
     * 🔗 Relationships
     */

    // Each stock movement belongs to a specific product variant
    public function variant()
    {
        return $this->belongsTo(ProductVariant::class, 'variant_id');
    }

    // Each stock movement is tied to a specific batch
    public function batch()
    {
        return $this->belongsTo(ProductBatch::class, 'batch_id');
    }

    /**
     * 🚦 Accessors / Helpers
     */

    // Check if this movement adds to inventory
    public function isInbound(): bool
    {
        return $this->movement_type === 'in';
    }

    // Check if this movement removes stock
    public function isOutbound(): bool
    {
        return $this->movement_type === 'out';
    }

    // Check if this is a manual correction
    public function isAdjustment(): bool
    {
        return $this->movement_type === 'adjustment';
    }


    public function logs()
    {
        return $this->morphMany(ActivityLog::class, 'model');
    }
}
