<?php

namespace App\Http\Controllers;

use App\Models\Category;
use Illuminate\Http\Request;
class CategoryController extends Controller
{
    public function index()
    {
        // Fetch all categories with their children
        $categories = Category::with(['children:id,name,parent_id'])
            ->whereNull('parent_id') // only top-level parents
            ->select('id', 'name')
            ->orderBy('name')
            ->get();
        // Transform data for cleaner API response
        $data = $categories->map(function ($category) {
            return [
                'id' => $category->id,
                'name' => $category->name,
                'children' => $category->children->map(function ($child) {
                    return [
                        'id' => $child->id,
                        'name' => $child->name,
                    ];
                }),
            ];
        });

        return response()->json([
            'success' => true,
            'message' => 'Categories fetched successfully',
            'data' => $data,
            'errors' => null,
        ], 200);
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'parent_category' => 'nullable|string|max:255',
        ]);

        $parentId = null;

        // Handle parent_category if provided
        if (! empty($validated['parent_category'])) {
            $parent = Category::firstOrCreate(
                ['name' => $validated['parent_category'], 'parent_id' => null] // ensure it's a top-level category
            );
            $parentId = $parent->id;
        }

        // Check for uniqueness only among top-level categories
        if ($parentId === null && Category::whereNull('parent_id')->where('name', $validated['name'])->exists()) {
            return response()->json([
                'success' => false,
                'message' => 'Category name already exists for a top-level category',
                'data' => null,
                'errors' => ['name' => ['Duplicate top-level category name']],
            ], 422);
        }

        // Create category (child or parent)
        $category = Category::create([
            'name' => $validated['name'],
            'parent_id' => $parentId,
        ]);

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
            'name' => 'required|string|max:255|unique:categories,name,'.$category->id,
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
        // 1️⃣ Check for child categories
        $hasChildren = $category->children()->exists();

        // 2️⃣ Check for linked products
        $hasProducts = $category->products()->exists();

        // 3️⃣ If either exists, block deletion
        if ($hasChildren || $hasProducts) {
            $reasons = [];
            if ($hasChildren) {
                $reasons[] = 'subcategories';
            }
            if ($hasProducts) {
                $reasons[] = 'products';
            }

            return response()->json([
                'success' => false,
                'message' => 'Cannot delete this category because it is associated with '.implode(' and ', $reasons).'.',
                'data' => null,
                'errors' => ['category' => ['Category is in use and cannot be deleted']],
            ], 409); // 409 Conflict
        }

        // 4️⃣ Safe to delete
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
