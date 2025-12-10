<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SupplierPayment extends Model
{
    protected $fillable = [
        'supplier_account_id',
        'payment_date',
        'amount',
        'payment_method',
        'notes',
    ];
    /**
     * Payment belongs to an account
     */
    public function account(): BelongsTo
    {
        return $this->belongsTo(SupplierAccount::class, 'supplier_account_id');
    }
    /**
     * Optional link to ledger transaction
     */
    public function accountTransactions(): BelongsTo
    {
        return $this->belongsTo(SupplierAccountTransaction::class, 'id', 'supplier_payment_id');
    }


    public function purchase()
    {
        return $this->belongsTo(Purchase::class);
    }
}
