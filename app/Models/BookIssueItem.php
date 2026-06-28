<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class BookIssueItem extends Model
{
    protected $fillable = [
        'book_issue_id',
        'catalogue_book_id',
        'quantity',
        'status',
        'actual_return_date',
    ];

    protected $casts = [
        'quantity'           => 'integer',
        'actual_return_date' => 'date',
    ];

    public function bookIssue(): BelongsTo
    {
        return $this->belongsTo(BookIssue::class);
    }

    public function catalogueBook(): BelongsTo
    {
        return $this->belongsTo(CatalogueBook::class);
    }

    public function isActive(): bool
    {
        return $this->status === 'issued';
    }

    public function isOverdue(): bool
    {
        return $this->status === 'issued'
            && $this->bookIssue?->expected_return_date !== null
            && $this->bookIssue->expected_return_date->isPast();
    }
}
