<?php

namespace App\Http\Controllers\Products;
use App\Http\Controllers\Controller;

use App\Models\ProductType;
use Illuminate\Http\Request;

class ProductTypeController extends Controller
{
    public function index()
    {
        $types = ProductType::select('id', 'name')
            ->orderBy('name')
            ->get();

        return response()->json([
            'success' => true,
            'message' => 'Product types fetched successfully',
            'data' => $types,
            'errors' => null
        ]);
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'name' => 'required|string|max:255|unique:product_types,name',
            'description' => 'nullable|string',
        ]);

        $type = ProductType::create($validated);

        return response()->json([
            'success' => true,
            'message' => 'Product type created successfully',
            'data' => $type,
            'errors' => null
        ], 201);
    }

    public function show(ProductType $productType)
    {
        return response()->json([
            'success' => true,
            'message' => 'Product type details fetched successfully',
            'data' => $productType,
            'errors' => null
        ]);
    }

    public function update(Request $request, ProductType $productType)
    {
        $validated = $request->validate([
            'name' => 'required|string|max:255|unique:product_types,name,' . $productType->id,
            'description' => 'nullable|string',
        ]);

        $productType->update($validated);

        return response()->json([
            'success' => true,
            'message' => 'Product type updated successfully',
            'data' => $productType,
            'errors' => null
        ]);
    }

    public function destroy(ProductType $productType)
    {
        $productType->delete();

        return response()->json([
            'success' => true,
            'message' => 'Product type deleted successfully',
            'data' => null,
            'errors' => null
        ]);
    }
}
