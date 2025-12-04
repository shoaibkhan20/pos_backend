<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class Supplier extends Model
{
    use HasFactory,SoftDeletes;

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

    public function products()
    {
        return $this->hasMany(Product::class);
    }
}
