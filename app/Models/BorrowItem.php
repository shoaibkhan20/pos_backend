<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use App\Traits\LogsActivity;
class BorrowItem extends Model
{
    use LogsActivity;
    /**
     * Mass assignable attributes
     */
    protected $fillable = [
        'sale_id',
        'item_name',
        'supplier_name',
    ];
    /**
     * A borrow item belongs to a sale item
     */
    public function sale()
    {
        return $this->belongsTo(Sale::class);
    }
    /**
     * Convenience accessor (optional but useful)
     * Allows unified access in invoices / UI
     */
    public function getDisplayNameAttribute(): string
    {
        return $this->item_name;
    }

}
