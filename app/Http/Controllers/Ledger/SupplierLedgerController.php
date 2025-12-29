<?php

namespace App\Http\Controllers\Ledger;

use App\Http\Controllers\Controller;
use App\Models\Supplier;
use App\Models\SupplierAccount;
use Illuminate\Http\Request;

class SupplierLedgerController extends Controller
{
    const TYPE_DEBIT = 'debit';
    const TYPE_CREDIT = 'credit';
    public function supplierPaymentsLedger(Supplier $supplier)
    {
        $account = SupplierAccount::where('supplier_id', $supplier->id)->firstOrFail();
        // Eager-load purchase to avoid N+1
        $transactions = $account->transactions()
            ->with(['purchase'])
            ->orderBy('created_at')
            ->orderBy('id')
            ->get();
        $ledger = $transactions->map(function ($t) {
            $type = strtolower(trim($t->type));
            $isDebit = $type === 'debit';
            $isCredit = $type === 'credit';
            return [
                /* =========================
                 | Dates
                 |========================= */
                'transaction_date' => $t->created_at->format('m-d-Y'),
                /* =========================
                 | Description
                 |========================= */
                'description' => $t->remarks ?? ucfirst($type),
                /* =========================
                 | Amounts
                 |========================= */
                'debit' => $isDebit ? (float) $t->amount : 0.0,
                'credit' => $isCredit ? (float) $t->amount : 0.0,
                'balance' => (float) $t->balance_after,
                /* =========================
                 | Purchase Context (Optional)
                 |========================= */
                'purchase' => $t->purchase ? [
                    'id' => $t->purchase->id,
                    'invoice_no' => $t->purchase->invoice_no,
                    'invoice_date' => optional($t->purchase->invoice_date)->format('Y-m-d'),
                ] : null,
            ];
        });
        return response()->json([
            'success' => true,
            'data' => [
                'supplier' => [
                    'id' => $supplier->id,
                    'name' => $supplier->name,
                    'phone' => $supplier->phone,
                    'address' => $supplier->address,
                ],
                'ledger' => $ledger,
                'summary' => [
                    'total_debit' => $transactions
                        ->filter(fn($t) => strtolower($t->type) === 'debit')
                        ->sum('amount'),

                    'total_credit' => $transactions
                        ->filter(fn($t) => strtolower($t->type) === 'credit')
                        ->sum('amount'),

                    'closing_balance' => (float) $account->balance,
                ],
            ],
            'errors' => null,
        ]);
    }

    // public function supplierInvoiceLedger($supplierId)
    // {
    //     // Check if supplier exists
    //     $supplier = Supplier::with([
    //         'account',
    //         'purchases.payments',
    //         'purchases.products.product',
    //         'purchases.products.returns'
    //     ])->find($supplierId);

    //     if (!$supplier) {
    //         return response()->json([
    //             'success' => false,
    //             'message' => 'Supplier not found',
    //             'data' => null,
    //             'errors' => ['supplier' => 'Invalid supplier ID'],
    //         ], 404);
    //     }

    //     // Map purchases to ledger format
    //     $ledger = $supplier->purchases?->map(function ($purchase) {
    //         $totalReceived = $purchase->payments?->filter(fn($t) => strtolower($t->type) === 'credit')->sum('amount') ?? 0;

    //         return [
    //             'invoice_date' => $purchase->invoice_date?->format('Y-m-d') ?? null,
    //             'invoice_number' => $purchase->invoice_no ?? null,
    //             'total_amount' => isset($purchase->total_amount) ? (float) $purchase->total_amount : null,
    //             'received_payment' => (float) $totalReceived,
    //             'balance' => isset($purchase->due_amount) ? (float) $purchase->due_amount : null,
    //             'purchase_status' => $purchase->status ?? null,
    //             'payment_status' => $purchase->payment_status ?? null,
    //             'products' => $purchase->products?->map(fn($item) => [
    //                 'id' => $item->id ?? null,
    //                 'product_id' => $item->product_id ?? null,
    //                 'product' => $item->product?->name ?? null,
    //             ]) ?? [],
    //             'returns'=> !empty($purchase->products->returns) ? $purchase->products
    //         ];
    //     }) ?? [];
    //     $data = [
    //         'id' => $supplier->id ,
    //         'name' => $supplier->name ,
    //         'email' => $supplier->email ?? null,
    //         'phone' => $supplier->phone ?? null,
    //         'balance' => isset($supplier->account->balance) ? (float) $supplier->account->balance : 0,
    //         'ledger' => $ledger,
    //         'summary' => [
    //             'total_invoices' => $supplier->purchases?->count() ?? 0,
    //             'total_received' => $supplier->purchases?->sum(fn($p) => $p->payments?->where('type', 'credit')->sum('amount') ?? 0) ?? 0,
    //             'total_due' => $supplier->purchases?->sum(fn($p) => $p->due_amount ?? 0) ?? 0,
    //         ],
    //     ];
    //     return response()->json([
    //         'success' => true,
    //         'message' => 'Supplier invoice ledger fetched successfully',
    //         'data' => $data,
    //         'errors' => null,
    //     ]);
    // }

    public function supplierInvoiceLedger($supplierId)
    {
        $supplier = Supplier::with([
            'account',
            'purchases.payments',
            'purchases.products.product',
            'purchases.products.returns',
        ])->find($supplierId);

        if (!$supplier) {
            return response()->json([
                'success' => false,
                'message' => 'Supplier not found',
                'data' => null,
                'errors' => ['supplier' => 'Invalid supplier ID'],
            ], 404);
        }

        $ledger = $supplier->purchases?->map(function ($purchase) {

            $totalReceived = $purchase->payments
                    ?->where('type', 'credit')
                ->sum('amount') ?? 0;

            // -----------------------------
            // 🔹 Existing products mapping (UNCHANGED)
            // -----------------------------
            $products = $purchase->products?->map(function ($item) {

                $returnedQty = $item->returns?->sum('quantity') ?? 0;

                return [
                    // 'purchase_item_id' => $item->id ?? null,
                    'id' => $item->id ?? null,
                    'product_id' => $item->product_id ?? null,
                    'product' => $item->product?->name ?? null,
                    'ordered_quantity' => $item->quantity,
                    'received_quantity' => (int) $item->totalReceivedQuantity() ?? 0,
                    'has_returns' => $returnedQty > 0,
                    'returned_quantity' => (int) $returnedQty,
                ];
            }) ?? [];

            // -----------------------------
            // ➕ NEW: Returns Summary (AGGREGATED, NON-BREAKING)
            // -----------------------------
            $returnsSummary = $purchase->products
                    ?->filter(fn($item) => $item->returns?->isNotEmpty())
                ->groupBy('product_id')
                ->map(function ($items) {
                    return [
                        'product_id' => $items->first()->product_id ?? null,
                        'product' => $items->first()->product?->name ?? null,
                        'returned_quantity' => $items->sum(
                            fn($item) => $item->returns->sum('quantity')
                        ),
                    ];
                })
                ->values()
                ->all() ?? [];
            return [
                'purchase_id' => $purchase->id,
                'invoice_date' => $purchase->invoice_date?->format('Y-m-d'),
                'invoice_number' => $purchase->invoice_no,
                'total_amount' => (float) ($purchase->total_amount ?? 0),
                'received_payment' => (float) $totalReceived,
                'balance' => (float) ($purchase->due_amount ?? 0),
                'purchase_status' => $purchase->status,
                'payment_status' => $purchase->payment_status,
                // existing data
                'products' => $products,
                // new additive insight
                'returns_summary' => $returnsSummary,
            ];
        }) ?? [];

        return response()->json([
            'success' => true,
            'message' => 'Supplier invoice ledger fetched successfully',
            'data' => [
                'id' => $supplier->id,
                'name' => $supplier->name,
                'email' => $supplier->email,
                'phone' => $supplier->phone,
                'balance' => (float) ($supplier->account->balance ?? 0),
                'ledger' => $ledger,
                'summary' => [
                    'total_invoices' => $supplier->purchases?->count() ?? 0,
                    'total_received' => $supplier->purchases?->sum(
                        fn($p) => $p->payments?->where('type', 'credit')->sum('amount') ?? 0
                    ) ?? 0,
                    'total_due' => $supplier->purchases?->sum('due_amount') ?? 0,
                ],
            ],
            'errors' => null,
        ]);
    }

}
