<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class CatalogueBookCategory extends Model
{
    protected $fillable = ['name', 'parent_id'];

    public function parent()
    {
        return $this->belongsTo(CatalogueBookCategory::class, 'parent_id');
    }

    public function children()
    {
        return $this->hasMany(CatalogueBookCategory::class, 'parent_id');
    }
}
