<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SupplierAccount extends Model
{
    protected $fillable = [
        'supplier_id',
        'balance',
    ];

    /**
     * Supplier relationship
     */
    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class)->withTrashed();
    }

    /**
     * Ledger / transactions for this account
     */
    public function transactions(): HasMany
    {
        return $this->hasMany(SupplierAccountTransaction::class);
    }

    /**
     * Optional payments if you maintain a separate payments table
     */
    public function payments(): HasMany
    {
        return $this->hasMany(SupplierPayment::class);
    }
}
