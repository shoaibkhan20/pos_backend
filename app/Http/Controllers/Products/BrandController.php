<?php

namespace App\Http\Controllers\Products;
use App\Http\Controllers\Controller;
use App\Models\Brand;
use Illuminate\Http\Request;

class BrandController extends Controller
{
    public function index()
    {
        $brands = Brand::select('id', 'name')->orderBy('id','asc')->get();

        return response()->json([
            'success' => true,
            'message' => 'Brand dropdown fetched successfully',
            'data' => $brands,
            'errors' => null,
        ]);
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'name' => 'required|string|max:255|unique:brands,name',
        ]);

        $brand = Brand::create($validated);

        return response()->json([
            'success' => true,
            'message' => 'Brand created successfully',
            'data' => $brand,
            'errors' => null,
        ], 201);
    }

    public function show(Brand $brand)
    {
        return response()->json([
            'success' => true,
            'message' => 'Brand details fetched successfully',
            'data' => $brand,
            'errors' => null,
        ]);
    }

    public function update(Request $request, Brand $brand)
    {
        $validated = $request->validate([
            'name' => 'required|string|max:255|unique:brands,name,'.$brand->id,
        ]);

        $brand->update($validated);

        return response()->json([
            'success' => true,
            'message' => 'Brand updated successfully',
            'data' => $brand,
            'errors' => null,
        ]);
    }

    public function destroy(Brand $brand)
    {
        // Check if brand is associated with any products
        $hasProducts = $brand->products()->exists();

        if ($hasProducts) {
            return response()->json([
                'success' => false,
                'message' => 'Cannot delete this brand because it is associated with one or more products.',
                'data' => null,
                'errors' => ['brand' => ['Brand is in use and cannot be deleted']],
            ], 409); // 409 Conflict
        }

        $brand->delete();

        return response()->json([
            'success' => true,
            'message' => 'Brand deleted successfully',
            'data' => null,
            'errors' => null,
        ], 200);
    }
}
