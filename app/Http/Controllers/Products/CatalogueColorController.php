<?php

namespace App\Http\Controllers\Products;

use App\Http\Controllers\Controller;
use App\Models\CatalogueColor;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class CatalogueColorController extends Controller
{
    /**
     * Display a listing of the resource.
     */
    public function index()
    {
        $colors = CatalogueColor::orderBy('name')
            ->get(['id', 'name', 'created_at', 'updated_at']); // hex_code excluded

        return response()->json([
            'success' => true,
            'message' => 'Catalogue colors fetched successfully',
            'data' => $colors
        ], Response::HTTP_OK);
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(Request $request)
    {
        $validated = $request->validate([
            'name' => 'required|string|unique:catalogue_colors,name',
            'hex_code' => 'nullable|string|regex:/^#([A-Fa-f0-9]{6}|[A-Fa-f0-9]{3})$/',
        ]);

        $color = CatalogueColor::create($validated);

        return response()->json([
            'success' => true,
            'message' => 'Catalogue color created successfully',
            'data' => $color
        ], Response::HTTP_CREATED);
    }

    /**
     * Display the specified resource.
     */
    public function show(string $id)
    {
        $color = CatalogueColor::find($id);

        if (!$color) {
            return response()->json([
                'success' => false,
                'message' => 'Catalogue color not found'
            ], Response::HTTP_NOT_FOUND);
        }

        return response()->json([
            'success' => true,
            'message' => 'Catalogue color fetched successfully',
            'data' => $color
        ], Response::HTTP_OK);
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(Request $request, string $id)
    {
        $color = CatalogueColor::find($id);

        if (!$color) {
            return response()->json([
                'success' => false,
                'message' => 'Catalogue color not found'
            ], Response::HTTP_NOT_FOUND);
        }

        $validated = $request->validate([
            'name' => 'required|string|unique:catalogue_colors,name,' . $color->id,
            'hex_code' => 'nullable|string|regex:/^#([A-Fa-f0-9]{6}|[A-Fa-f0-9]{3})$/',
        ]);

        $color->update($validated);

        return response()->json([
            'success' => true,
            'message' => 'Catalogue color updated successfully',
            'data' => $color
        ], Response::HTTP_OK);
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(string $id)
    {
        $color = CatalogueColor::find($id);

        if (!$color) {
            return response()->json([
                'success' => false,
                'message' => 'Catalogue color not found'
            ], Response::HTTP_NOT_FOUND);
        }

        if ($color->products()->exists()) {
            return response()->json([
                'success' => false,
                'message' => 'Catalogue color already in use'
            ], Response::HTTP_CONFLICT);
        }

        $color->delete();

        return response()->json([
            'success' => true,
            'message' => 'Catalogue color deleted successfully'
        ], Response::HTTP_OK);
    }

}
