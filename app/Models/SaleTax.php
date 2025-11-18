<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class SaleTax extends Model
{
    use HasFactory;

    protected $fillable = [
        'sale_id',
        'name',
        'rate',
        'amount',
    ];

    /**
     * A sale_tax belongs to one sale.
     */
    public function sale()
    {
        return $this->belongsTo(Sale::class);
    }
}
