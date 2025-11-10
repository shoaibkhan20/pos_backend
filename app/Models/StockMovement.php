<?php

namespace App\Models;

// use App\Traits\LogsActivity;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class StockMovement extends Model
{
    use HasFactory;

    protected $fillable = [
        'variant_id',
        'movement_type',   // 'in', 'out', 'adjustment'
        'quantity',
        'reference_type',
        'reference_id',
    ];

    protected $casts = [
        'quantity' => 'integer',
        'movement_type' => 'string',
    ];

    /**
     * 🔗 Relationships
     */
    public function variant()
    {
        return $this->belongsTo(ProductVariant::class, 'variant_id');
    }

    public function reference()
    {
        return $this->morphTo();
    }

    // public function logs()
    // {
    //     return $this->morphMany(ActivityLog::class, 'model');
    // }

    /**
     * 🚀 Boot Method – Automate Inventory Sync
     */
    protected static function booted()
    {
        static::created(function ($movement) {
            $movement->applyToInventory();
        });
    }

    /**
     * 🧮 Apply movement impact to Inventory
     */
    protected function applyToInventory()
    {
        $inventory = Inventory::firstOrCreate(
            ['variant_id' => $this->variant_id],
            [
                'current_stock' => 0,
                'low_stock_threshold' => 0,
                'reorder_level' => 0,
            ]
        );

        switch ($this->movement_type) {
            case 'in': // stock coming in (purchase, restock, return-in)
                $inventory->increment('current_stock', $this->quantity);
                break;

            case 'out': // stock going out (sale, usage, return-out)
                $inventory->decrement('current_stock', $this->quantity);
                break;

            case 'adjustment': // manual correction to set exact value
                $inventory->update(['current_stock' => $this->quantity]);
                break;
        }

        $inventory->update(['last_restocked' => now()]);
    }

    /**
     * 🚦 Helper Methods
     */
    public function isInbound(): bool
    {
        return $this->movement_type === 'in';
    }

    public function isOutbound(): bool
    {
        return $this->movement_type === 'out';
    }

    public function isAdjustment(): bool
    {
        return $this->movement_type === 'adjustment';
    }
}
