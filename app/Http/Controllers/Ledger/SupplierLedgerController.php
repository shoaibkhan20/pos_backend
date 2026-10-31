<?php

namespace App\Http\Controllers\Ledger;

use App\Http\Controllers\Controller;
use App\Models\PurchaseItem;
use App\Models\Supplier;
use App\Models\SupplierAccount;
use App\Models\SupplierAccountTransaction;
use Illuminate\Http\Request;

class SupplierLedgerController extends Controller
{
    const TYPE_DEBIT = 'debit';
    const TYPE_CREDIT = 'credit';
    public function supplierPaymentsLedger(Supplier $supplier)
    {
        $account = SupplierAccount::where('supplier_id', $supplier->id)->firstOrFail();
        // Eager-load purchase to avoid N+1
        // Strictly filter out internal payment_allocation records to avoid cluttering the statement
        $transactions = $account->transactions()
            ->with(['purchase'])
            ->orderBy('created_at')
            ->orderBy('id')
            ->tap(fn ($query) => $this->applySearch($query))->paginate($this->pageSize());
        $ledger = $transactions->getCollection()->map(function ($t) {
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
                'pagination' => $this->pagination($transactions),
                'summary' => [
                    'total_debit' => (float) $account->transactions()->whereRaw('LOWER(type) = ?', ['debit'])->sum('amount'),

                    'total_credit' => (float) $account->transactions()->whereRaw('LOWER(type) = ?', ['credit'])->sum('amount'),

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
    //     $ledger = $purchasesPaginator->getCollection()->map(function ($purchase) {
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
    //             'total_invoices' => $purchasesPaginator->total(),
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
        $supplier = Supplier::with('account')->find($supplierId);

        if (!$supplier) {
            return response()->json([
                'success' => false,
                'message' => 'Supplier not found',
                'data' => null,
                'errors' => ['supplier' => 'Invalid supplier ID'],
            ], 404);
        }

        $purchasesPaginator = $supplier->purchases()->with([
            'payments',
            'products' => fn ($q) => $q->withSum('receivings', 'received_quantity'),
            'products.itemable' => fn ($morph) => $morph->morphWith($this->itemNameRelations()),
            'products.returns',
        ])->orderByDesc('id')->tap(fn ($query) => $this->applySearch($query))->paginate($this->pageSize());
        $paymentsQuery = SupplierAccountTransaction::query()
            ->where('supplier_account_id', $supplier->account?->id)
            ->whereRaw('LOWER(type) = ?', [SupplierAccountTransaction::TYPE_CREDIT]);
        $paymentsTotal = (float) (clone $paymentsQuery)->sum('amount');
        $paymentsCount = (clone $paymentsQuery)->count();
        $paymentsPaginator = $paymentsQuery->with('payment')->orderBy('created_at')->orderBy('id')
            ->tap(fn ($query) => $this->applySearch($query))->paginate($this->pageSize(), ['*'], 'payments_page');

        $ledger = $purchasesPaginator->getCollection()->map(function ($purchase) {

            $totalReceived = $purchase->payments
                    ?->where('type', 'debit') // Must use this explicitly to fetch the allocations
                ->sum('amount') ?? 0;

            /* -----------------------------
             | Products (SAME RESPONSE SHAPE)
             ----------------------------- */
            $products = $purchase->products?->map(function (PurchaseItem $item) {

                $returnedQty = (int) $item->returns->sum('quantity');

                // 🔹 Virtual product_id (for backward compatibility only)
                $productId =
                    $item->isVariant()
                    ? $item->productVariation?->product?->id
                    : ($item->isProduct()
                        ? $item->product?->id
                        : ($item->isCatalogueLot()
                            ? $item->catalogueLot?->article?->product?->id
                            : null
                        )
                    );

                return [
                    'id' => $item->id,
                    'product_id' => $productId,
                    'product' => $item->displayName(), // ✅ single source of truth
                    'ordered_quantity' => $item->quantity,
                    'received_quantity' => (int) ($item->receivings_sum_received_quantity ?? 0),
                    'has_returns' => $returnedQty > 0,
                    'returned_quantity' => $returnedQty,
                ];
            }) ?? [];

            /* -----------------------------
             | Returns Summary (SAME SHAPE)
             ----------------------------- */
            $returnsSummary = $purchase->products
                    ?->filter(fn(PurchaseItem $item) => $item->returns->isNotEmpty())
                ->groupBy(function (PurchaseItem $item) {

                    if ($item->isVariant()) {
                        return 'product-' . $item->productVariation?->product?->id;
                    }

                    if ($item->isProduct()) {
                        return 'product-' . $item->product?->id;
                    }

                    if ($item->isCatalogueLot()) {
                        return 'product-' . $item->catalogueLot?->article?->product?->id;
                    }

                    return 'unknown';
                })
                ->map(function ($items) {

                    /** @var PurchaseItem $first */
                    $first = $items->first();

                    $productId =
                        $first->isVariant()
                        ? $first->productVariation?->product?->id
                        : ($first->isProduct()
                            ? $first->product?->id
                            : ($first->isCatalogueLot()
                                ? $first->catalogueLot?->article?->product?->id
                                : null
                            )
                        );

                    return [
                        'product_id' => $productId,
                        'product' => $first->displayName(), // ✅ reused cleanly
                        'returned_quantity' => $items->sum(
                            fn(PurchaseItem $item) => $item->returns->sum('quantity')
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
                'products' => $products,
                'returns_summary' => $returnsSummary,
            ];
        }) ?? [];

        // ─── Payments: credit-type SupplierAccountTransactions ───────────────
        $paymentTransactions = $paymentsPaginator->getCollection();

        $payments = $paymentTransactions->map(fn($t) => [
            'id'   => $t->id,
            'date'     => optional($t->payment?->payment_date
                                    ? \Carbon\Carbon::parse($t->payment->payment_date)
                                    : $t->created_at)->format('Y-m-d'),
            'type'             => $t->type,
            'amount'           => (float) $t->amount,
            'balance_after'    => (float) $t->balance_after,
            'notes'            => $t->payment?->notes ?? $t->remarks ?? null,
        ])->values();

        return response()->json([
            'success' => true,
            'message' => 'Supplier invoice ledger fetched successfully',
            'data' => [
                'id'      => $supplier->id,
                'name'    => $supplier->name,
                'email'   => $supplier->email,
                'phone'   => $supplier->phone,
                'balance' => (float) ($supplier->account?->balance ?? 0),
                'ledger'  => $ledger,
                'pagination' => $this->pagination($purchasesPaginator),
                'payments_pagination' => $this->pagination($paymentsPaginator),
                'payments' => $payments,
                'summary' => [
                    'total_invoices'  => $supplier->purchases()->count(),
                    'total_received'  => $paymentsTotal,
                    'total_due'       => (float) $supplier->purchases()->sum('due_amount'),
                    'payments_count'  => $paymentsCount,
                ],
            ],
            'errors' => null,
        ]);
    }



}
