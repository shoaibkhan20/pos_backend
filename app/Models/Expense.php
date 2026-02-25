<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use App\Traits\LogsActivity;

class Expense extends Model
{
    use HasFactory,LogsActivity;

    protected $fillable = [
        'name',
        'expense_type_id',
        'description',
        'total_amount',
        'date',
        'status',
    ];

    // Relationships
    public function type()
    {
        return $this->belongsTo(ExpenseType::class, 'expense_type_id');
    }

    public function attachments()
    {
        return $this->hasMany(ExpenseAttachment::class);
    }
}
