<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use App\Traits\LogsActivity;

class PosReturn extends Model
{
    use HasFactory,LogsActivity;

    protected $table = 'pos_returns';

    protected $fillable = [
        'sale_id',
        'customer_id',
        'total_amount',
        'refund_status',
        'reason',
        'created_by',
    ];

    /**
     * The sale associated with this return
     */
    public function sale()
    {
        return $this->belongsTo(Sale::class);
    }

    /**
     * The customer associated with this return
     */
    public function customer()
    {
        return $this->belongsTo(Customer::class);
    }

    /**
     * The user who created the return
     */
    public function creator()
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /**
     * The items included in this return
     */
    public function returnItems()
    {
        return $this->hasMany(PosReturnItem::class, 'return_id');
    }

    /**
     * Refund associated with this return (optional)
     */
    public function refund()
    {
        return $this->hasOne(Refund::class, 'return_id');
    }
}
