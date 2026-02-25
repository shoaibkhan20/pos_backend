<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use App\Traits\LogsActivity;

class ExpenseAttachment extends Model
{
    use HasFactory,LogsActivity;

    protected $fillable = [
        'expense_id',
        'file_path',
        'file_name',
    ];

    // Relationships
    public function expense()
    {
        return $this->belongsTo(Expense::class);
    }
}
