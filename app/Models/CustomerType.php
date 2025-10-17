<?php

namespace App\Models;

use App\Traits\LogsActivity;
use Illuminate\Database\Eloquent\Model;

class CustomerType extends Model
{
    use LogsActivity;

    protected $fillable = [
        'name',
    ];

    public function customers()
    {
        return $this->hasMany(Customer::class, 'customer_type_id');
    }

    public function logs()
    {
        return $this->morphMany(ActivityLog::class, 'model');
    }

    public function creator()
    {
        return $this->hasOneThrough(
            User::class,
            ActivityLog::class,
            'model_id',   // FK on ActivityLog (points to current model)
            'id',         // FK on User
            'id',         // Local key on current model
            'user_id'     // Local key on ActivityLog
        )
            ->where('activity_logs.model_type', '=', self::class)
            ->where('activity_logs.action_type', '=', 'create')
            ->select('users.name', 'activity_logs.model_id as laravel_through_key');
    }
}
