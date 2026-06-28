<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class BookIssue extends Model
{
    protected $fillable = [
        'tracking_number',
        'customer_name',
        'customer_phone',
        'issue_date',
        'expected_return_date',
        'actual_return_date',
        'security_amount',
        'status',
        'notes',
    ];

    protected $casts = [
        'issue_date'           => 'date',
        'expected_return_date' => 'date',
        'actual_return_date'   => 'date',
        'security_amount'      => 'decimal:2',
    ];

    /*
    |------------------------------------------------------------------
    | Relationships
    |------------------------------------------------------------------
    */

    public function items(): HasMany
    {
        return $this->hasMany(BookIssueItem::class);
    }

    /*
    |------------------------------------------------------------------
    | Eloquent Query Scopes
    |------------------------------------------------------------------
    */

    /** Filter to only active (not yet fully returned/lost) issues. */
    public function scopeActive(Builder $query): Builder
    {
        return $query->whereIn('status', ['issued', 'partial']);
    }

    /** Filter to only overdue issues (active + past expected return date). */
    public function scopeOverdue(Builder $query): Builder
    {
        return $query->whereIn('status', ['issued', 'partial'])
                     ->whereNotNull('expected_return_date')
                     ->where('expected_return_date', '<', now()->toDateString());
    }

    /*
    |------------------------------------------------------------------
    | Helpers
    |------------------------------------------------------------------
    */

    public function isActive(): bool
    {
        return in_array($this->status, ['issued', 'partial']);
    }

    public function isOverdue(): bool
    {
        return $this->isActive()
            && $this->expected_return_date !== null
            && $this->expected_return_date->isPast();
    }

    /**
     * Derive the parent issue status from its child items.
     *
     * - All items 'issued'           → 'issued'
     * - All items 'returned'/'lost'  → 'returned' (or 'lost' if all lost)
     * - Mix of active + closed       → 'partial'
     */
    public function syncStatus(): void
    {
        $items = $this->items()->get();

        if ($items->isEmpty()) {
            return;
        }

        $allStatuses = $items->pluck('status')->unique();

        if ($allStatuses->count() === 1) {
            // All items share the same status
            $this->status = $allStatuses->first();
        } else {
            // Some are still issued, some returned/lost
            $hasActive = $allStatuses->contains('issued');
            $this->status = $hasActive ? 'partial' : 'returned';
        }

        // If all items are closed, set actual_return_date to the latest item return date
        if (!in_array($this->status, ['issued', 'partial'])) {
            $this->actual_return_date = $items->max('actual_return_date') ?? now()->toDateString();
        }

        $this->saveQuietly();
    }
}