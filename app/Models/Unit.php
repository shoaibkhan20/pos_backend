<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use App\Traits\LogsActivity;

/**
 * Class Unit
 * measurement unit (kg, pcs, liter)
 */
class Unit extends Model
{
    use HasFactory,LogsActivity;

    protected $fillable = ['name', 'abbreviation'];

    public function products()
    {
        return $this->hasMany(Product::class);
    }
}
