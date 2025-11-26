<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Supplier extends Model
{
    use HasFactory;

    protected $fillable = [
        'name',
        'email',
        'phone',
        'whatsapp_contact',
        'company_name',
        'address',
    ];

    public function batches()
    {
        return $this->hasMany(ProductBatch::class);
    }
}
