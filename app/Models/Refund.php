<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use App\Traits\LogsActivity;

class Refund extends Model
{
    use HasFactory,LogsActivity;

    protected $table = 'refunds';

    protected $fillable = [
        'return_id',
        'amount',
        'method',
        'processed_by',
        'processed_at',
    ];

    /**
     * The return associated with this refund
     */
    public function posReturn()
    {
        return $this->belongsTo(PosReturn::class, 'return_id');
    }

    /**
     * User who processed the refund
     */
    public function processor()
    {
        return $this->belongsTo(User::class, 'processed_by');
    }
}
