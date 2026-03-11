<?php
# app/Traits/HasStockCheck.php

namespace App\Traits;

use App\Models\StockCheck;
use Illuminate\Database\Eloquent\Relations\MorphMany;

trait HasStockCheck
{
    public function stockChecks(): MorphMany
    {
        return $this->morphMany(StockCheck::class, 'checkable');
    }

    public function activeStockCheck(): MorphMany
    {
        return $this->morphMany(StockCheck::class, 'checkable')
                    ->whereIn('status', ['stock-check','inspecting','damaged']);
    }
    public function isFlagged(): bool
    {
        return $this->activeStockCheck()->exists();
    }
}