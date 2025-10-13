<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Customer extends Model
{
    protected $fillable = [
        'customer_type_id',  
        'name',
        'phone',
        'email',
        'address',
        'ntn',
    ];
    public function type()
    {
        return $this->belongsTo(CustomerType::class, 'customer_type_id');
    }
}
