<?php

namespace App\Http\Controllers;

use App\Models\Category;
use Illuminate\Http\Request;

class CategoryController extends Controller
{
    public function index()
    {
        $categories = Category::select('id', 'name')->orderBy('name')->get();

        return response()->json([
            'success' => true,
            'message' => 'Category dropdown fetched successfully',
            'data' => $categories,
            'errors' => null,
        ], 200);
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'name' => 'required|string|max:255|unique:categories,name',
            'parent_id' => 'nullable|exists:categories,id',
        ]);

        $category = Category::create($validated);

        return response()->json([
            'success' => true,
            'message' => 'Category created successfully',
            'data' => $category,
            'errors' => null,
        ], 201);
    }

    public function show(Category $category)
    {
        return response()->json([
            'success' => true,
            'message' => 'Category details fetched successfully',
            'data' => $category,
            'errors' => null,
        ], 200);
    }

    public function update(Request $request, Category $category)
    {
        $validated = $request->validate([
            'name' => 'required|string|max:255|unique:categories,name,' . $category->id,
            'parent_id' => 'nullable|exists:categories,id',
        ]);

        $category->update($validated);

        return response()->json([
            'success' => true,
            'message' => 'Category updated successfully',
            'data' => $category,
            'errors' => null,
        ], 200);
    }

    public function destroy(Category $category)
    {
        $category->delete();

        return response()->json([
            'success' => true,
            'message' => 'Category deleted successfully',
            'data' => null,
            'errors' => null,
        ], 200);
    }

    public function dropdown()
    {
        $categories = Category::select('id', 'name')->orderBy('name')->get();

        return response()->json([
            'success' => true,
            'message' => 'Category dropdown fetched successfully',
            'data' => $categories,
            'errors' => null,
        ], 200);
    }
}
