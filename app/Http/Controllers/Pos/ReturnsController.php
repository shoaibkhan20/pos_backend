<?php

namespace App\Http\Controllers\Pos;

use App\Http\Controllers\Controller;
use App\Models\Invoice;
use App\Models\PosReturn;
use App\Models\PosReturnItem;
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
            'sale.items.variant.product',
            'sale.items.variant.value',
            'sale.items.borrowItem', // load borrowed items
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

        $data = [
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
            'items' => $sale->items
                ->map(function ($item) {
                    $returnedQty = $item->returns->sum('quantity');
                    $remainingQty = max($item->quantity - $returnedQty, 0);
                    if ($remainingQty <= 0)
                        return null;

                    // Determine product name safely
                    $productName = $item->is_borrowed_item
                        ? $item->borrowItem?->item_name
                        : $item->variant?->product?->name . ' ' . optional($item->variant?->value)->value;

                    return [
                        'sale_item_id' => $item->id,
                        'variant_id' => $item->variant_id,
                        'product_id' => $item->is_borrowed_item ? null : $item->variant?->product_id,
                        'product_name' => $productName,
                        'quantity' => $remainingQty,
                        'unit_price' => $item->unit_price + ($item->tax_amount / max($item->quantity, 1)),
                    ];
                })
                ->filter()
                ->values(),
            'payments' => $sale->payments->map(fn($payment) => [
                'id' => $payment->id,
                'amount' => $payment->amount,
                'payment_method' => $payment->payment_method,
                'payment_date' => $payment->payment_date,
            ]),
        ];

        return response()->json([
            'success' => true,
            'message' => 'Invoice found successfully',
            'data' => $data,
        ]);
    }



    public function processReturn(Request $request)
    {
        // Step 0: Validate incoming request
        $validated = $request->validate([
            'sale_id' => 'required|integer|exists:sales,id',
            'items' => 'required|array|min:1',
            'items.*.sale_item_id' => 'required|integer|exists:sale_items,id',
            'items.*.quantity' => 'required|integer|min:1',
            'customer_id' => 'nullable|integer|exists:customers,id',
            'reason' => 'nullable|string|max:200',
        ]);

        return DB::transaction(function () use ($validated) {

            // Step 1: Load sale and sale items, lock for update to prevent race conditions
            $sale = Sale::with('items.variant.product', 'customer')
                ->lockForUpdate()
                ->findOrFail($validated['sale_id']);
            $totalAmount = 0;
            // Step 3: Validate each return item quantity and calculate total
            foreach ($validated['items'] as $item) {
                $saleItem = $sale->items->findOrFail($item['sale_item_id']);

                $unitPrice = $saleItem->unit_price + ($saleItem->tax_amount / $saleItem->quantity);
                // Prevent over-returning
                $alreadyReturnedQty = $saleItem->returns->sum('quantity'); // assumes relation exists
                if ($item['quantity'] > ($saleItem->quantity - $alreadyReturnedQty)) {
                    throw new \Exception("Return quantity exceeds sold quantity for item ID {$saleItem->id}.");
                }
                $totalAmount += $unitPrice * $item['quantity'];
            }
            // Step 4: Create POS return record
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
                'processed_by' => auth()->id() ?? 'unknown', // correct user ID
                'processed_at' => now(),
            ]);
            // Step 5: Create return items and stock movements
            foreach ($validated['items'] as $item) {

                $saleItem = $sale->items->find($item['sale_item_id']);
                if (!$saleItem)
                    throw new \Exception("Sale item not found: {$item['sale_item_id']}");

                $unitPrice = $saleItem->unit_price + ($saleItem->tax_amount / max($saleItem->quantity, 1));
                $alreadyReturnedQty = $saleItem->returns->sum('quantity');
                if ($item['quantity'] > ($saleItem->quantity - $alreadyReturnedQty)) {
                    throw new \Exception("Return quantity exceeds sold quantity for item ID {$saleItem->id}.");
                }
                $totalAmount += $unitPrice * $item['quantity'];
                PosReturnItem::create([
                    'return_id' => $posReturn->id,
                    'sale_item_id' => $saleItem->id,
                    // 'product_id' => $saleItem->is_borrowed_item
                    //     ? null
                    //     : $saleItem->variant?->product_id,
                    'quantity' => $item['quantity'],
                    'unit_price' => $unitPrice,
                    'subtotal' => $unitPrice * $item['quantity'],
                ]);

                // Only create stock movement if variant exists
                if ($saleItem->variant_id) {
                    StockMovement::create([
                        'variant_id' => $saleItem->variant_id,
                        'movement_type' => 'in',
                        'quantity' => $item['quantity'],
                        'reference_type' => PosReturn::class,
                        'reference_id' => $posReturn->id,
                    ]);
                }
            }


            // Step 6: Return a slim response
            return response()->json([
                'success' => true,
                'message' => 'Return processed successfully',
                'data' => [
                    'return_id' => $posReturn->id,
                    'sale_id' => $sale->id,
                    'total_amount' => $posReturn->total_amount,
                    'items' => $posReturn->returnItems->map(fn($ri) => [
                        'id' => $ri->id,
                        'sale_item_id' => $ri->sale_item_id,
                        'product_id' => $ri->product_id,
                        'quantity' => $ri->quantity,
                        'unit_price' => $ri->unit_price,
                        'subtotal' => $ri->subtotal,
                    ]),
                ],
            ]);
        });
    }

}
