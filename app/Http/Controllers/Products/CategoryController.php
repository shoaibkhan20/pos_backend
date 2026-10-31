<?php

namespace App\Http\Controllers\Products;
use App\Http\Controllers\Controller;
use App\Models\Category;
use Illuminate\Http\Request;

class CategoryController extends Controller
{
    public function index()
    {
        $categories = Category::with('creator')
            ->orderBy('id','asc')
            ->whereNull('parent_id') // only top-level categories
            ->select('id', 'name', 'created_at')
            ->withCount('products')
            ->orderBy('name')
            ->get();

        $data = $categories->map(function ($category) {
            return [
                'id' => $category->id,
                'name' => $category->name,
                'created_at' => $category->created_at ? $category->created_at->format('Y-m-d') : null,
                'created_by' => $category->creator ? $category->creator->name : 'N/A',
                'total_product' => $category->products_count,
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
        $category->loadCount('products');
        $paginator = $category->products()->select('id', 'category_id', 'brand_id', 'product_type_id', 'name', 'is_variant_product')
            ->with([
                'brand:id,name',
                'type:id,name',
                'images:id,imageable_id,imageable_type,image_url,is_primary,created_at',
                'variants:id,product_id',
                'variants.inventory:id,variant_id,current_stock',
                'variants.stockLots:id,itemable_id,itemable_type,remaining_qty',
                'articles:id,product_id',
                'articles.images:id,imageable_id,imageable_type,image_url,is_primary,created_at',
                'articles.activeLots:id,article_id,quantity,is_active',
            ])
            ->orderBy('id')->tap(fn ($query) => $this->applySearch($query))->paginate($this->pageSize());

        $products = $paginator->getCollection()->map(function ($product) {
            $isCatalogue = strtolower($product->type?->name ?? '') === 'catalogue';

            if ($isCatalogue) {
                $images = $product->articles->flatMap->images;
                $image = $images->firstWhere('is_primary', true)
                    ?? $images->sortByDesc('created_at')->first();

                $totalStock = $product->articles
                    ->flatMap->activeLots
                    ->sum('quantity');
            } else {
                $image = $product->images->firstWhere('is_primary', true)
                    ?? $product->images->sortByDesc('created_at')->first();

                $totalStock = $product->is_variant_product
                    ? $product->variants->sum(function ($variant) {
                        $stockFromLots = $variant->stockLots->sum('remaining_qty');

                        return $stockFromLots > 0
                            ? $stockFromLots
                            : ($variant->inventory?->current_stock ?? 0);
                    })
                    : ($product->variants->first()?->inventory?->current_stock ?? 0);
            }

            return [
                'id' => $product->id,
                'image' => $image ? asset('storage/'.$image->image_url) : null,
                'name' => $product->name,
                'brand' => $product->brand?->name,
                'product_type' => $product->type?->name,
                'total_stock' => $totalStock,
            ];
        })->values();

        return response()->json([
            'success' => true,
            'message' => 'Category details fetched successfully',
            'data' => [
                'id' => $category->id,
                'name' => $category->name,
                'parent_id' => $category->parent_id,
                'total_product' => $category->products_count,
                'products' => $products,
                'pagination' => $this->pagination($paginator),
            ],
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
