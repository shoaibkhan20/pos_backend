<?php

namespace App\Http\Controllers\Pos;

use App\Http\Controllers\Controller;
use App\Models\CatalogProductArticleLot;
use App\Models\Invoice;
use App\Models\PosReturn;
use App\Models\PosReturnItem;
use App\Models\ProductVariant;
use App\Models\Refund;
use Illuminate\Http\Request;
use App\Models\Sale;
use App\Models\Return as ReturnModel;
use App\Models\ReturnItem;
use App\Models\StockMovement;
use Illuminate\Support\Facades\DB;
class ReturnsController extends Controller
{

    public function locateSaleByInvoiceNumber(string $invoiceNumber)
    {
        $invoice = Invoice::with([
            'sale.items.returns',
            'sale.items.itemable' => fn ($morph) => $morph->morphWith($this->itemNameRelations()), // polymorphic
            'sale.customer',
            'sale.payments'
        ])->where('invoice_number', $invoiceNumber)->first();

        if (!$invoice) {
            return response()->json([
                'success' => false,
                'message' => 'Invoice not found',
                'data' => null,
            ], 404);
        }

        $sale = $invoice->sale;

        $items = $sale->items
            ->map(function ($item) {
                $returnedQty = $item->returns->sum('quantity');
                $remainingQty = max($item->quantity - $returnedQty, 0);

                if ($remainingQty <= 0) {
                    return null;
                }

                // Determine product info using helper accessors
                if ($item->isVariant()) {
                    $productName = optional($item->variant->product)->name
                        . ' ' . optional($item->variant->value)->value;
                    $productId = $item->variant->product_id ?? null;
                    $variantId = $item->variant->id ?? null;

                } elseif ($item->isBorrowed()) {
                    $productName = $item->borrowItem->item_name ?? 'Borrowed Item';
                    $productId = null;
                    $variantId = null;

                } elseif ($item->isCatalogue()) {
                    $productName = $item->catalogueLot->article->product->name ?? 'Catalogue Item';
                    $productId = null;
                    $variantId = null;

                } else {
                    $productName = 'Unknown Item';
                    $productId = null;
                    $variantId = null;
                }

                return [
                    'sale_item_id' => $item->id,
                    'itemable_type' => class_basename($item->itemable_type),
                    'itemable_id' => $item->itemable_id,
                    'variant_id' => $variantId,
                    'product_id' => $productId,
                    'product_name' => $productName,
                    'quantity' => $remainingQty,
                    'unit_price' => round(
                        $item->unit_price + ($item->tax_amount / max($item->quantity, 1)),
                        2
                    ),
                ];
            })
            ->filter()
            ->values();

        return response()->json([
            'success' => true,
            'message' => 'Invoice found successfully',
            'data' => [
                'invoice_id' => $invoice->id,
                'invoice_number' => $invoice->invoice_number,
                'sale_id' => $sale->id,
                'sale_date' => $sale->sale_date,
                'total_amount' => $sale->total_amount,
                'grand_total' => $sale->grand_total,
                'payment_method' => $sale->payment_method,
                'status' => $sale->status,
                'customer' => [
                    'id' => $sale->customer->id ?? null,
                    'name' => $sale->customer->name ?? null,
                    'phone' => $sale->customer->phone ?? null,
                ],
                'items' => $items,
                'payments' => $sale->payments->map(fn($payment) => [
                    'id' => $payment->id,
                    'amount' => $payment->amount,
                    'payment_method' => $payment->payment_method,
                    'payment_date' => $payment->payment_date,
                ]),
            ],
        ]);
    }


    public function processReturn(Request $request)
    {
        $validated = $request->validate([
            'sale_id' => 'required|integer|exists:sales,id',
            'items' => 'required|array|min:1',
            'items.*.sale_item_id' => 'required|integer|exists:sale_items,id',
            'items.*.quantity' => 'required|integer|min:1',
            'customer_id' => 'nullable|integer|exists:customers,id',
            'reason' => 'nullable|string|max:200',
            'refund_method' => 'nullable|string',
        ]);

        return DB::transaction(function () use ($validated) {
            /** ----------------------------------------
             * Load Sale with polymorphic items
             * ---------------------------------------- */
            $sale = Sale::with([
                'items.itemable',
                'items.returns',
                'customer',
            ])
                ->lockForUpdate()
                ->findOrFail($validated['sale_id']);

            $totalAmount = 0;

            /** ----------------------------------------
             * Step 1: Validate quantities & calculate total
             * ---------------------------------------- */
            foreach ($validated['items'] as $item) {

                $saleItem = $sale->items->firstWhere('id', $item['sale_item_id']);
                if (!$saleItem) {
                    throw new \Exception("Sale item not found: {$item['sale_item_id']}");
                }

                $alreadyReturnedQty = $saleItem->returns->sum('quantity');
                $remainingQty = $saleItem->quantity - $alreadyReturnedQty;

                if ($item['quantity'] > $remainingQty) {
                    throw new \Exception("Return quantity exceeds remaining quantity for SaleItem #{$saleItem->id}");
                }

                $unitPrice = $saleItem->unit_price
                    + ($saleItem->tax_amount / max($saleItem->quantity, 1));

                $totalAmount += $unitPrice * $item['quantity'];
            }

            /** ----------------------------------------
             * Step 2: Create Return record
             * ---------------------------------------- */
            $posReturn = null;
            $posReturn = PosReturn::create([
                'sale_id' => $sale->id,
                'customer_id' => $validated['customer_id'] ?? $sale->customer_id,
                'total_amount' => $totalAmount,
                'reason' => $validated['reason'] ?? null,
            ]);

            Refund::create([
                'return_id' => $posReturn->id,
                'amount' => $totalAmount,
                'method' => $validated['refund_method'] ?? 'cash',
                'processed_by' => auth()->id(),
                'processed_at' => now(),
            ]);

            /** ----------------------------------------
             * Step 3: Create return items & stock movements
             * ---------------------------------------- */
            foreach ($validated['items'] as $item) {

                $saleItem = $sale->items->firstWhere('id', $item['sale_item_id']);

                $unitPrice = $saleItem->unit_price
                    + ($saleItem->tax_amount / max($saleItem->quantity, 1));

                PosReturnItem::create([
                    'return_id' => $posReturn->id,
                    'sale_item_id' => $saleItem->id,
                    'quantity' => $item['quantity'],
                    'unit_price' => $unitPrice,
                    'subtotal' => $unitPrice * $item['quantity'],
                ]);

                /** ----------------------------------------
                 * VARIANT → Restore stock via movement
                 * ---------------------------------------- */
                if ($saleItem->isVariant()) {

                    /** @var ProductVariant $variant */
                    $variant = $saleItem->itemable;

                    StockMovement::create([
                        'variant_id' => $variant->id,
                        'movement_type' => 'in',
                        'quantity' => $item['quantity'],
                        'reference_type' => PosReturn::class,
                        'reference_id' => $posReturn->id,
                    ]);
                }

                /** ----------------------------------------
                 * CATALOGUE → Restore lot quantity
                 * ---------------------------------------- */
                if ($saleItem->isCatalogue()) {

                    /** @var CatalogProductArticleLot $lot */
                    $lot = $saleItem->itemable;
                    // Lock row defensively (already inside transaction)
                    $lot->increment('quantity', $item['quantity']);
                    // Optional: reactivate lot if it was depleted earlier
                    if (!$lot->is_active) {
                        $lot->update(['is_active' => true]);
                    }
                }
                /**
                 * Borrowed items → no stock adjustments
                 */
            }
            /** ----------------------------------------
             * Response
             * ---------------------------------------- */
            return response()->json([
                'success' => true,
                'message' => 'Return processed successfully',
                'data' => [
                    'return_id' => $posReturn->id,
                    'sale_id' => $sale->id,
                    'total_amount' => $posReturn->total_amount,
                ],
            ]);
        });
    }
}
