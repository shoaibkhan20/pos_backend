<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Sale extends Model
{
    public function items()
    {
        return $this->hasMany(SaleItem::class);
    }

    public function payments()
    {
        return $this->hasMany(SalePayment::class);
    }

    public function customer()
    {
        return $this->hasOne(SaleCustomer::class);
    }

    public function saleCustomer()
    {
        return $this->hasOne(SaleCustomer::class);
    }

    public function invoice()
    {
        return $this->hasOne(Invoice::class);
    }
}
