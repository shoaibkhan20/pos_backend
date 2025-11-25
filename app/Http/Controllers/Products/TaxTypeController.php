<?php

namespace App\Http\Controllers\Products;
use App\Http\Controllers\Controller;

use App\Models\TaxType;
use Illuminate\Http\Request;

class TaxTypeController extends Controller
{
    public function index()
    {
        $taxTypes = TaxType::select('id', 'name', 'rate')
            ->orderBy('id', 'asc')
            ->get();

        return response()->json([
            'success' => true,
            'message' => 'Tax types fetched successfully',
            'data' => $taxTypes,
            'errors' => null,
        ]);
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'name' => 'required|string|max:255|unique:tax_types,name',
            'rate' => 'nullable|numeric|min:0',
        ]);

        $taxType = TaxType::create($validated)->only(['id', 'name', 'rate']);

        return response()->json([
            'success' => true,
            'message' => 'Tax type created successfully',
            'data' => $taxType,
            'errors' => null,
        ], 201);
    }

    public function show(TaxType $taxType)
    {
        $filtered = $taxType->only(['id', 'name', 'rate']);

        return response()->json([
            'success' => true,
            'message' => 'Tax type details fetched successfully',
            'data' => $filtered,
            'errors' => null,
        ]);
    }

    public function update(Request $request, TaxType $taxType)
    {
        $validated = $request->validate([
            'name' => 'sometimes|string|max:255|unique:tax_types,name,'.$taxType->id,
            'rate' => 'sometimes|numeric|min:0',
        ]);

        $taxType->update($validated);
        $filtered = $taxType->only(['id', 'name', 'rate']);

        return response()->json([
            'success' => true,
            'message' => 'Tax type updated successfully',
            'data' => $filtered,
            'errors' => null,
        ]);
    }

    public function destroy(TaxType $taxType)
    {
        // Check if the tax type is used in any products
        if ($taxType->products()->exists()) {
            return response()->json([
                'success' => false,
                'message' => 'Cannot delete this tax type because it is assigned to one or more products.',
                'data' => null,
                'errors' => ['tax_type_in_use' => 'This tax type is currently in use by products.'],
            ], 409); // 409 Conflict
        }

        // Proceed to delete if not used
        $taxType->delete();

        return response()->json([
            'success' => true,
            'message' => 'Tax type deleted successfully',
            'data' => null,
            'errors' => null,
        ]);
    }
}
