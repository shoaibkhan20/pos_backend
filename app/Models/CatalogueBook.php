<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class CatalogueBook extends Model
{
    protected $fillable = [
        'name',
        'description',
        'picture',
        'date',
        'quantity',
        // 'available_quantity'
        // NOTE: available_quantity is NOT fillable — it is managed
        // exclusively by syncStatus() after every issue or return.
        // status is also managed by syncStatus(); do NOT set it directly.
    ];

    protected $casts = [
        'date'               => 'date',
        'quantity'           => 'integer',
        'available_quantity' => 'integer',
    ];

    /*
    |------------------------------------------------------------------
    | Relationships
    |------------------------------------------------------------------
    */

    /** All issues (active + closed) for this book. */
    public function issues(): HasMany
    {
        return $this->hasMany(BookIssue::class);
    }

    /** Only currently-issued (not yet returned/lost) records. */
    public function activeIssues(): HasMany
    {
        return $this->hasMany(BookIssue::class)->where('status', 'issued');
    }

    /*
    |------------------------------------------------------------------
    | Helpers
    |------------------------------------------------------------------
    */

    /**
     * Total copies currently out with customers.
     * Computed from the DB — always accurate.
     */
    public function issuedQuantity(): int
    {
        return (int) $this->activeIssues()->sum('quantity');
    }

    /**
     * Copies physically in the shop right now.
     */
    public function computedAvailableQuantity(): int
    {
        return max(0, $this->quantity - $this->issuedQuantity());
    }

    /**
     * Recalculate and persist both available_quantity and status.
     *
     * Call this after EVERY issue or return so the DB always reflects
     * real stock. Using saveQuietly() prevents recursive model events.
     */
    public function syncStatus(): void
    {
        $available = $this->computedAvailableQuantity();
        $this->available_quantity = $available;
        $this->status = match (true) {
            $available <= 0              => 'unavailable',
            $available < $this->quantity => 'partially_issued',
            default                      => 'available',
        };
        $this->saveQuietly();
    }
}