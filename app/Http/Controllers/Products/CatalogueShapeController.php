<?php

namespace App\Http\Controllers\Products;

use App\Http\Controllers\Controller;
use App\Models\CatalogueShape;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class CatalogueShapeController extends Controller
{
    /**
     * Display a listing of the resource.
     */
    public function index()
    {
        $shapes = CatalogueShape::orderBy('name')->get();

        return response()->json([
            'success' => true,
            'message' => 'Catalogue shapes fetched successfully',
            'data' => $shapes
        ], Response::HTTP_OK);
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(Request $request)
    {
        $validated = $request->validate([
            // 'name' => 'required|string|unique:catalogue_shapes,name',
            'name' => 'required|string',
        ]);

        $shape = CatalogueShape::create($validated);

        return response()->json([
            'success' => true,
            'message' => 'Catalogue shape created successfully',
            'data' => $shape
        ], Response::HTTP_CREATED);
    }

    /**
     * Display the specified resource.
     */
    public function show(string $id)
    {
        $shape = CatalogueShape::find($id);

        if (!$shape) {
            return response()->json([
                'success' => false,
                'message' => 'Catalogue shape not found'
            ], Response::HTTP_NOT_FOUND);
        }

        return response()->json([
            'success' => true,
            'message' => 'Catalogue shape fetched successfully',
            'data' => $shape
        ], Response::HTTP_OK);
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(Request $request, string $id)
    {
        $shape = CatalogueShape::find($id);

        if (!$shape) {
            return response()->json([
                'success' => false,
                'message' => 'Catalogue shape not found'
            ], Response::HTTP_NOT_FOUND);
        }

        $validated = $request->validate([
            'name' => 'required|string|unique:catalogue_shapes,name,' . $shape->id,
        ]);

        $shape->update($validated);

        return response()->json([
            'success' => true,
            'message' => 'Catalogue shape updated successfully',
            'data' => $shape
        ], Response::HTTP_OK);
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(string $id)
    {
        $shape = CatalogueShape::find($id);

        if (!$shape) {
            return response()->json([
                'success' => false,
                'message' => 'Catalogue shape not found'
            ], Response::HTTP_NOT_FOUND);
        }

        $shape->delete();

        return response()->json([
            'success' => true,
            'message' => 'Catalogue shape deleted successfully'
        ], Response::HTTP_OK);
    }
}
