<?php

namespace App\Http\Controllers\Suppliers;

use App\Http\Controllers\Controller;
use App\Models\Supplier;
use App\Models\SupplierAccount;
use Illuminate\Http\Request;

class SupplierLedgerController extends Controller
{
    const TYPE_DEBIT  = 'debit';
    const TYPE_CREDIT = 'credit';
    public function supplierLedger(Supplier $supplier)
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



}
