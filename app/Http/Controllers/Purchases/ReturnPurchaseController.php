<?php

namespace App\Http\Controllers\Purchases;

use App\Http\Controllers\Controller;
use App\Models\Purchase;
use App\Models\PurchaseItem;
use App\Models\PurchaseItemReturn;
use App\Models\StockMovement;
use App\Models\Supplier;
use App\Models\SupplierAccount;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use App\Http\Services\SupplierLedgerService;
class ReturnPurchaseController extends Controller
{
    protected SupplierLedgerService $ledgerService;
    public function __construct(SupplierLedgerService $ledgerService)
    {
        $this->ledgerService = $ledgerService;
    }
    public function store(Request $request, $id)
    {
        $validated = $request->validate([
            'items' => ['required', 'array', 'min:1'],
            'items.*.purchase_item_id' => ['required', 'exists:purchase_items,id'],
            'items.*.quantity' => ['required', 'integer', 'min:1'],
            'items.*.reason' => ['required'],
            'items.*.remarks' => ['nullable', 'string'],
        ]);

        $purchase = Purchase::findOrFail($id);
        $supplier = Supplier::with('account')->findOrFail($purchase->supplier_id);
        DB::transaction(function () use ($validated, $supplier, $purchase) {
            $returnedAmount = 0;
            foreach ($validated['items'] as $item) {
                /** @var PurchaseItem $purchaseItem */
                $purchaseItem = PurchaseItem::lockForUpdate()
                    ->with(['product', 'productVariation'])
                    ->findOrFail($item['purchase_item_id']);
                // Calculate available quantity safely
                $availableQty = $purchaseItem->totalReceivedQuantity()
                    - $purchaseItem->totalReturnsQuantity();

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
                // ✅ Correct financial calculation (partial returns supported)
                $lineReturnAmount = $purchaseItem->purchase_price * $item['quantity'];
                $returnedAmount += $lineReturnAmount;
                // 2️⃣ Apply inventory impact (variant-driven)
                StockMovement::create([
                    'variant_id' => $purchaseItem->productVariation->id,
                    'quantity' => $item['quantity'],
                    'movement_type' => 'out',
                    'reference_id' => $purchaseItem->id,
                    'reference_type' => PurchaseItem::class,
                ]);
                // 3️⃣ Reduce purchase due amount (guarded)
                if ($purchase->due_amount > 0) {
                    $purchase->update([
                        'due_amount' => max(
                            0,
                            $purchase->due_amount - $lineReturnAmount
                        ),
                    ]);
                }
            }
            // 4️⃣ Supplier ledger credit (single, aggregated, audit-safe entry)
            if ($returnedAmount > 0) {
                $this->ledgerService->credit(
                    $supplier->account,
                    $returnedAmount,
                    null,
                    'Products Returned Amount',
                    $purchase->id
                );
            }
        });
        return response()->json([
            'message' => 'Purchase item returns processed successfully',
        ], 200);
    }

}
