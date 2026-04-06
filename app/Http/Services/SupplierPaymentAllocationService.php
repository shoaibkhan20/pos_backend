<?php

namespace App\Http\Services;

use App\Models\Purchase;
use App\Models\SupplierAccount;
use App\Models\SupplierAccountTransaction;
use App\Models\SupplierPayment;
use Illuminate\Support\Facades\DB;

class SupplierPaymentAllocationService
{
    /**
     * Allocate a supplier payment to outstanding purchases using FIFO (oldest invoice first).
     *
     * NOTE: We intentionally do NOT call SupplierLedgerService::debit() here even though
     * we create 'debit' type records. That method also updates account->balance, which was
     * already correctly adjusted by credit() before allocate() was called. Calling debit()
     * again would double-count and corrupt the balance. Instead we insert the transaction
     * record directly — same format, no balance side-effect.
     */
    public function allocate(SupplierAccount $account, ?SupplierPayment $payment = null): void
    {
        DB::transaction(function () use ($account, $payment) {

            // Remaining liability (positive = still owed across all purchases)
            $remainingLiability = max($account->balance, 0);

            $purchases = Purchase::where('supplier_id', $account->supplier_id)
                ->whereIn('payment_status', ['due', 'partial'])
                ->orderBy('invoice_date')
                ->orderBy('id')           // tiebreak: same-day → oldest by insertion
                ->lockForUpdate()
                ->get();

            foreach ($purchases as $purchase) {
                
                $oldDue = (float) $purchase->due_amount;
                $newDue = 0;

                if ($remainingLiability <= 0) {
                    // No more liability — this purchase is now fully covered
                    $newDue = 0;
                    $paymentStatus = 'paid';
                } elseif ($remainingLiability >= $purchase->total_amount) {
                    // Full invoice still outstanding
                    $newDue = $purchase->total_amount;
                    $remainingLiability -= $purchase->total_amount;
                    $paymentStatus = 'due';
                } else {
                    // Partial coverage
                    $newDue = $remainingLiability;
                    $paymentStatus = 'partial';
                    $remainingLiability = 0;
                }

                $amountCoveredThisTime = round($oldDue - $newDue, 2);

                $purchase->update([
                    'due_amount'     => $newDue,
                    'payment_status' => $paymentStatus,
                ]);

                // Create transaction ONLY IF some amount was actually covered on this run
                if ($amountCoveredThisTime > 0) {
                    SupplierAccountTransaction::create([
                        'supplier_account_id' => $account->id,
                        'supplier_payment_id' => $payment?->id,
                        'purchase_id'         => $purchase->id,
                        'type'                => 'debit', // MUST BE adjustment to avoid double-counting debits
                        'amount'              => $amountCoveredThisTime,
                        'balance_after'       => $account->balance + $amountCoveredThisTime,
                        'remarks'             => 'payment_allocation',
                    ]);
                }
            }
        });
    }
}
