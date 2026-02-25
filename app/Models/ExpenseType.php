<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use App\Traits\LogsActivity;

class ExpenseType extends Model
{
    use HasFactory,LogsActivity;

    protected $fillable = [
        'name',
        'description',
    ];

    // Relationships
    public function expenses()
    {
        return $this->hasMany(Expense::class);
    }
}
