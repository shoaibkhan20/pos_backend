<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class CatalogueBookCategory extends Model
{
    protected $fillable = ['name', 'parent_id'];

    protected static function booted(): void
    {
        static::saving(function (CatalogueBookCategory $category): void {
            $category->name = trim($category->name);
        });
    }

    public function parent()
    {
        return $this->belongsTo(CatalogueBookCategory::class, 'parent_id');
    }

    public function children()
    {
        return $this->hasMany(CatalogueBookCategory::class, 'parent_id');
    }
}
