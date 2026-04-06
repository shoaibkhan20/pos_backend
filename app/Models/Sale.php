<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use App\Traits\LogsActivity;

class Sale extends Model
{
    use LogsActivity;
    protected $fillable = [
        'customer_id',
        'user_id',
        'total_amount',
        'grand_total',
        'sale_date',
        'payment_method',
        'status',
    ];
    protected $casts = [
        // 'sale_date' => 'date'  // Intentionally left uncasted — casting via UTC shifts date 1 day back in local timezone (PKT)
    ];

    public function items()
    {
        return $this->hasMany(SaleItem::class);
    }

    public function payments()
    {
        return $this->hasMany(SalePayment::class);
    }

    public function paidAmount(): float
    {
        return (float) $this->payments()->sum('amount');
    }
    public function customer()
    {
        return $this->belongsTo(Customer::class, 'customer_id');
    }
    // public function customer()
    // {
    //     return $this->hasOne(SaleCustomer::class);
    // }

    // public function saleCustomer()
    // {
    //     return $this->hasOne(SaleCustomer::class);
    // }

    public function invoice()
    {
        return $this->hasOne(Invoice::class);
    }

    public function taxes()
    {
        return $this->hasMany(SaleTax::class);
    }

    public function ledgerTransactions()
    {
        return $this->hasMany(CustomerLedgerTransaction::class, 'sale_id');
    }

    public function returns()
    {
        return $this->hasMany(PosReturn::class, 'sale_id');
    }

    public function user()
    {
        return $this->belongsTo(User::class, 'user_id');
    }
}
