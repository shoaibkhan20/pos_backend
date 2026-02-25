<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use App\Traits\LogsActivity;

class PaymentOption extends Model
{
    use LogsActivity;
    protected $fillable = [
        'title',
        'shortcode',
        'payment_type',
        'account_number',
        'is_active',
    ];
}
