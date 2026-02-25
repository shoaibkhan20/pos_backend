<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use App\Traits\LogsActivity;

class Purchase extends Model
{
    use LogsActivity;
    protected $fillable = [
        'supplier_id',
        'invoice_no',
        'invoice_date',
        'total_amount',
        'due_amount',
        'status',
        'payment_status',
        'notes',
        'created_by',
        'updated_by',
    ];

    protected $casts = [
        'invoice_date' => 'datetime:Y-m-d',
    ];

    /* -------------------------
     | Relationships
     |-------------------------- */
    // A purchase belongs to a supplier
    public function supplier()
    {
        return $this->belongsTo(Supplier::class)->withTrashed();
    }

    // A purchase has many items
    public function products()
    {
        return $this->hasMany(PurchaseItem::class);
    }

    public function payments()
    {
        return $this->hasMany(SupplierAccountTransaction::class, 'purchase_id');
    }

    // Created by employee
    public function creator()
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    // Updated by employee
    public function updater()
    {
        return $this->belongsTo(User::class, 'updated_by');
    }
}
