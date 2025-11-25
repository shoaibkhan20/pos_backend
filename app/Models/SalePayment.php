<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class SalePayment extends Model
{
    protected $fillable = [
        'sale_id',
        'payment_method',
        'amount',
        'card_type',
        'payment_option_id',
        'received_by',
        'payment_date',
    ];

    public function sale()
    {
        return $this->belongsTo(Sale::class);
    }

    public function receivedBy()
    {
        return $this->belongsTo(User::class, 'received_by');
    }

    public function paymentOption()
    {
        return $this->belongsTo(PaymentOption::class);
    }
}
