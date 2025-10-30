<?php

namespace App\Http\Controllers;

use App\Models\TaxType;
use Illuminate\Http\Request;

class TaxTypeController extends Controller
{
    public function index()
    {
        $taxTypes = TaxType::select('id', 'name')
            ->orderBy('name')
            ->get();

        return response()->json([
            'success' => true,
            'message' => 'Tax types fetched successfully',
            'data' => $taxTypes,
            'errors' => null
        ]);
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'name' => 'required|string|max:255|unique:tax_types,name',
            'rate' => 'nullable|numeric|min:0',
        ]);

        $taxType = TaxType::create($validated);

        return response()->json([
            'success' => true,
            'message' => 'Tax type created successfully',
            'data' => $taxType,
            'errors' => null
        ], 201);
    }

    public function show(TaxType $taxType)
    {
        return response()->json([
            'success' => true,
            'message' => 'Tax type details fetched successfully',
            'data' => $taxType,
            'errors' => null
        ]);
    }

    public function update(Request $request, TaxType $taxType)
    {
        $validated = $request->validate([
            'name' => 'sometimes|string|max:255|unique:tax_types,name,' . $taxType->id,
            'rate' => 'sometimes|numeric|min:0',
        ]);

        $taxType->update($validated);

        return response()->json([
            'success' => true,
            'message' => 'Tax type updated successfully',
            'data' => $taxType,
            'errors' => null
        ]);
    }

    public function destroy(TaxType $taxType)
    {
        $taxType->delete();

        return response()->json([
            'success' => true,
            'message' => 'Tax type deleted successfully',
            'data' => null,
            'errors' => null
        ]);
    }
}
