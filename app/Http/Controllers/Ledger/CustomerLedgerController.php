<?php

namespace App\Http\Controllers\Ledger;

use App\Http\Controllers\Controller;
use App\Models\Customer;
use Illuminate\Http\Request;

class CustomerLedgerController extends Controller
{
    public function customerInvoiceLedger($customerId)
    {
        $customer = Customer::with([
            'ledger',
            'sales.payments',
            'sales.items.variant.product',
            'sales.items.returns',
            'type', // to check customer type
        ])->find($customerId);

        if (!$customer) {
            return response()->json([
                'success' => false,
                'message' => 'Customer not found',
                'data' => null,
                'errors' => ['customer' => 'Invalid customer ID'],
            ], 404);
        }

        $ledger = $customer->sales?->map(function ($sale) {
            $totalReceived = $sale->payments?->sum('amount') ?? 0;
            $totalAmount = ($sale->total_amount  - $sale->returns?->sum('total_amount')) ?? 0 ;
            $items = $sale->items?->map(function ($item) {
                $returnedQty = $item->returns?->sum('quantity') ?? 0;
                return [
                    'id' => $item->id,
                    'product_id' => $item->variant?->product_id,
                    'product' => $item->variant?->product?->name,
                    'ordered_quantity' => $item->quantity,
                    'total_amount'=>(float)$item->total_price,
                    'has_returns' => $returnedQty > 0,
                    'returned_quantity' => (int) $returnedQty,
                ];
            }) ?? [];

            $returnsSummary = $sale->items
                    ?->filter(fn($item) => $item->returns?->isNotEmpty())
                ->groupBy(fn($item) => $item->variant?->product_id)
                ->map(function ($items) {
                    return [
                        'product_id' => $items->first()->variant?->product_id,
                        'product' => $items->first()->variant?->product?->name,
                        'returned_quantity' => $items->sum(fn($i) => $i->returns->sum('quantity')),
                    ];
                })
                ->values()
                ->all() ?? [];

            return [
                'invoice_date' => $sale->sale_date?->format('Y-m-d'),
                'invoice_number' => $sale->invoice?->invoice_number,
                'total_amount' => (float) ($totalAmount?? 0),
                'received_payment' => (float) $totalReceived,
                'balance' => (float) ($totalAmount - $totalReceived ),
                'sale_status' => $sale->status,
                'payment_method' => $sale->payment_method,
                'items' => $items,
                'returns_summary' => $returnsSummary,
            ];
        }) ?? [];

        // Determine ledger balance
        $balance = $customer->name === 'Walk-in'
            ? $customer->sales?->sum(fn($s) => $s->total_amount - $s->payments?->sum('amount') - $s->returns?->sum('total_amount')) ?? 0
            : (float) ($customer->ledger?->balance ?? 0);

        return response()->json([
            'success' => true,
            'message' => 'Customer invoice ledger fetched successfully',
            'data' => [
                'id' => $customer->id,
                'name' => $customer->name,
                'email' => $customer->email,
                'phone' => $customer->phone,
                'balance' => $balance,
                'ledger' => $ledger,
                'summary' => [
                    'total_invoices' => $customer->sales?->count() ?? 0,
                    'total_received' => $customer->sales?->sum(fn($s) => $s->payments?->sum('amount') ?? 0) ?? 0,
                    'total_due' => $customer->sales?->sum(fn($s) => $s->total_amount - ($s->payments?->sum('amount') ?? 0) - $s->returns?->sum('total_amount')) ?? 0,
                ],
            ],
            'errors' => null,
        ]);
    }

}
