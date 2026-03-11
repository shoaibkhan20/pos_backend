<?php

namespace App\Http\Controllers\Products;
use App\Http\Controllers\Controller;

use Illuminate\Http\Request;
use App\Models\StockCheck;
use App\Http\Services\StockCheckService;
use Illuminate\Http\JsonResponse;
class StockCheckController extends Controller
{
    // Map once, reuse everywhere in this controller
    protected array $allowedTypes = [
        'product' => \App\Models\Product::class,
        'product_variant' => \App\Models\ProductVariant::class,
        'catalogue_lot' => \App\Models\CatalogProductArticleLot::class,
    ];
    public function __construct(private StockCheckService $service)
    {
    }
    // ─── Resolve morph model ──────────────────────────────────
    private function resolveCheckable(string $type, int $id)
    {
        abort_unless(array_key_exists($type, $this->allowedTypes), 422, 'Invalid product type.');
        return $this->allowedTypes[$type]::findOrFail($id);
    }
    /**
     * POST /stock-checks/flag
     */
    public function flag(Request $request): JsonResponse
    {
        $request->validate([
            'checkable_type' => 'required|string|in:' . implode(',', array_keys($this->allowedTypes)),
            'checkable_id' => 'required|integer',
        ]);
        $product = $this->resolveCheckable($request->checkable_type, $request->checkable_id);
        if ($product->isFlagged()) {
            return response()->json([
                'message' => 'Product is already flagged for stock check.',
            ], 409);
        }
        $check = $this->service->flag($product);
        return response()->json([
            'message' => 'Product flagged for stock check.',
            'data' => $check->load('flaggedBy'),
        ], 201);
    }

    // ─── Start Inspection ─────────────────────────────────────
    public function startInspection(StockCheck $stockCheck): JsonResponse
    {
        $check = $this->service->startInspection($stockCheck);
        return response()->json([
            'message' => 'Stock check moved to inspecting.',
            'data'    => $check->load('inspectedBy'),
        ]);
    }

    // ─── Mark Damaged ─────────────────────────────────────────

    public function markDamaged(StockCheck $stockCheck, Request $request): JsonResponse
    {
        $request->validate([
            'damaged_quantity' => 'nullable|integer|min:1',
            'damage_notes'     => 'nullable|string',
        ]);

        $check = $this->service->markDamaged(
            stockCheck:      $stockCheck,
            damagedQuantity: $request->damaged_quantity,
            damageNotes:     $request->damage_notes,
        );
        return response()->json([
            'message' => 'Stock marked as damaged.',
            'data'    => $check->load(['flaggedBy', 'inspectedBy']),
        ]);
    }
    /**
     * PATCH /stock-checks/{stockCheck}/resolve
     */
    public function resolve(StockCheck $stockCheck): JsonResponse
    {
        if ($stockCheck->status === 'resolved') {
            return response()->json([
                'message' => 'Stock check is already resolved.',
            ], 409);
        }
        $check = $this->service->resolve($stockCheck);
        return response()->json([
            'message' => 'Stock check resolved.',
            'data' => $check,
        ]);
    }

    /**
     * GET /stock-checks/status
     */
    public function status(Request $request): JsonResponse
    {
        $request->validate([
            'checkable_type' => 'required|string|in:' . implode(',', array_keys($this->allowedTypes)),
            'checkable_id' => 'required|integer',
        ]);
        $product = $this->resolveCheckable($request->checkable_type, $request->checkable_id);
        $result = $this->service->validateForSale($product);
        return response()->json($result);
    }
}
