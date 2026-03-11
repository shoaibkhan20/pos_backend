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
        'inspected_by',
        'status',
        'flagged_at',
        'resolved_at',
        'damaged_quantity',
        'damage_notes',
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

    public function inspectedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'inspected_by');
    }
    // ─── Scopes ──────────────────────────────────────────────

    public function scopeActive($query)
    {
        return $query->where('status', 'stock-check');
    }
    public function scopeInspecting($query)
    {
        return $query->where('status', 'inspecting');
    }
     public function scopeDamaged($query)
    {
        return $query->where('status', 'damaged');
    }

    public function scopeResolved($query)
    {
        return $query->where('status', 'resolved');
    }

    public function isActive(): bool     { return $this->status === 'stock-check'; }
    public function isInspecting(): bool { return $this->status === 'inspecting'; }
    public function isDamaged(): bool    { return $this->status === 'damaged'; }
    public function isResolved(): bool   { return $this->status === 'resolved'; }
}