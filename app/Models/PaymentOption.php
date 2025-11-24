<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class PaymentOption extends Model
{
    protected $fillable = [
        'title',
        'shortcode',
        'payment_type',
        'account_number',
        'is_active',
    ];
}
