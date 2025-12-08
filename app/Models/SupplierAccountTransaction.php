<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SupplierAccountTransaction extends Model
{
    protected $fillable = [
        'supplier_account_id',
        'product_batch_id',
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

    /**
     * Optional link to payment (if using separate table)
     */
    public function payment(): BelongsTo
    {
        return $this->belongsTo(SupplierPayment::class, 'supplier_payment_id');
    }
}
