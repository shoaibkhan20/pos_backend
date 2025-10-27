<?php

namespace App\Models;

use App\Traits\LogsActivity;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * Class Category
 * Supports parent/child relationship via parent_id
 */
class Category extends Model
{
    use HasFactory,LogsActivity;

    protected $fillable = ['name', 'parent_id'];

    public function parent()
    {
        return $this->belongsTo(Category::class, 'parent_id');
    }

    public function children()
    {
        return $this->hasMany(Category::class, 'parent_id');
    }

    public function products()
    {
        return $this->hasMany(Product::class);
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
            ->select('users.name');
    }
}
