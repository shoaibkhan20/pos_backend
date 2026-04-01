<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class BookIssue extends Model
{
    protected $fillable = [
        'catalogue_book_id',
        'tracking_number',
        'customer_name',
        'customer_phone',
        'issue_date',
        'expected_return_date',
        'actual_return_date',
        'security_amount',
        'quantity',
        'status',
        'notes',
    ];

    protected $casts = [
        'issue_date'           => 'date',
        'expected_return_date' => 'date',
        'actual_return_date'   => 'date',
        'security_amount'      => 'decimal:2',
        'quantity'             => 'integer',
    ];

    /*
    |------------------------------------------------------------------
    | Relationships
    |------------------------------------------------------------------
    */

    public function catalogueBook(): BelongsTo
    {
        return $this->belongsTo(CatalogueBook::class);
    }

    /*
    |------------------------------------------------------------------
    | Eloquent Query Scopes
    |------------------------------------------------------------------
    */

    /** Filter to only active (not yet returned/lost) issues. */
    public function scopeActive(Builder $query): Builder
    {
        return $query->where('status', 'issued');
    }

    /** Filter to only overdue issues (issued + past expected return date). */
    public function scopeOverdue(Builder $query): Builder
    {
        return $query->where('status', 'issued')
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
        return $this->status === 'issued';
    }

    public function isOverdue(): bool
    {
        return $this->status === 'issued'
            && $this->expected_return_date !== null
            && $this->expected_return_date->isPast();
    }
}