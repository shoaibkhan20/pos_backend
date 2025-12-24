<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SupplierAccountTransaction extends Model
{
    const TYPE_DEBIT  = 'debit';
    const TYPE_CREDIT = 'credit';
    protected $fillable = [
        'supplier_account_id',
        'purchase_id',
        'supplier_payment_id',
        'type',
        'amount',
        'balance_after',
        'remarks',
    ];

    /**
     * Belongs to supplier account
     */
    public function account(): BelongsTo
    {
        return $this->belongsTo(SupplierAccount::class, 'supplier_account_id');
    }

    /**
     * Optional link to product batch
     */
    public function productBatch(): BelongsTo
    {
        return $this->belongsTo(ProductBatch::class);
    }
    public function purchase()
    {
        return $this->belongsTo(Purchase::class, 'purchase_id');
    }
    /**
     * Optional link to payment (if using separate table)
     */
    public function payment(): BelongsTo
    {
        return $this->belongsTo(SupplierPayment::class, 'supplier_payment_id');
    }

    
}
