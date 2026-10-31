<?php

namespace App\Http\Controllers\Customers;

use App\Http\Controllers\Controller;
use App\Models\Customer;
use App\Models\CustomerType;
use App\Models\ProductPrice;
use Illuminate\Http\Request;

class CustomerTypeController extends Controller
{
    /**
     * Display all customer types.
     */
    public function index()
    {
        $types = CustomerType::with('creator')->select('id', 'name', 'created_at')
            ->orderBy('id','asc')
            ->get()
            ->map(function ($type) {
                return [
                    'id' => $type->id,
                    'name' => $type->name,
                    'created_by' => optional($type->creator)->name,
                    'created_at' => $type->created_at?->format('Y-m-d H:i:s'),
                ];
            });

        return response()->json([
            'success' => true,
            'message' => 'Customer types fetched successfully.',
            'data' => $types,
            'errors' => null,
        ]);
    }

    public function dropdown()
    {
        $types = CustomerType::pluck('name');
        return response()->json([
            'success' => true,
            'message' => 'Customer types fetched successfully',
            'data' => $types,
            'error' => null,
        ]);
    }

    /**
     * Store a newly created customer type.
     */
    public function store(Request $request)
    {
        $request->validate([
            'name' => 'required|string|max:25|unique:customer_types,name',
            'description' => 'nullable|string',
            'discount_rate' => 'nullable|numeric|min:0|max:100',
        ]);
        $type = CustomerType::create($request->only('name', 'description', 'discount_rate'));
        return response()->json([
            'success' => true,
            'message' => 'Customer type created successfully',
            'data' => $type,
            'error' => null,
        ], 201);
    }

    /**
     * Display a specific customer type.
     */
    public function show($id)
    {
        $type = CustomerType::find($id);

        if (! $type) {
            return response()->json([
                'success' => false,
                'message' => 'Customer type not found',
                'data' => null,
                'error' => [],
            ], 404);
        }

        return response()->json([
            'success' => true,
            'message' => 'Customer type fetched successfully',
            'data' => $type,
            'error' => null,
        ]);
    }

    /**
     * Update a customer type.
     */
    public function update(Request $request, $id)
    {
        $type = CustomerType::find($id);

        if (! $type) {
            return response()->json([
                'success' => false,
                'message' => 'Customer type not found',
                'data' => null,
                'error' => [],
            ], 404);
        }

        $request->validate([
            'name' => 'sometimes|required|string|max:255|unique:customer_types,name,'.$type->id,
            'description' => 'nullable|string',
            'discount_rate' => 'nullable|numeric|min:0|max:100',
        ]);

        $type->update($request->only('name', 'description', 'discount_rate'));

        return response()->json([
            'success' => true,
            'message' => 'Customer type updated successfully',
            'data' => $type,
            'error' => null,
        ]);
    }

    /**
     * Remove a customer type.
     */
    public function destroy($id)
    {
        $customerType = CustomerType::find($id);

        if (! $customerType) {
            return response()->json([
                'success' => false,
                'message' => 'Customer type not found.',
                'data' => null,
                'errors' => [
                    'NotFound' => 'No customer type exists with the provided ID.',
                ],
            ], 404);
        }

        // 🔹 Check for related customers or product prices
        $hasCustomers = Customer::where('customer_type_id', $id)->exists();
        $hasPrices = ProductPrice::where('customer_type_id', $id)->exists();

        if ($hasCustomers || $hasPrices) {
            return response()->json([
                'success' => false,
                'message' => 'Cannot delete this customer type.',
                'data' => null,
                'errors' => [
                    'Delete' => 'This customer type is linked with existing customers or product prices.',
                ],
            ], 400);
        }
        $customerType->delete();
        return response()->json([
            'success' => true,
            'message' => 'Customer type deleted successfully.',
            'data' => null,
            'errors' => null,
        ], 200);
    }
}
