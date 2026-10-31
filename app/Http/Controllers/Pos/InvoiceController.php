<?php

namespace App\Http\Controllers\Pos;

use App\Http\Controllers\Controller;
use App\Models\Invoice;
use App\Models\SalePayment;
use Illuminate\Http\Request;

class InvoiceController extends Controller
{
    /**
     * Display a listing of the resource.
     */
    public function index()
    {
        $invoices = Invoice::query()
            ->select([
                'invoices.id',
                'invoices.invoice_number',
                'invoices.sale_id',
            ])
            ->addSelect([
                'total_paid' => SalePayment::selectRaw('COALESCE(SUM(amount),0)')
                    ->whereColumn('sale_id', 'invoices.sale_id'),
            ])
            ->with([
                'sale:id,customer_id,total_amount,grand_total,sale_date', // Added sale_date
                'sale.customer:id,name,customer_type_id',
                'sale.customer.type:id,name',
                'sale.items',
                'sale.items.itemable' => fn ($morph) => $morph->morphWith($this->itemNameRelations()),
                'sale.returns.refund',
            ])
            ->orderByDesc('invoices.id')
            ->tap(fn ($query) => $this->applySearch($query))->paginate($this->pageSize());

        // Transform payload into a DTO
        $data = $invoices->getCollection()->map(function ($inv) {
            $sale = $inv->sale;
            $returned = (float) $sale->returns->sum('total_amount');
            $refunded = (float) $sale->returns->sum(fn ($return) => $return->refund?->amount ?? 0);
            $grand = max((float) ($sale->grand_total ?? 0) - $returned, 0);
            $paid = max((float) ($inv->total_paid ?? 0) - $refunded, 0);

            return [
                'invoice_number' => $inv->invoice_number,
                'sale_date' => $sale->sale_date ?? null, // Include sale date
                'customer_name' => $sale->customer->name ?? 'Walk-in',
                'customer_type' => $sale->customer->type->name ?? '-',
                'total_amount' => $grand,
                'total_paid' => $paid,
                'balance' => max($grand - $paid, 0),
                'total_returned' => $returned,
                'total_refunded' => $refunded,
                'products' => $sale->items->map(function ($item) {
                    return $item->displayName();
                }),
                'items_count' => $sale->items->count(),

            ];
        });

        return response()->json([
            'success' => true,
            'message' => 'Invoices fetched successfully',
            'data' => $data,
            'pagination' => $this->pagination($invoices),
        ]);
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(Request $request)
    {
        //
    }

    /**
     * Display the specified resource.
     */
    public function show(string $invoiceNumber)
    {
        $invoice = Invoice::query()
            ->with([
                'sale:id,customer_id,total_amount,grand_total,sale_date',
                'sale.customer:id,name,customer_type_id',
                'sale.customer.type:id,name',
                'sale.payments:id,sale_id,amount,payment_method,payment_date',
                'sale.items',
                'sale.items.itemable' => fn ($morph) => $morph->morphWith($this->itemNameRelations()),
                'sale.items.returns.posReturn.refund',
                'sale.returns.refund',
            ])
            ->where('invoice_number', $invoiceNumber)
            ->first();

        if (! $invoice) {
            return response()->json([
                'success' => false,
                'message' => 'Invoice not found',
                'data' => null,
            ], 404);
        }

        $sale = $invoice->sale;

        $grossTotalPaid = (float) $sale->payments->sum('amount');
        $totalReturned = (float) $sale->returns->sum('total_amount');
        $totalRefunded = (float) $sale->returns->sum(fn ($return) => $return->refund?->amount ?? 0);
        $totalPaid = max($grossTotalPaid - $totalRefunded, 0);
        $grandTotal = max((float) ($sale->grand_total ?? 0) - $totalReturned, 0);

        $customerName = $sale->customer?->name ?? 'Walk-in';
        $customerType = $sale->customer?->type?->name ?? 'walk-in';

        return response()->json([
            'success' => true,
            'message' => 'Invoice fetched successfully',
            'data' => [
                'invoice_number' => $invoice->invoice_number,
                'sale_date' => $sale->sale_date,

                'customer' => [
                    'name' => $customerName,
                    'type' => $customerType, // ✅ never null
                ],

                'items' => $sale->items->map(function ($item) {
                    $returnedQuantity = (int) $item->returns->sum('quantity');

                    return [
                        'name' => $item->displayName(),
                        'quantity' => $item->quantity,
                        'unit_price' => $item->unit_price,
                        'tax_rate' => $item->tax_rate,
                        'tax_amount' => $item->tax_amount,
                        'total_price' => $item->total_price,
                        'is_return' => false,
                        'returned_quantity' => $returnedQuantity,
                        'net_quantity' => max((int) $item->quantity - $returnedQuantity, 0),
                    ];
                })->concat(
                    $sale->items->flatMap(function ($item) {
                        return $item->returns->map(function ($returnItem) use ($item) {
                            $quantity = (int) $returnItem->quantity;
                            $taxPerUnit = (float) $item->tax_amount / max((int) $item->quantity, 1);

                            return [
                                'name' => $item->displayName(),
                                'quantity' => -$quantity,
                                'unit_price' => -(float) $item->unit_price,
                                'tax_rate' => (float) $item->tax_rate,
                                'tax_amount' => -round($taxPerUnit * $quantity, 2),
                                'total_price' => -(float) $returnItem->subtotal,
                                'is_return' => true,
                                'returned_quantity' => $quantity,
                                'net_quantity' => -$quantity,
                                'return_id' => $returnItem->return_id,
                                'returned_at' => $returnItem->created_at,
                                'reason' => $returnItem->posReturn?->reason,
                            ];
                        });
                    })
                )->values(),

                'summary' => [
                    'total_amount' => max((float) $sale->total_amount - $totalReturned, 0),
                    'grand_total' => $grandTotal,
                    'total_paid' => $totalPaid,
                    'balance' => $grandTotal - $totalPaid,
                    'original_total_amount' => (float) $sale->total_amount,
                    'original_grand_total' => (float) $sale->grand_total,
                    'gross_paid' => $grossTotalPaid,
                    'total_returned' => $totalReturned,
                    'total_refunded' => $totalRefunded,
                ],

                'payments' => $sale->payments->map(fn ($p) => [
                    'amount' => $p->amount,
                    'method' => $p->payment_method,
                    'paid_at' => $p->payment_date,
                    'is_refund' => false,
                ])->concat($sale->returns->filter(fn ($return) => $return->refund)->map(fn ($return) => [
                    'amount' => -(float) $return->refund->amount,
                    'method' => $return->refund->method,
                    'paid_at' => $return->refund->processed_at,
                    'is_refund' => true,
                    'return_id' => $return->id,
                ]))->values(),
            ],
        ]);
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(Request $request, string $id)
    {
        //
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(string $id)
    {
        //
    }

    public function returnInvoice() {}
}
