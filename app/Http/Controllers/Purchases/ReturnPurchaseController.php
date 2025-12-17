<?php

namespace App\Http\Controllers\Purchases;

use App\Http\Controllers\Controller;
use App\Models\PurchaseItem;
use App\Models\PurchaseItemReturn;
use App\Models\StockMovement;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ReturnPurchaseController extends Controller
{
    public function store(Request $request, $id)
    {
        $validated = $request->validate([
            'items' => ['required', 'array', 'min:1'],
            'items.*.purchase_item_id' => ['required', 'exists:purchase_items,id'],
            'items.*.quantity' => ['required', 'integer', 'min:1'],
            'items.*.reason' => ['required'],
            'items.*.remarks' => ['nullable', 'string'],
        ]);

        DB::transaction(function () use ($validated) {
            foreach ($validated['items'] as $item) {

                /** @var PurchaseItem $purchaseItem */
                $purchaseItem = PurchaseItem::lockForUpdate()
                    ->with(['product', 'productVariation'])
                    ->findOrFail($item['purchase_item_id']);

                // Total already returned for this purchase item
                $returnedQty = PurchaseItemReturn::where(
                    'purchase_item_id',
                    $purchaseItem->id
                )->sum('quantity');

                $availableQty = $purchaseItem->totalReceivedQuantity() - $returnedQty;

                if ($item['quantity'] > $availableQty) {
                    throw ValidationException::withMessages([
                        'quantity' => "Return quantity exceeds available quantity for purchase item ID {$purchaseItem->id}",
                    ]);
                }

                // 1️⃣ Record return event
                PurchaseItemReturn::create([
                    'purchase_item_id' => $purchaseItem->id,
                    'quantity' => $item['quantity'],
                    'reason' => $item['reason'],
                    'remarks' => $item['remarks'] ?? null,
                ]);

                // 2️⃣ Apply inventory impact (variant-driven)
                if ($purchaseItem->received_quantity >= $item['quantity']) {
                    StockMovement::create([
                        'product_id' => $purchaseItem->product->id,
                        'variant_id' => $purchaseItem->productVariation->id,
                        'quantity' => $item['quantity'],
                        'movement_type' => 'out',
                        'reference_id' => $purchaseItem->id,
                        'reference_type' => PurchaseItem::class,
                        'created_by' => auth()->id(),
                    ]);
                }

                $returnPurchasePrices = $purchaseItem->purchase_price * $item['quantity'];
                $itemDueAmount = $purchaseItem->purchase->due_amount;
                if ($itemDueAmount >= $returnPurchasePrices) {
                    $purchaseItem->purchase->update([
                        'due_amount' => $itemDueAmount - $returnPurchasePrices,
                    ]);
                }
            }
        });

        return response()->json([
            'message' => 'Purchase item returns processed successfully',
        ], 200);
    }
}
