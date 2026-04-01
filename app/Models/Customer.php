<?php

namespace App\Models;

use App\Traits\LogsActivity;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Customer extends Model
{
    use LogsActivity;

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

    public function logs()
    {
        return $this->morphMany(ActivityLog::class, 'model');
    }

    // public function saleCustomers()
    // {
    //     return $this->hasMany(SaleCustomer::class);
    // }
    public function sales()
    {
        return $this->hasMany(Sale::class, 'customer_id');
    }

    public function ledger(): HasOne
    {
        return $this->hasOne(CustomerLedger::class, 'customer_id');
    }

    public function ledgerTransactions()
    {
        return $this->hasMany(CustomerLedgerTransaction::class, 'customer_id')->orderBy('id', 'desc');
    }

    // public function sales()
    // {
    //     return $this->hasManyThrough(
    //         Sale::class,
    //         SaleCustomer::class,
    //         'customer_id', // FK on sale_customers
    //         'id',           // FK on sales
    //         'id',           // local key on customers
    //         'sale_id'       // local key on sale_customers
    //     );
    // }
}
