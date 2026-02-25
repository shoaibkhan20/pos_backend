<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use App\Traits\LogsActivity;

class Supplier extends Model
{
    use HasFactory,SoftDeletes,LogsActivity;

    protected $fillable = [
        'name',
        'email',
        'phone',
        'whatsapp_contact',
        'company_name',
        'address',
    ];

    public function batches()
    {
        return $this->hasMany(ProductBatch::class);
    }

    public function products()
    {
        return $this->hasMany(Product::class);
    }

    /**
     * Supplier has one account (current balance container)
     */
    public function account()
    {
        return $this->hasOne(SupplierAccount::class,'supplier_id');
    }

    public function purchases()
    {
        return $this->hasMany(Purchase::class,'supplier_id');
    }

    /**
     * All transactions affecting this supplier (via account)
     */
    public function transactions()
    {
        return $this->hasManyThrough(
            SupplierAccountTransaction::class,
            SupplierAccount::class,
            'supplier_id',             // Foreign key on SupplierAccount
            'supplier_account_id',     // Foreign key on SupplierAccountTransaction
            'id',                      // Local key on Supplier
            'id'                       // Local key on SupplierAccount
        );
    }

    /**
     * Optional: all payments made to this supplier (via account)
     */
    public function payments()
    {
        return $this->hasManyThrough(
            SupplierPayment::class,
            SupplierAccount::class,
            'supplier_id',           // Foreign key on SupplierAccount
            'supplier_account_id',   // Foreign key on SupplierPayment
            'id',                    // Local key on Supplier
            'id'                     // Local key on SupplierAccount
        );
    }
}
