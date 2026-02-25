<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use App\Traits\LogsActivity;

class CustomerLedgerTransaction extends Model
{

    use LogsActivity;
    protected $fillable = [
        'customer_id',
        'sale_id',
        'sale_payment_id',
        'type',
        'amount',
        'balance_after',
        'remarks',
    ];

    public function customer()
    {
        return $this->belongsTo(Customer::class);
    }

    public function sale()
    {
        return $this->belongsTo(Sale::class,'sale_id');
    }

    public function payment()
    {
        return $this->belongsTo(SalePayment::class, 'sale_payment_id');
    }
}
