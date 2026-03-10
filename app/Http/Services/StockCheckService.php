<?php
# app/Services/StockCheckService.php

namespace App\Http\Services;

use App\Models\StockCheck;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;

class StockCheckService
{
    /**
     * Flag a product for stock check
     */
    public function flag(Model $product): StockCheck
    {
        // Resolve any existing active flag first — one active flag per product
        $this->resolveExisting($product);

        return $product->stockChecks()->create([
            'flagged_by' => Auth::id(),
            'status'     => 'active',
            'flagged_at' => now(),
        ]);
    }

    /**
     * Resolve (clear) the active stock check flag
     */
    public function resolve(StockCheck $stockCheck): StockCheck
    {
        $stockCheck->update([
            'status'      => 'resolved',
            'resolved_at' => now(),
        ]);

        return $stockCheck->fresh();
    }

    /**
     * Check if product is safe to sell — call this at POS before sale
     */
    public function validateForSale(Model $product): array
    {
        $activeFlag = $product->activeStockCheck()
                              ->with('flaggedBy')
                              ->first();

        if (! $activeFlag) {
            return [
                'can_sell' => true,
                'flagged'  => false,
            ];
        }

        return [
            'can_sell'   => false,
            'flagged'    => true,
            'flagged_by' => $activeFlag->flaggedBy->name,
            'flagged_at' => $activeFlag->flagged_at->toDateTimeString(),
            'check_id'   => $activeFlag->id,
        ];
    }

    // ─── Private ─────────────────────────────────────────────

    private function resolveExisting(Model $product): void
    {
        $product->activeStockCheck()->update([
            'status'      => 'resolved',
            'resolved_at' => now(),
        ]);
    }
}