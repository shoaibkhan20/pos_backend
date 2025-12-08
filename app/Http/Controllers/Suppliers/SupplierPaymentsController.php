<?php

namespace App\Http\Controllers\Suppliers;

use App\Http\Controllers\Controller;
use App\Http\Services\SupplierLedgerService;
use App\Models\SupplierAccount;
use App\Models\SupplierPayment;
use Illuminate\Http\Request;

class SupplierPaymentsController extends Controller
{
    protected SupplierLedgerService $ledgerService;

    public function __construct(SupplierLedgerService $ledgerService)
    {
        $this->ledgerService = $ledgerService;
    }

    public function index(Request $request)
    {
        try {
            // Optional filter by supplier
            $supplierId = $request->query('supplier_id');

            $query = SupplierAccount::with('supplier');

            if ($supplierId) {
                $query->where('supplier_id', $supplierId);
            }

            // Get all supplier accounts
            $accounts = $query->get();

            // Map to summary
            $data = $accounts->map(function ($account) {
                // Sum of all payments for this account
                $totalPaid = $account->payments()->sum('amount');

                return [
                    'supplier_account_id' => $account->id,
                    'supplier_id' => $account->supplier->id,
                    'supplier_name' => $account->supplier->name,
                    'total_paid' => $totalPaid,
                    'current_balance' => $account->balance,
                    'last_payment_date' => $account->payments()->latest('payment_date')->value('payment_date'),
                    'last_payment_amount' => $account->payments()->latest('payment_date')->value('amount'),
                    'created_at' => $account->created_at->format('Y-m-d H:i:s'),
                ];
            });

            return response()->json([
                'success' => true,
                'message' => 'Supplier payments summary fetched successfully.',
                'data' => $data,
            ]);

        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Failed to fetch supplier payments summary.',
                'data' => null,
                'errors' => [$e->getMessage()],
            ], 500);
        }
    }

    /**
     * Add a new supplier payment
     */
    public function store(Request $request)
    {
        $validated = $request->validate([
            'supplier_id' => 'required|exists:suppliers,id',
            'payment_date' => 'required|date',
            'amount' => 'required|numeric|min:0.01',
            'payment_method' => 'required|in:cash,bank_transfer,cheque,mobile_wallet',
            'notes' => 'nullable|string',
            'receipt_image' => 'nullable|image|mimes:jpeg,png,jpg,pdf|max:2048',
        ]);

        // Handle receipt image if provided
        if ($request->hasFile('receipt_image')) {
            $path = $request->file('receipt_image')->store('supplier_receipts', 'public');
            $validated['receipt_image'] = $path;
        }

        $account = SupplierAccount::firstOrCreate(
            ['supplier_id' => $validated['supplier_id']],
            ['balance' => 0] // initial balance
        );

        // Create payment record
        $payment = SupplierPayment::create([
            'supplier_account_id' => $account->id,
            'payment_date' => $validated['payment_date'],
            'amount' => $validated['amount'],
            'payment_method' => $validated['payment_method'],
            'notes' => $validated['notes'] ?? 'upfront payment',
            'receipt_image' => $validated['receipt_image'] ?? null,
        ]);

        // Create ledger entry and update account balance
        $AccountTransactionEntry = $this->ledgerService->credit(
            $account,
            $payment->amount,
            $payment,
            'Upfront payment'
        );

        return response()->json([
            'success' => true,
            'message' => 'Payment recorded successfully',
            'data' => [
                'payment' => $payment,
                'transactionEntry' => $AccountTransactionEntry,
                'account_balance' => $account->balance,
            ],
        ]);
    }

    public function show(Request $request, $supplierId)
    {
        try {
            // Load supplier account with supplier and transactions
            $account = SupplierAccount::with([
                'supplier:id,name',
                'transactions.payment' => function ($query) {
                    $query->select('id', 'supplier_account_id', 'payment_date', 'amount', 'payment_method', 'notes', 'receipt_image');
                },
            ])->where('supplier_id', $supplierId)->firstOrFail();

            // Traverse transactions and merge payment info if exists
            $transactions = $account->transactions->map(function ($tx) {
                $data = [
                    'transaction_id' => $tx->id,
                    'type' => $tx->transaction_type,
                    'amount' => $tx->amount,
                    'balance_after' => $tx->balance_after,
                    'description' => $tx->description,
                    'created_at' => $tx->created_at->format('Y-m-d H:i:s'),
                ];

                // If this ledger transaction is linked to a payment
                if ($tx->payment) {
                    $data['payment'] = [
                        'payment_id' => $tx->payment->id,
                        'payment_date' => $tx->payment->payment_date,
                        'amount' => $tx->payment->amount,
                        'payment_method' => $tx->payment->payment_method,
                        'notes' => $tx->payment->notes,
                        'receipt_image' => $tx->payment->receipt_image
                                            ? asset('storage/'.$tx->payment->receipt_image)
                                            : null,
                    ];
                }

                return $data;
            });

            $response = [
                'supplier_account_id' => $account->id,
                'supplier_id' => $account->supplier->id,
                'supplier_name' => $account->supplier->name,
                'current_balance' => $account->balance,
                'transactions' => $transactions,
                'created_at' => $account->created_at->format('Y-m-d H:i:s'),
            ];

            return response()->json([
                'success' => true,
                'message' => 'Supplier account transactions fetched successfully.',
                'data' => $response,
            ]);

        } catch (\Illuminate\Database\Eloquent\ModelNotFoundException $e) {
            return response()->json([
                'success' => false,
                'message' => 'Supplier account not found.',
                'data' => null,
                'errors' => [$e->getMessage()],
            ], 404);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Failed to fetch supplier account transactions.',
                'data' => null,
                'errors' => [$e->getMessage()],
            ], 500);
        }
    }
}
