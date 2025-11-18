<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class CustomerLedger extends Model
{
    protected $fillable = ['customer_id', 'balance'];

    /**
     * Balance semantics:
     *   positive => customer credit (you owe the customer)
     *   negative => customer payable (customer owes you)
    */
    public function customer()
    {
        return $this->belongsTo(Customer::class);
    }
}
