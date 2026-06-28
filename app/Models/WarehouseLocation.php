<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class WarehouseLocation extends Model
{
    use HasFactory;

    protected $fillable = [
        'locatable_type',
        'locatable_id',
        'warehouse_location',
        'rack_number',
        'quantity',
    ];

    /**
     * Get the parent locatable model (CatalogProductArticleLot, or any future model).
     */
    public function locatable()
    {
        return $this->morphTo();
    }
}
