<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use App\Traits\LogsActivity;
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
}
