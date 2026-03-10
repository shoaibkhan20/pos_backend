<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;

class StockCheck extends Model
{
    protected $fillable = [
        'checkable_id',
        'checkable_type',
        'flagged_by',
        'status',
        'flagged_at',
        'resolved_at',
    ];

    protected $casts = [
        'flagged_at'  => 'datetime',
        'resolved_at' => 'datetime',
    ];

    // ─── Relationships ───────────────────────────────────────

    public function checkable(): MorphTo
    {
        return $this->morphTo();
    }

    public function flaggedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'flagged_by');
    }

    // ─── Scopes ──────────────────────────────────────────────

    public function scopeActive($query)
    {
        return $query->where('status', 'active');
    }

    public function scopeResolved($query)
    {
        return $query->where('status', 'resolved');
    }
}