<?php

namespace App\Http\Services;
use App\Http\Services\SupplierPaymentAllocationService;
use App\Models\ProductBatch;
use App\Models\Purchase;
use App\Models\SupplierAccount;
use App\Models\SupplierAccountTransaction;
use App\Models\SupplierPayment;
use Illuminate\Support\Facades\DB;
use Exception;

class SupplierLedgerService
{
    protected SupplierPaymentAllocationService $paymentAllocationService;
    public function __construct(SupplierPaymentAllocationService $paymentAllocationService)
    {
        $this->paymentAllocationService = $paymentAllocationService;
    }
    /**
     * Record a DEBIT (increase payable, e.g. purchase)
     * Supports linking purchase_id + supplier_payment_id (if needed)
     */
    public function debit(
        SupplierAccount $account,
        float $amount,
        ?int $purchaseId = null,
        ?int $supplierPaymentId = null,
        ?string $remarks = null
    ): SupplierAccountTransaction {
        return DB::transaction(function () use ($account, $amount, $purchaseId, $supplierPaymentId, $remarks) {
            if ($amount <= 0) {
                throw new Exception("Amount must be greater than zero.");
            }
            // Increase balance (you owe supplier more)
            $newBalance = $account->balance + $amount;
            $account->balance = $newBalance;
            $account->save();

            // Create transaction
            return SupplierAccountTransaction::create([
                'supplier_account_id' => $account->id,
                'purchase_id' => $purchaseId,
                'supplier_payment_id' => $supplierPaymentId,
                'type' => 'debit',
                'amount' => $amount,
                'balance_after' => $newBalance,
                'remarks' => $remarks,
            ]);
        });
    }
    /**
     * Record a CREDIT (payment to supplier)
     * ***Do not modify — already aligned with your new structure***
     */
    public function credit(
        SupplierAccount $account,
        float $amount,
        ?SupplierPayment $payment = null,
        ?string $remarks = null,
        ?int $purchaseId = null,
    ): SupplierAccountTransaction {
        return DB::transaction(function () use ($account, $amount, $purchaseId, $payment, $remarks) {
            if ($amount <= 0) {
                throw new Exception("Amount must be greater than zero.");
            }
            // Reduce liability (you paid supplier)
            $newBalance = $account->balance - $amount;
            $account->balance = $newBalance;
            $account->save();
            $transaction = SupplierAccountTransaction::create([
                'supplier_account_id' => $account->id,
                'supplier_payment_id' => $payment?->id, // null-safe now
                'purchase_id' => $purchaseId,
                'type' => 'credit',
                'amount' => $amount,
                'balance_after' => $newBalance,
                'remarks' => $remarks,
            ]);
            $this->paymentAllocationService->allocate($account, $payment);
            return $transaction;
        });
    }



    /**
     * Record a RETURN (reduces payable)
     */
    public function return(
        SupplierAccount $account,
        float $amount,
        ?int $purchaseId = null,
        ?string $remarks = null
    ): SupplierAccountTransaction {
        return DB::transaction(function () use ($account, $amount, $purchaseId, $remarks) {
            if ($amount <= 0) {
                throw new Exception("Amount must be greater than zero.");
            }
            // Return reduces payable
            $newBalance = $account->balance - $amount;
            $account->balance = $newBalance;
            $account->save();

            return SupplierAccountTransaction::create([
                'supplier_account_id' => $account->id,
                'purchase_id' => $purchaseId,
                'supplier_payment_id' => null,
                'type' => 'return',
                'amount' => $amount,
                'balance_after' => $newBalance,
                'remarks' => $remarks,
            ]);
        });
    }


    /**
     * Manual adjustment (+ or -)
     */
    public function adjust(
        SupplierAccount $account,
        float $amount,
        string $remarks,
        ?int $purchaseId = null,
        ?int $supplierPaymentId = null
    ): SupplierAccountTransaction {
        return DB::transaction(function () use ($account, $amount, $remarks, $purchaseId, $supplierPaymentId) {

            if ($amount == 0) {
                throw new Exception("Adjustment amount cannot be zero.");
            }

            $newBalance = $account->balance + $amount;
            $account->balance = $newBalance;
            $account->save();

            return SupplierAccountTransaction::create([
                'supplier_account_id' => $account->id,
                'purchase_id' => $purchaseId,
                'supplier_payment_id' => $supplierPaymentId,
                'type' => 'adjustment',
                'amount' => $amount,
                'balance_after' => $newBalance,
                'remarks' => $remarks,
            ]);
        });
    }


    /**
     * Retrieve transactions with filters
     */
    public function getTransactions(
        SupplierAccount $account,
        array $filters = []
    ) {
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
