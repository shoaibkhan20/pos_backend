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
            'status' => 'stock-check',
            'flagged_at' => now(),
        ]);
    }


    // ─── Stage 2: Start inspecting ───────────────────────────
    public function startInspection(StockCheck $stockCheck): StockCheck
    {
        abort_unless($stockCheck->isActive(), 422, 'Only active checks can be moved to inspecting.');
        $stockCheck->update([
            'status' => 'inspecting',
            'inspected_by' => Auth::id(),
        ]);
        return $stockCheck->fresh();
    }

    // ─── Stage 3a: Mark as damaged ───────────────────────────

    public function markDamaged(
        StockCheck $stockCheck,
        ?int $damagedQuantity = null,
        ?string $damageNotes = null
    ): StockCheck {
        abort_unless(
            in_array($stockCheck->status, ['stock-check', 'inspecting']),
            422,
            'Only active or inspecting checks can be marked as damaged.'
        );
        $stockCheck->update([
            'status' => 'damaged',
            'inspected_by' => Auth::id(),
            'damaged_quantity' => $damagedQuantity,
            'damage_notes' => $damageNotes,
        ]);
        return $stockCheck->fresh();
    }

    // ─── Stage 3b: Resolve (no damage found) ─────────────────
    public function resolve(StockCheck $stockCheck): StockCheck
    {
        abort_unless(
            in_array($stockCheck->status, ['stock-check', 'inspecting', 'damaged']),
            422,
            'Stock check is already resolved.'
        );

        $stockCheck->update([
            'status'       => 'resolved',
            'inspected_by' => Auth::id(),
            'resolved_at'  => now(),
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

        if (!$activeFlag) {
            return [
                'can_sell' => true,
                'flagged' => false,
            ];
        }

        return [
            'can_sell' => false,
            'flagged' => true,
            'flagged_by' => $activeFlag->flaggedBy->name,
            'flagged_at' => $activeFlag->flagged_at->toDateTimeString(),
            'check_id' => $activeFlag->id,
        ];
    }

    // ─── Private ─────────────────────────────────────────────

    private function resolveExisting(Model $product): void
    {
        $product->activeStockCheck()->update([
            'status' => 'resolved',
            'resolved_at' => now(),
        ]);
    }
}