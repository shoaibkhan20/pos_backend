<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use App\Traits\LogsActivity;
class CatalogProductArticleLot extends Model
{
    use HasFactory,LogsActivity;

    protected $fillable = [
        'article_id',
        'lot_number',
        'quantity',
        'warehouse_location',
        'rack_number',
        'supplier_id',
        'is_active',
    ];

    /**
     * Link back to parent article
     */
    public function article()
    {
        return $this->belongsTo(CatalogProductArticle::class);
    }
    
    public function supplier()
    {
        return $this->belongsTo(Supplier::class);
    }

}
