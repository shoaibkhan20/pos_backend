<?php

namespace App\Http\Services;

use App\Models\Purchase;
use App\Models\SupplierAccount;
use Illuminate\Support\Facades\DB;

class SupplierPaymentAllocationService
{
    public function allocate(SupplierAccount $account): void
    {
        DB::transaction(function () use ($account) {
            // Liability left (positive means unpaid)
            $remainingLiability = max($account->balance, 0);
            $purchases = Purchase::where('supplier_id', $account->supplier_id)
                ->whereIn('payment_status', ['due', 'partial'])
                ->orderBy('invoice_date')
                ->lockForUpdate()
                ->get();
            foreach ($purchases as $purchase) {
                if ($remainingLiability <= 0) {
                    // Everything beyond this is fully paid
                    $purchase->update([
                        'due_amount' => 0,
                        'payment_status' => 'paid',
                    ]);
                    continue;
                }
                if ($remainingLiability >= $purchase->total_amount) {
                    // Still unpaid
                    $purchase->update([
                        'due_amount' => $purchase->total_amount,
                        'payment_status' => 'due',
                    ]);
                    $remainingLiability -= $purchase->total_amount;
                } else {
                    // Partial
                    $purchase->update([
                        'due_amount' => $remainingLiability,
                        'payment_status' => 'partial',
                    ]);
                    $remainingLiability = 0;
                }
            }
        });

    }
}
