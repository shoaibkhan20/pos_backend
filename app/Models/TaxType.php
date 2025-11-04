<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * Class TaxType
 */
class TaxType extends Model
{
    use HasFactory;
    protected $fillable = ['name', 'rate'];

    protected $casts = [
        'rate'=>'float'
    ];
    
    public function products()
    {
        return $this->hasMany(Product::class);
    }
}
