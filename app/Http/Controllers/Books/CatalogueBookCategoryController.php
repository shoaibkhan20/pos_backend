<?php

namespace App\Http\Controllers\Books;

use App\Http\Controllers\Controller;
use App\Models\CatalogueBookCategory;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class CatalogueBookCategoryController extends Controller
{
    public function index(Request $request)
    {
        $query = CatalogueBookCategory::with('children', 'parent');
        
        // Optionally filter for only root categories if requested
        if ($request->query('root_only')) {
            $query->whereNull('parent_id');
        }

        $categories = $query->get();

        return response()->json([
            'success' => true,
            'data' => $categories
        ]);
    }

    public function store(Request $request)
    {
        if ($request->has('name')) {
            $request->merge(['name' => trim($request->input('name'))]);
        }

        $data = $request->validate([
            'name' => ['required', 'string', 'max:255', 'unique:catalogue_book_categories,name'],
            'parent_id' => 'nullable|exists:catalogue_book_categories,id'
        ]);

        $category = CatalogueBookCategory::create($data);

        return response()->json([
            'success' => true,
            'message' => 'Category created successfully',
            'data' => $category
        ], 201);
    }

    public function show($id)
    {
        $category = CatalogueBookCategory::with('children', 'parent')->find($id);

        if (!$category) {
            return response()->json(['success' => false, 'message' => 'Category not found'], 404);
        }

        return response()->json([
            'success' => true,
            'data' => $category
        ]);
    }

    public function update(Request $request, $id)
    {
        $category = CatalogueBookCategory::find($id);

        if (!$category) {
            return response()->json(['success' => false, 'message' => 'Category not found'], 404);
        }

        if ($request->has('name')) {
            $request->merge(['name' => trim($request->input('name'))]);
        }

        $data = $request->validate([
            'name' => [
                'sometimes',
                'required',
                'string',
                'max:255',
                Rule::unique('catalogue_book_categories', 'name')->ignore($category->id),
            ],
            'parent_id' => 'nullable|exists:catalogue_book_categories,id'
        ]);

        $category->update($data);

        return response()->json([
            'success' => true,
            'message' => 'Category updated successfully',
            'data' => $category
        ]);
    }

    public function destroy($id)
    {
        $category = CatalogueBookCategory::find($id);

        if (!$category) {
            return response()->json(['success' => false, 'message' => 'Category not found'], 404);
        }

        // The migration has cascadeOnDelete for children, but we might want to check if books are attached later.
        $category->delete();

        return response()->json([
            'success' => true,
            'message' => 'Category deleted successfully'
        ]);
    }
}
