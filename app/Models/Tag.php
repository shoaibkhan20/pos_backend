<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use App\Traits\LogsActivity;

class Tag extends Model
{
    use HasFactory, LogsActivity;

    protected $fillable = [
        'name',
        'type',
    ];

    /**
     * Get all articles associated with this tag.
     */
    public function articles()
    {
        return $this->morphedByMany(CatalogProductArticle::class, 'taggable');
    }

    /**
     * Get all products associated with this tag.
     */
    public function products()
    {
        return $this->morphedByMany(Product::class, 'taggable');
    }

    public function catalogueBooks()
    {
        return $this->morphedByMany(CatalogueBook::class, 'taggable');
    }
}
