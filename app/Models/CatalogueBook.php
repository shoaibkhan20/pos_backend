<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphToMany;

class CatalogueBook extends Model
{
    protected $fillable = [
        'name',
        'description',
        'picture',
        'date',
        'quantity',
        // 'available_quantity'
        // NOTE: available_quantity is NOT fillable — it is managed
        // exclusively by syncStatus() after every issue or return.
        // status is also managed by syncStatus(); do NOT set it directly.
        'purchase_price',
        'sale_price',
        'price_code',
        'company_name',
        'catalogue_book_category_id',
        'catalogue_book_sub_category_id',
        'location',
        'last_modified_date',
    ];

    protected $casts = [
        'date'               => 'date',
        'quantity'           => 'integer',
        'available_quantity' => 'integer',
        'purchase_price'     => 'decimal:2',
        'sale_price'         => 'decimal:2',
        'last_modified_date' => 'datetime',
    ];

    /*
    |------------------------------------------------------------------
    | Relationships
    |------------------------------------------------------------------
    */

    public function category()
    {
        return $this->belongsTo(CatalogueBookCategory::class, 'catalogue_book_category_id');
    }

    public function subCategory()
    {
        return $this->belongsTo(CatalogueBookCategory::class, 'catalogue_book_sub_category_id');
    }

    public function tags(): MorphToMany
    {
        return $this->morphToMany(Tag::class, 'taggable');
    }

    public function colors(): MorphToMany
    {
        return $this->tags()->where('type', 'color');
    }

    public function shapes(): MorphToMany
    {
        return $this->tags()->where('type', 'shape');
    }

    /** All issue items (active + closed) for this book. */
    public function issues(): HasMany
    {
        return $this->hasMany(BookIssueItem::class);
    }

    /** Only currently-issued (not yet returned/lost) item records. */
    public function activeIssues(): HasMany
    {
        return $this->hasMany(BookIssueItem::class)->where('status', 'issued');
    }

    /*
    |------------------------------------------------------------------
    | Helpers
    |------------------------------------------------------------------
    */

    /**
     * Total copies currently out with customers.
     * Computed from the DB — always accurate.
     */
    public function issuedQuantity(): int
    {
        return (int) $this->activeIssues()->sum('quantity');
    }

    /**
     * Copies physically in the shop right now.
     */
    public function computedAvailableQuantity(): int
    {
        return max(0, $this->quantity - $this->issuedQuantity());
    }

    /**
     * Recalculate and persist both available_quantity and status.
     *
     * Call this after EVERY issue or return so the DB always reflects
     * real stock. Using saveQuietly() prevents recursive model events.
     */
    public function syncStatus(): void
    {
        $available = $this->computedAvailableQuantity();
        $this->available_quantity = $available;
        $this->status = match (true) {
            $available <= 0              => 'unavailable',
            $available < $this->quantity => 'partially_issued',
            default                      => 'available',
        };
        $this->saveQuietly();
    }
}
