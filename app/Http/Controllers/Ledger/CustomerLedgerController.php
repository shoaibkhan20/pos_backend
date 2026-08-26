<?php

namespace App\Http\Controllers\Ledger;

use App\Http\Controllers\Controller;
use App\Models\Customer;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Psy\Command\WhereamiCommand;

class CustomerLedgerController extends Controller
{

    public function customerInvoiceLedger($customerId)
    {
        $customer = Customer::with([
            'ledger',
            'ledgerTransactions.sale.invoice',
            'ledgerTransactions.payment',
            'sales' => function ($query) {
                $query->orderBy('sale_date', 'desc')->orderBy('id', 'desc');
            },
            'sales.payments',
            'sales.items.itemable',
            'sales.items.returns',
        ])->find($customerId);

        if (!$customer) {
            return response()->json([
                'success' => false,
                'message' => 'Customer not found',
                'data' => null,
                'errors' => ['customer' => 'Invalid customer ID'],
            ], 404);
        }
        $totalReceived = 0.0;
        $totalInvoicesAmount = 0.0;
        $totalReturned = 0.0;
        $ledger = $customer->sales?->map(function ($sale) use (&$totalReceived, &$totalInvoicesAmount, &$totalReturned) {
            /* ===============================
             | Financials                    
             =============================== */
            $paymentsTotal = (float) ($sale->payments?->sum('amount') ?? 0);
            $invoiceTotal = (float) $sale->grand_total;
            $balance = $invoiceTotal - $paymentsTotal;
            $totalReturned += (float) ($sale->returns?->sum('total_amount') ?? 0);
            $totalInvoicesAmount += $invoiceTotal;
            $totalReceived += $paymentsTotal;
            /* ===============================
            | Items (Polymorphic – Correct Usage)
             =============================== */
            $items = $sale->items?->map(function ($item) {
                $returnedQty = (int) ($item->returns?->sum('quantity') ?? 0);
                // ---- Resolve display name via type guards
                if ($item->isVariant()) {
                    $productName = $item->displayName();
                    $productId = $item->variant?->product_id;
                } elseif ($item->isBorrowed()) {
                    $productName = $item->displayName();
                    $productId = null;
                } elseif ($item->isCatalogue()) {
                    $productName = $item->displayName();
                    $productId = $item->catalogueLot?->article_id;
                } else {
                    $productName = 'N/A';
                    $productId = null;
                }
                return [
                    'id' => $item->id,
                    'itemable_type' => class_basename($item->itemable_type),
                    'itemable_id' => $item->itemable_id,
                    'product_id' => $productId,
                    'product' => $productName,
                    'ordered_quantity' => (int) $item->quantity,
                    'unit_price' => (float) $item->unit_price,
                    'total_amount' => (float) $item->total_price,
                    'has_returns' => $returnedQty > 0,
                    'returned_quantity' => $returnedQty,
                ];
            }) ?? collect();

            /* ===============================
             | Returns Summary
             =============================== */
            $returnsSummary = $sale->items
                    ?->filter(fn($item) => $item->returns?->isNotEmpty())
                ->map(function ($item) {
                    $productName = $item->displayName() ?? 'N/A';
                    return [
                        'itemable_type' => class_basename($item->itemable_type),
                        'itemable_id' => $item->itemable_id,
                        'product' => $productName,
                        'returned_quantity' => (int) $item->returns->sum('quantity'),
                        'amount' => (float) $item->returns?->sum('unit_price'),
                    ];
                })
                ->values()
                ->all() ?? [];

            return [
                'invoice_date' => $sale->sale_date ? Carbon::parse($sale->sale_date)->format('Y-m-d') : null,
                'invoice_number' => $sale->invoice?->invoice_number,
                'total_amount' => $invoiceTotal,
                'received_payment' => $paymentsTotal,
                'balance' => $balance,
                'sale_status' => $sale->status,
                'payment_method' => $sale->payment_method,
                'items' => $items,
                'returns_summary' => $returnsSummary,
            ];
        }) ?? collect();
        
        $payments = $customer->ledgerTransactions?->sortByDesc('id')->values()->map(function ($transaction) {
            return [
                'id' => $transaction->id,
                'date' => $transaction->created_at?->format('Y-m-d H:i:s'),
                'type' => $transaction->type,
                'amount' => (float) $transaction->amount,
                'balance_after' => (float) $transaction->balance_after,
                // 'payment_method' => $transaction->payment?->payment_method,
                // 'payment_date' => $transaction->payment?->payment_date?->format('Y-m-d'),
            ];
        }) ?? collect();

        $ledgerTransactions = $customer->ledgerTransactions?->sortByDesc('id')->values()->map(function ($transaction) {
            return [
                'date' => $transaction->created_at?->format('Y-m-d H:i:s'),
                'description' => $transaction->remarks ?? '',
                'refnumber_or_id' => $transaction->sale?->invoice?->invoice_number 
                    ?? ($transaction->sale_payment_id ? (string) $transaction->sale_payment_id : (string) $transaction->id),
                'debit' => $transaction->type === 'debit' ? (float) $transaction->amount : 0.0,
                'credit' => $transaction->type === 'credit' ? (float) $transaction->amount : 0.0,
                'balance' => (float) $transaction->balance_after,
            ];
        }) ?? collect();

        return response()->json([
            'success' => true,
            'message' => 'Customer invoice ledger fetched successfully',
            'data' => [
                'id' => $customer->id,
                'name' => $customer->name,
                'email' => $customer->email,
                'phone' => $customer->phone,
                'balance' => (float) ($customer->ledger?->balance ?? 0),
                'ledger' => $ledger,
                'payments' => $payments,
                'ledger_transactions' => $ledgerTransactions,
                'summary' => [
                    'total_invoices' => $ledger->count(),
                    'total_amount' => $totalInvoicesAmount - $totalReturned,
                    'total_received' => $totalReceived - $totalReturned,
                    'total_due' => $totalInvoicesAmount - $totalReceived,
                    'total_returned' => $totalReturned
                ],
            ],
            'errors' => null,
        ]);
    }
    // public function customerInvoiceLedger($customerId)
    // {
    //     $customer = Customer::with([
    //         'ledger',
    //         'sales.payments',
    //         'sales.items.variant.product',
    //         'sales.items.returns',
    //         'type', // to check customer type
    //     ])->find($customerId);

    //     if (!$customer) {
    //         return response()->json([
    //             'success' => false,
    //             'message' => 'Customer not found',
    //             'data' => null,
    //             'errors' => ['customer' => 'Invalid customer ID'],
    //         ], 404);
    //     }

    //     $totalReceived = 0;
    //     $totalInvoicesAmount = 0;
    //     $ledger = $customer->sales?->map(function ($sale) {
    //         $totalReceived = ($sale->payments?->sum('amount') - $sale->returns?->sum('total_amount'));
    //         $totalInvoicesAmount = ($sale->grand_total - $sale->returns?->sum('total_amount'));
    //         $items = $sale->items?->map(function ($item) {
    //             $returnedQty = $item->returns?->sum('quantity') ?? 0;
    //             return [
    //                 'id' => $item->id,
    //                 'product_id' => $item->variant?->product_id,
    //                 'product' => $item->variant?->product?->name,
    //                 'ordered_quantity' => $item->quantity,
    //                 'total_amount' => (float) $item->total_price,
    //                 'has_returns' => $returnedQty > 0,
    //                 'returned_quantity' => (int) $returnedQty,
    //             ];
    //         }) ?? [];

    //         $returnsSummary = $sale->items
    //                 ?->filter(fn($item) => $item->returns?->isNotEmpty())
    //             ->groupBy(fn($item) => $item->variant?->product_id)
    //             ->map(function ($items) {
    //                 return [
    //                     'product_id' => $items->first()->variant?->product_id,
    //                     'product' => $items->first()->variant?->product?->name,
    //                     'returned_quantity' => $items->sum(fn($i) => $i->returns->sum('quantity')),
    //                 ];
    //             })
    //             ->values()
    //             ->all() ?? [];

    //         return [
    //             'invoice_date' => $sale->sale_date?->format('Y-m-d'),
    //             'invoice_number' => $sale->invoice?->invoice_number,
    //             'total_amount' => (float) $totalInvoicesAmount,
    //             'received_payment' => (float) $totalReceived,
    //             'balance' => (float) ($totalInvoicesAmount - $totalReceived),
    //             'sale_status' => $sale->status,
    //             'payment_method' => $sale->payment_method,
    //             'items' => $items,
    //             'returns_summary' => $returnsSummary,
    //         ];
    //     }) ?? [];

    //     // Determine ledger balance
    //     // $balance = $customer->name === 'Walk-in'
    //     //     ? $customer->sales?->sum(fn($s) => $s->total_amount - $s->payments?->sum('amount') - $s->returns?->sum('total_amount')) ?? 0
    //     //     : (float) ($customer->ledger?->balance ?? 0);

    //     $balance = (float) ($customer->ledger?->balance ?? 0);

    //     return response()->json([
    //         'success' => true,
    //         'message' => 'Customer invoice ledger fetched successfully',
    //         'data' => [
    //             'id' => $customer->id,
    //             'name' => $customer->name,
    //             'email' => $customer->email,
    //             'phone' => $customer->phone,
    //             'balance' => $balance,
    //             'ledger' => $ledger,
    //             'summary' => [
    //                 'total_invoices' => $customer->sales?->count() ?? 0,
    //                 'total_received' => $totalReceived,
    //                 'total_due' => $totalInvoicesAmount - $totalRe,
    //             ],
    //         ],
    //         'errors' => null,
    //     ]);
    // }
}
