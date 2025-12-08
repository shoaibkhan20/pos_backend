<?php


namespace App\Http\Services;

use App\Models\ProductBatch;
use App\Models\SupplierAccount;
use App\Models\SupplierAccountTransaction;
use App\Models\SupplierPayment;
use Illuminate\Support\Facades\DB;
use Exception;

class SupplierLedgerService
{
    /**
     * Record a debit (increase payable, e.g., purchase)
     */
    public function debit(
        SupplierAccount $account,
        float $amount,
        ?ProductBatch $batch = null,
        ?string $remarks = null
    ): SupplierAccountTransaction
    {
        return DB::transaction(function () use ($account, $amount, $batch, $remarks) {

            if ($amount <= 0) {
                throw new Exception("Amount must be greater than zero.");
            }

            $newBalance = $account->balance + $amount;
            $account->balance = $newBalance;
            $account->save();

            return SupplierAccountTransaction::create([
                'supplier_account_id' => $account->id,
                'product_batch_id' => $batch?->id,
                'type' => 'debit',
                'amount' => $amount,
                'balance_after' => $newBalance,
                'remarks' => $remarks,
            ]);
        });
    }

    /**
     * Record a credit (payment to supplier)
     */
    public function credit(
        SupplierAccount $account,
        float $amount,
        SupplierPayment $payment,
        ?string $remarks = null
    ): SupplierAccountTransaction
    {
        return DB::transaction(function () use ($account, $amount, $payment, $remarks) {

            if ($amount <= 0) {
                throw new Exception("Amount must be greater than zero.");
            }

            $newBalance = $account->balance - $amount;
            $account->balance = $newBalance;
            $account->save();

            return SupplierAccountTransaction::create([
                'supplier_account_id' => $account->id,
                'supplier_payment_id' => $payment->id,
                'type' => 'credit',
                'amount' => $amount,
                'balance_after' => $newBalance,
                'remarks' => $remarks,
                'payment_date' => $payment->payment_date,
                'payment_method' => $payment->payment_method,
                'instrument_no' => $payment->instrument_no ?? null,
                'instrument_date' => $payment->instrument_date ?? null,
            ]);
        });
    }

    /**
     * Record a return (purchase return reduces payable)
     */
    public function return(
        SupplierAccount $account,
        float $amount,
        ?ProductBatch $batch = null,
        ?string $remarks = null
    ): SupplierAccountTransaction
    {
        return DB::transaction(function () use ($account, $amount, $batch, $remarks) {

            if ($amount <= 0) {
                throw new Exception("Amount must be greater than zero.");
            }

            $newBalance = $account->balance - $amount;
            $account->balance = $newBalance;
            $account->save();

            return SupplierAccountTransaction::create([
                'supplier_account_id' => $account->id,
                'product_batch_id' => $batch?->id,
                'type' => 'return',
                'amount' => $amount,
                'balance_after' => $newBalance,
                'remarks' => $remarks,
            ]);
        });
    }

    /**
     * Manual adjustment (positive or negative)
     */
    public function adjust(
        SupplierAccount $account,
        float $amount,
        string $remarks
    ): SupplierAccountTransaction
    {
        return DB::transaction(function () use ($account, $amount, $remarks) {

            if ($amount == 0) {
                throw new Exception("Adjustment amount cannot be zero.");
            }

            $newBalance = $account->balance + $amount;
            $account->balance = $newBalance;
            $account->save();

            return SupplierAccountTransaction::create([
                'supplier_account_id' => $account->id,
                'type' => 'adjustment',
                'amount' => $amount,
                'balance_after' => $newBalance,
                'remarks' => $remarks,
            ]);
        });
    }

    /**
     * Retrieve supplier account transactions with optional filters
     */
    public function getTransactions(
        SupplierAccount $account,
        array $filters = []
    )
    {
        $query = $account->transactions()->latest();

        if (!empty($filters['type'])) {
            $query->where('type', $filters['type']);
        }

        if (!empty($filters['from_date'])) {
            $query->whereDate('created_at', '>=', $filters['from_date']);
        }

        if (!empty($filters['to_date'])) {
            $query->whereDate('created_at', '<=', $filters['to_date']);
        }

        return $query->get();
    }
}
