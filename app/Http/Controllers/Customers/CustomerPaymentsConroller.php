<?php

namespace App\Http\Controllers\Customers;

use App\Http\Controllers\Controller;
use App\Models\Customer;
use App\Models\CustomerLedger;
use App\Models\CustomerLedgerTransaction;
use App\Models\Sale;
use App\Models\SalePayment;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class CustomerPaymentsConroller extends Controller
{
    public function payAllDues(Request $request, $customerId)
    {
        $request->validate([
            'amount' => 'required|numeric|min:0.01',
            'payment_method' => 'required|string',
            'payment_option_id' => 'nullable|exists:payment_options,id'
        ]);

        return DB::transaction(function () use ($request, $customerId) {
            $customer = Customer::lockForUpdate()->findOrFail($customerId);
            $paymentAmount = $request->amount;
            /*
            |--------------------------------------------------------------------------
            | 1️⃣ LEDGER FIRST (Single Clean Payment Record)
            |--------------------------------------------------------------------------
            */

            $ledger = CustomerLedger::firstOrCreate([
                'customer_id' => $customer->id
            ]);
            $ledger->balance -= $paymentAmount; // customer paid
            $ledger->save();
            $ledgerTransaction = CustomerLedgerTransaction::create([
                'customer_id' => $customer->id,
                'type' => 'credit',
                'amount' => $paymentAmount,
                'balance_after' => $ledger->balance,
            ]);
            /*
            |--------------------------------------------------------------------------
            | 2️⃣ Allocate Across Sales (FIFO)
            |--------------------------------------------------------------------------
            */
            $remainingAmount = $paymentAmount;
            $totalAllocated = 0;
            $sales = Sale::where('customer_id', $customer->id)
                ->whereIn('status', ['unpaid', 'partial'])
                ->orderBy('sale_date', 'desc')
                ->with('payments')
                ->get()
                ->each(function ($sale) {
                    $sale->lockForUpdate();
                });
            foreach ($sales as $sale) {
                if ($remainingAmount <= 0) {
                    break;
                }
                $alreadyPaid = (float) $sale->payments->sum('amount');
                $due = $sale->grand_total - $alreadyPaid;
                if ($due <= 0) {
                    continue;
                }
                $payAmount = min($due, $remainingAmount);
                // Create allocation payment record
                SalePayment::create([
                    'sale_id' => $sale->id,
                    'payment_method' => $request->payment_method, 
                    'payment_option_id' => $request->payment_option_id ?? 'null',
                    'amount' => $payAmount,
                    'received_by' => auth()->id(),
                    'payment_date' => now(),
                ]);
                $remainingAmount -= $payAmount;
                $totalAllocated += $payAmount;
                $newPaid = $alreadyPaid + $payAmount;
                $sale->update([
                    'status' => $newPaid >= $sale->grand_total ? 'paid' : 'partial',
                    'payment_method' => 'multiple'
                ]);
            }
            /*
            |--------------------------------------------------------------------------
            | 3️⃣ Optional: Handle Advance
            |--------------------------------------------------------------------------
            */
            // If remainingAmount > 0 → this is customer advance
            // Ledger already reduced full payment,
            // so advance is naturally reflected in negative balance.
            return response()->json([
                'message' => 'Payment recorded and allocated successfully',
                'ledger_transaction_id' => $ledgerTransaction->id,
                'total_allocated' => $totalAllocated,
                'advance_amount' => $remainingAmount
            ]);
        });
    }
}
