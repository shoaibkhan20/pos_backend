<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use App\Traits\LogsActivity;
class CatalogueProductAttribute extends Model
{
    use HasFactory,LogsActivity;
    protected $fillable = [
        'article_id',
        'attributable_id',
        'attributable_type',
    ];
    /**
     * Parent article.
     */
    public function article()
    {
        return $this->belongsTo(CatalogProductArticle::class, 'article_id');
    }
    /**
     * Polymorphic attribute (Color or Shape).
     */
    public function attributable()
    {
        return $this->morphTo();
    }
}
