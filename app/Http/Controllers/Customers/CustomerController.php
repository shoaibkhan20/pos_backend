<?php

namespace App\Http\Controllers\Customers;
use App\Http\Controllers\Controller;
use App\Models\Customer;
use App\Models\CustomerLedger;
use App\Models\CustomerLedgerTransaction;
use App\Models\CustomerType;
use Illuminate\Http\Request;

class CustomerController extends Controller
{
    /**
     * Display all customers with their type.
     */
    public function index()
    {
        $paginator = Customer::with('type', 'ledger')->orderBy('id')->tap(fn ($query) => $this->applySearch($query))->paginate($this->pageSize());
        $customers = $paginator->getCollection()->map(function ($customer) {
            return [
                'id' => $customer->id,
                'name' => $customer->name,
                'phone' => $customer->phone,
                'email' => $customer->email ?? null,
                'address' => $customer->address ?? "--",
                'ntn' => $customer->ntn ?? "--",
                'type' => $customer->type ? $customer->type->name : null,
                'created_at' => $customer->created_at,
                'ledger' => $customer->ledger ?? null,
            ];
        });

        return response()->json([
            'success' => true,
            'message' => 'Customers fetched successfully',
            'data' => $customers,
            'pagination' => $this->pagination($paginator),
            'error' => null,
        ]);
    }

    /**
     * Store a newly created customer.
     * Accepts "type_name" instead of "customer_type_id"
     */
    public function store(Request $request)
    {
        $request->validate([
            'type_name' => 'required|string|exists:customer_types,name',
            'name' => 'required|string|max:255',
            'phone' => 'required|string|max:20|unique:customers,phone',
            'email' => 'nullable|email|unique:customers,email',
            'address' => 'nullable|string',
            'ntn' => 'nullable|string|max:30',
        ]);

        // 🔹 Fetch customer_type_id by name
        $type = CustomerType::where('name', $request->type_name)->first();

        if (! $type) {
            return response()->json([
                'success' => false,
                'message' => 'Invalid customer type',
                'data' => null,
                'error' => ['type_name' => ['Customer type not found.']],
            ], 422);
        }

        // 🔹 Create customer using the resolved type ID
        $customer = Customer::create([
            'customer_type_id' => $type->id,
            'name' => $request->name,
            'phone' => $request->phone,
            'email' => $request->email,
            'address' => $request->address,
            'ntn' => $request->ntn,
        ]);

        // Create ledger automatically
        $this->createLedger($customer);

        return response()->json([
            'success' => true,
            'message' => 'Customer created successfully',
            'data' => $customer->load('type'),
            'error' => null,
        ], 201);
    }

    protected function createLedger(Customer $customer)
    {
        // Check if ledger already exists (safety)
        if (! CustomerLedger::where('customer_id', $customer->id)->exists()) {
            CustomerLedger::create([
                'customer_id' => $customer->id,
                'balance' => 0, // new customer starts with 0 balance
            ]);
        }
    }

    /**
     * Display a specific customer.
     */
    public function show($id)
    {
        $customer = Customer::with('type:id,name') // only select id & name from type
            ->find($id, ['id', 'customer_type_id', 'name', 'phone', 'email', 'address', 'ntn']); // select only needed fields

        if (! $customer) {
            return response()->json([
                'success' => false,
                'message' => 'Customer not found',
                'data' => null,
                'error' => [],
            ], 404);
        }

        // Transform response to include only type name
        $formattedCustomer = [
            'id' => $customer->id,
            'name' => $customer->name,
            'phone' => $customer->phone,
            'email' => $customer->email,
            'address' => $customer->address,
            'ntn' => $customer->ntn,
            'type' => $customer->type ? $customer->type->name : null, // 👈 only type name
        ];

        return response()->json([
            'success' => true,
            'message' => 'Customer fetched successfully',
            'data' => $formattedCustomer,
            'error' => null,
        ]);
    }

    /**
     * Update a customer.
     * Accepts "type_name" instead of "customer_type_id"
     */
    public function update(Request $request, $id)
    {
        $customer = Customer::find($id);

        if (! $customer) {
            return response()->json([
                'success' => false,
                'message' => 'Customer not found',
                'data' => null,
                'error' => [],
            ], 404);
        }

        $request->validate([
            'type_name' => 'sometimes|required|string|exists:customer_types,name',
            'name' => 'sometimes|required|string|max:255',
            'phone' => 'sometimes|required|string|max:20|unique:customers,phone,'.$customer->id,
            'email' => 'nullable|email|unique:customers,email,'.$customer->id,
            'address' => 'nullable|string',
            'ntn' => 'nullable|string|max:30',
        ]);

        // 🔹 If type_name provided, resolve its ID
        if ($request->filled('type_name')) {
            $type = CustomerType::where('name', $request->type_name)->first();
            if (! $type) {
                return response()->json([
                    'success' => false,
                    'message' => 'Invalid customer type',
                    'data' => null,
                    'error' => ['type_name' => ['Customer type not found.']],
                ], 422);
            }
            $customer->customer_type_id = $type->id;
        }

        // 🔹 Update remaining fields
        $customer->update($request->only(['name', 'phone', 'email', 'address', 'ntn']));

        return response()->json([
            'success' => true,
            'message' => 'Customer updated successfully',
            'data' => $customer->load('type'),
            'error' => null,
        ]);
    }

    /**
     * Remove a customer.
     */
    public function destroy($id)
    {
        $customer = Customer::find($id);

        if (! $customer) {
            return response()->json(['message' => 'Customer not found'], 404);
        }

        // 🧭 Optional placeholder for later:
        // if (Sale::where('customer_id', $id)->exists()) {
        //     return response()->json([
        //         'message' => 'Cannot delete this customer because it is linked with existing sales.'
        //     ], 400);
        // }

        $customer->delete();

        return response()->json(['message' => 'Customer deleted successfully.']);
    }

    public function getLedger(Request $request)
    {
        // Validate customer ID
        $request->validate([
            'customer' => 'required|exists:customers,id',
        ]);
        $customerId = $request->customer;
        $customer = Customer::find($customerId);
        // Fetch ledger
        $ledger = CustomerLedger::where('customer_id', $customerId)->first();

        if (! $ledger) {
            return response()->json([
                'success' => true,
                'data' => [
                    'customer_id' => $customerId,
                    'balance' => 0,
                    'transactions' => [],
                ],
            ]);
        }
        // Fetch transactions (remove unnecessary timestamps)
        $transactions = CustomerLedgerTransaction::where('customer_id', $customerId)
            ->orderBy('id', 'desc')
            ->tap(fn ($query) => $this->applySearch($query))->paginate($this->pageSize(), [
                'id',
                'sale_id',
                'type',
                'amount',
                'balance_after',
                'remarks',
                'created_at',
            ]);
        return response()->json([
            'success' => true,
            'data' => [
                'customer_id' => $customer->id,
                'customer_name' => $customer->name,
                'balance' => $ledger->balance,
                'transactions' => $transactions->items(),
                'pagination' => $this->pagination($transactions),
            ],
        ]);
    }
}
