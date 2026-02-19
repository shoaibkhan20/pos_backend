<?php

namespace App\Http\Controllers\Products;

use App\Http\Controllers\Controller;
use App\Models\BatchVariant;
use App\Models\CatalogProductArticle;
use App\Models\CatalogProductArticleLot;
use App\Models\CatalogueColor;
use App\Models\CatalogueProductAttribute;
use App\Models\CatalogueShape;
use App\Models\Category;
use App\Models\Inventory;
use App\Models\Product;
use App\Models\ProductBatch;
use App\Models\ProductImage;
use App\Models\ProductPrice;
use App\Models\ProductType;
use App\Models\ProductVariant;
use App\Models\TaxType;
use App\Models\Unit;
use App\Models\VariantValue;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class ProductController extends Controller
{
    /**
     * Display a listing of the resource.
     */
    public function index(Request $request)
    {
        // ✅ Default limit = 10
        // ✅ Max limit = 100 (safety guard)
        $limit = (int) $request->query('limit', 10);
        $limit = $limit > 0 ? $limit : 10;
        $limit = min($limit, 100);

        // Get all filter parameters
        $searchQuery = $request->query('search');
        $categoryFilter = $request->query('category');
        $productTypeFilter = $request->query('product_type');
        $colorFilter = $request->query('color');
        $shapeFilter = $request->query('shape');
        $brandFilter = $request->query('brand');
        $supplierFilter = $request->query('supplier');

        $query = Product::with([
            'brand:id,name',
            'category:id,name',
            'unit:id,name,abbreviation',
            'type:id,name',
            'taxType:id,name,rate',
            'images:id,imageable_id,imageable_type,image_url,is_primary,display_order',
            'variants:id,product_id,variant_value_id,sku,is_active',
            'variants.value:id,attribute_id,value',
            'variants.value.attribute:id,name',
            'variants.inventory:id,variant_id,current_stock,low_stock_threshold,reorder_level,last_restocked',
            'prices.customerType:id,name,discount_rate',
            'articles.activeLots',
            'articles.primaryImage',
            'colors:name',
            'shapes:name',
        ])
            ->select([
                'id',
                'name',
                'sku_prefix',
                'product_type_id',
                'category_id',
                'brand_id',
                'unit_id',
                'supplier_id',
                'description',
                'tax_type_id',
                'applicable_tax',
                'is_variant_product',
                'barcode',
                'base_unit_name',
                'base_unit_value',
            ]);

        // =============================
        // Apply General Search Filter
        // =============================
        if ($searchQuery) {
            $query->where(function ($q) use ($searchQuery) {
                $q->where('name', 'like', "%{$searchQuery}%")
                    ->orWhere('sku_prefix', 'like', "%{$searchQuery}%")
                    ->orWhere('barcode', 'like', "%{$searchQuery}%")
                    ->orWhere('description', 'like', "%{$searchQuery}%")
                    ->orWhere('base_unit_name', 'like', "%{$searchQuery}%")
                    // Search in brand
                    ->orWhereHas('brand', function ($brandQuery) use ($searchQuery) {
                        $brandQuery->where('name', 'like', "%{$searchQuery}%");
                    })
                    // Search in category
                    ->orWhereHas('category', function ($categoryQuery) use ($searchQuery) {
                        $categoryQuery->where('name', 'like', "%{$searchQuery}%");
                    })
                    // Search in supplier
                    ->orWhereHas('supplier', function ($supplierQuery) use ($searchQuery) {
                        $supplierQuery->where('name', 'like', "%{$searchQuery}%");
                    })
                    // Search in unit
                    ->orWhereHas('unit', function ($unitQuery) use ($searchQuery) {
                        $unitQuery->where('name', 'like', "%{$searchQuery}%")
                            ->orWhere('abbreviation', 'like', "%{$searchQuery}%");
                    })
                    // Search in type
                    ->orWhereHas('type', function ($typeQuery) use ($searchQuery) {
                        $typeQuery->where('name', 'like', "%{$searchQuery}%");
                    })
                    // Search in tax type
                    ->orWhereHas('taxType', function ($taxQuery) use ($searchQuery) {
                        $taxQuery->where('name', 'like', "%{$searchQuery}%");
                    })
                    // Search in variants SKU
                    ->orWhereHas('variants', function ($variantQuery) use ($searchQuery) {
                        $variantQuery->where('sku', 'like', "%{$searchQuery}%");
                    })
                    // Search in variant attribute values
                    ->orWhereHas('variants.value', function ($valueQuery) use ($searchQuery) {
                        $valueQuery->where('value', 'like', "%{$searchQuery}%");
                    })
                    // Search in variant attribute names
                    ->orWhereHas('variants.value.attribute', function ($attrQuery) use ($searchQuery) {
                        $attrQuery->where('name', 'like', "%{$searchQuery}%");
                    })
                    // Search in colors
                    ->orWhereHas('colors', function ($colorQuery) use ($searchQuery) {
                        $colorQuery->where('name', 'like', "%{$searchQuery}%");
                    })
                    // Search in shapes
                    ->orWhereHas('shapes', function ($shapeQuery) use ($searchQuery) {
                        $shapeQuery->where('name', 'like', "%{$searchQuery}%");
                    });
            });
        }

        // =============================
        // Apply Specific Filters
        // =============================

        // Filter by Category
        if ($categoryFilter) {
            $query->whereHas('category', function ($categoryQuery) use ($categoryFilter) {
                $categoryQuery->where('name', 'like', "%{$categoryFilter}%");
            });
        }

        // Filter by Product Type
        if ($productTypeFilter) {
            $query->whereHas('type', function ($typeQuery) use ($productTypeFilter) {
                $typeQuery->where('name', 'like', "%{$productTypeFilter}%");
            });
        }

        // Filter by Color
        if ($colorFilter) {
            $query->whereHas('colors', function ($colorQuery) use ($colorFilter) {
                $colorQuery->where('name', 'like', "%{$colorFilter}%");
            });
        }

        // Filter by Shape
        if ($shapeFilter) {
            $query->whereHas('shapes', function ($shapeQuery) use ($shapeFilter) {
                $shapeQuery->where('name', 'like', "%{$shapeFilter}%");
            });
        }

        // Filter by Brand
        if ($brandFilter) {
            $query->whereHas('brand', function ($brandQuery) use ($brandFilter) {
                $brandQuery->where('name', 'like', "%{$brandFilter}%");
            });
        }

        // Filter by Supplier
        if ($supplierFilter) {
            $query->whereHas('supplier', function ($supplierQuery) use ($supplierFilter) {
                $supplierQuery->where('name', 'like', "%{$supplierFilter}%");
            });
        }

        $paginator = $query->latest()->paginate($limit);

        $products = $paginator->getCollection()->map(function ($product) {
            $data = [
                'id' => $product->id,
                'name' => $product->name,
                'sku' => $product->sku_prefix ?? 'N/A',
                'description' => $product->description,
                'barcode' => $product->barcode,
                'is_variant_product' => $product->is_variant_product,
                'is_catalogue_product' => false,
                'applicable_tax' => $product->applicable_tax,
                'brand' => optional($product->brand)->name,
                'category' => optional($product->category)->name,
                'supplier' => optional($product->supplier)->name,
                'unit' => optional($product->unit)->name,
                'unit_abbreviation' => optional($product->unit)->abbreviation,
                'base_unit_name' => $product->base_unit_name,
                'base_unit_value' => $product->base_unit_value,
                'type' => optional($product->type)->name,
                'tax_type' => optional($product->taxType)->name,
                'tax_rate' => optional($product->taxType)->rate,
                'shape' => optional($product->shapes->first())->name,
                'color' => optional($product->colors->first())->name,
            ];

            $data['prices'] = $product->prices->map(fn($price) => [
                'customer_type' => optional($price->customerType)->name,
                'discount_rate' => optional($price->customerType)->discount_rate,
                'price' => $price->price,
                'effective_from' => $price->effective_from,
                'effective_to' => $price->effective_to,
            ]);

            $productType = strtolower(optional($product->type)->name);

            if ($productType === 'catalogue') {
                $latestArticleImage = $product->articles
                    ->flatMap(fn($article) => $article->images)
                    ->sortBy('created_at')
                    ->last();

                $data['primary_image'] = $latestArticleImage
                    ? asset('storage/' . $latestArticleImage->image_url)
                    : null;
            } else {
                $primaryImage = $product->images
                    ->sortBy('created_at')
                    ->last();

                $data['primary_image'] = $primaryImage
                    ? asset('storage/' . $primaryImage->image_url)
                    : null;
            }

            if ($product->is_variant_product) {
                $data['variants'] = $product->variants->map(function ($variant) {
                    return [
                        'id' => $variant->id,
                        'sku' => $variant->sku,
                        'is_active' => $variant->is_active,
                        'attribute' => optional(optional($variant->value)->attribute)->name,
                        'attribute_id' => optional(optional($variant->value)->attribute)->id,
                        'value' => optional($variant->value)->value,
                        'value_id' => optional($variant->value)->id,
                    ];
                });

                $totalStock = $product->variants->sum(fn($v) => $v->inventory->current_stock ?? 0);

                $data['inventory'] = [
                    'current_stock' => $totalStock,
                    'variants_count' => $product->variants->count(),
                    'low_stock_threshold' => 5,
                ];
            } else {
                if (strtolower($product->type->name) !== 'catalogue') {
                    $variant = $product->variants->first();
                    $data['inventory'] = $variant && $variant->inventory ? [
                        'current_stock' => $variant->inventory->current_stock,
                        'low_stock_threshold' => $variant->inventory->low_stock_threshold,
                        'reorder_level' => $variant->inventory->reorder_level,
                        'last_restocked' => $variant->inventory->last_restocked,
                    ] : null;
                } else {
                    $data['is_catalogue_product'] = true;
                    $data['articles'] = $product->articles->map(function ($article) {
                        return [
                            'article_id' => $article->id,
                            'article_number' => $article->article_number,
                            'current_stock' => $article->current_stock,
                            'primary_image' => $article->primaryImage
                                ? asset('storage/' . $article->primaryImage->image_url)
                                : null,
                            'lots' => $article->activeLots->map(function ($lot) {
                                return [
                                    'lot_id' => $lot->id,
                                    'lot_number' => $lot->lot_number,
                                    'quantity' => $lot->quantity,
                                    'warehouse_location' => $lot->warehouse_location,
                                    'rack_number' => $lot->rack_number,
                                    'supplier' => optional($lot->supplier)->name,
                                ];
                            })->values(),
                        ];
                    })->values();

                    $totalStock = $product->articles
                        ->flatMap(fn($article) => $article->activeLots)
                        ->sum('quantity');

                    $data['inventory'] = [
                        'current_stock' => $totalStock,
                        'low_stock_threshold' => 5,
                        'reorder_level' => 5,
                        'articles_count' => $product->articles->count(),
                        'lots_count' => $product->articles
                            ->flatMap(fn($a) => $a->activeLots)
                            ->count(),
                    ];
                }
            }
            return $data;
        });

        return response()->json([
            'success' => true,
            'message' => 'Product list fetched successfully',
            'data' => $products,
            'pagination' => [
                'current_page' => $paginator->currentPage(),
                'per_page' => $paginator->perPage(),
                'total' => $paginator->total(),
                'last_page' => $paginator->lastPage(),
                'has_more' => $paginator->hasMorePages(),
                'next_page' => $paginator->hasMorePages()
                    ? $paginator->currentPage() + 1
                    : null,
            ],
            'applied_filters' => [
                'search' => $searchQuery,
                'category' => $categoryFilter,
                'product_type' => $productTypeFilter,
                'color' => $colorFilter,
                'shape' => $shapeFilter,
                'brand' => $brandFilter,
                'supplier' => $supplierFilter,
            ],
            'errors' => null,
        ], 200);
    }
    /**
     * Show the form for creating a new resource.
     */
    public function create()
    {
        //
    }

    /**
     * Store a newly created resource in storage.
     */

    public function store(Request $request)
    {
        $validated = $request->validate([
            // Product fields
            'name' => 'required|string|max:255',
            'sku_prefix' => 'nullable|string|max:100|unique:products,sku_prefix',
            'product_type' => 'required|string',
            'category_id' => 'required|exists:categories,id',
            'brand_id' => 'nullable|exists:brands,id',
            'supplier_id' => 'nullable|exists:suppliers,id',
            // 🔹 Unit handling
            'unit' => 'nullable|string|max:100',
            'unit_value' => 'nullable|string|max:100',
            // ✅Optional base unit
            'base_unit_name' => 'nullable|string|max:100',
            'base_unit_value' => 'nullable|numeric|min:0',
            'tax_type_id' => 'nullable|exists:tax_types,id',
            'description' => 'nullable|string',
            'applicable_tax' => 'nullable|numeric|min:0',
            'is_variant_product' => 'required|boolean',
            'article_number' => 'nullable|string|max:100',
            'book_number' => 'nullable|string|max:100',
            'barcode' => 'nullable|string|max:100',
            // Non-variant specific
            'quantity' => 'nullable|integer|min:0',
            // Batch fields
            'warehouse_location' => 'nullable|string|max:100',
            'rack_number' => 'nullable|string|max:100',
            'base_price' => 'nullable|numeric|min:0',
            'lot_number' => 'nullable|string|max:100',
            // Pricing
            'prices' => 'nullable|array',
            'prices.*.customer_type_id' => 'required_with:prices|exists:customer_types,id',
            'prices.*.price' => 'required_with:prices|numeric|min:0',
            'prices.*.effective_from' => 'nullable|date',
            'prices.*.effective_to' => 'nullable|date|after_or_equal:prices.*.effective_from',
            // Variants
            'variants' => 'required_if:is_variant_product,true|array',
            'variants.*.variant_value_id' => 'required_with:variants|exists:variant_values,id',
            'variants.*.sku' => 'nullable|string|unique:product_variants,sku',
            'variants.*.quantity' => 'nullable|integer|min:0',
            // Catalog-specific
            'articles' => 'nullable|array',
            'articles.*.article_number' => 'required|string|max:100',
            'articles.*.image' => 'nullable|image|mimes:jpeg,png,jpg,webp|max:2048',
            'articles.*.lots' => 'nullable|array',
            'articles.*.lots.*.lot_number' => 'required|string|max:100',
            'articles.*.lots.*.quantity' => 'required|integer|min:0',
            'articles.*.lots.*.warehouse_location' => 'nullable|string|max:100',
            'articles.*.lots.*.rack_number' => 'nullable|string|max:100',
            'articles.*.lots.*.supplier_id' => 'nullable|exists:suppliers,id',
            'shape_id' => 'nullable|exists:catalogue_shapes,id',
            'color_id' => 'nullable|exists:catalogue_colors,id',
            // direct product image for single and variable product
            'image' => 'nullable|image|mimes:jpeg,png,jpg,webp|max:2048',
        ]);

        DB::beginTransaction();
        // ----------------------------
        // ✅ Product type
        // ----------------------------
        $productTypeName = ucfirst(trim($validated['product_type']));
        $productType = ProductType::firstOrCreate(
            ['name' => $productTypeName],
            ['description' => null]
        );
        // ----------------------------
        // ✅ Normalize and find/create the main unit
        // ----------------------------
        $unit = null;
        if (!empty($validated['unit'])) {
            $unitName = strtolower(trim($validated['unit']));
            $unit = Unit::firstOrCreate(
                ['name' => $unitName],
                ['abbreviation' => substr($unitName, 0, 5)]
            );
        }
        // ----------------------------
        // 🔹 Generate category-based SKU prefix
        // ----------------------------
        if (empty($validated['sku_prefix'])) {
            $category = Category::findOrFail($validated['category_id']);
            $categoryName = strtoupper($category->name);
            $lastProduct = Product::where('category_id', $category->id)
                ->whereNotNull('sku_prefix')
                ->orderBy('id', 'desc')
                ->first();
            $nextNumber = ($lastProduct && preg_match('/-(\d+)$/', $lastProduct->sku_prefix, $matches))
                ? (int) $matches[1] + 1
                : 1;
            $skuPrefix = $categoryName . '-' . str_pad($nextNumber, 3, '0', STR_PAD_LEFT);
        } else {
            $skuPrefix = strtoupper(trim($validated['sku_prefix']));
        }
        // ----------------------------
        // ✅ CREATE PRODUCT
        // ----------------------------
        $product = Product::create([
            'name' => $validated['name'],
            'sku_prefix' => $skuPrefix,
            'product_type_id' => $productType->id,
            'category_id' => $validated['category_id'],
            'brand_id' => $validated['brand_id'] ?? null,
            'supplier_id' => $validated['supplier_id'] ?? null,
            'unit_id' => $unit->id ?? null,
            'unit_value' => $validated['unit_value'] ?? null,
            'base_unit_name' => strtolower($validated['base_unit_name'] ?? null),
            'base_unit_value' => $validated['base_unit_value'] ?? null,
            'tax_type_id' => $validated['tax_type_id'] ?? null,
            'description' => $validated['description'] ?? null,
            'applicable_tax' => $validated['applicable_tax'] ?? 0,
            'is_variant_product' => $validated['is_variant_product'],
            'article_number' => $validated['article_number'] ?? null,
            'book_number' => $validated['book_number'] ?? null,
            'barcode' => $validated['barcode'] ?? null,
        ]);

        // ----------------------------
        // ✅ Prices
        // ----------------------------
        if (!empty($validated['prices'])) {
            foreach ($validated['prices'] as $p) {
                ProductPrice::create([
                    'customer_type_id' => $p['customer_type_id'],
                    'product_id' => $product->id,
                    'price' => $p['price'],
                    'effective_from' => $p['effective_from'] ?? null,
                    'effective_to' => $p['effective_to'] ?? null,
                ]);
            }
        }

        // ----------------------------
        // ✅ Product Images
        // ----------------------------
        if ($request->hasFile('image') && strtolower($productType->name) !== 'catalogue') {
            $imageFile = $request->file('image');
            $path = $imageFile->store('products', 'public');
            $product->images()->create([
                'image_url' => $path,
                'display_order' => 0,
                'is_primary' => true,
            ]);
        }
        // ----------------------------
        // ✅ PRODUCT TYPE HANDLING
        // ----------------------------
        if (strtolower($productType->name) === 'variable' && $validated['is_variant_product']) {
            // 🔹 Variable product logic (unchanged)
            $variants = [];
            if (!empty($validated['variants'])) {
                foreach ($validated['variants'] as $v) {
                    $variantValue = VariantValue::find($v['variant_value_id']);
                    $autoSku = strtoupper($product->sku_prefix . '-' . Str::slug($variantValue->value ?? 'VARIANT', '-'));
                    $variant = ProductVariant::create([
                        'product_id' => $product->id,
                        'variant_value_id' => $v['variant_value_id'],
                        'sku' => $autoSku,
                        'is_active' => true,
                    ]);
                    Inventory::create([
                        'variant_id' => $variant->id,
                        'current_stock' => $v['quantity'] ?? 0,
                        'low_stock_threshold' => 5,
                        'reorder_level' => 10,
                        'last_restocked' => now(),
                    ]);
                    $variants[] = [
                        'model' => $variant,
                        'quantity' => $v['quantity'] ?? 0,
                    ];
                }
            }

            $prefix = 'B' . now()->format('md');
            $countToday = ProductBatch::whereDate('created_at', today())->count() + 1;
            $batchNumber = strtoupper($prefix . '-' . str_pad($countToday, 3, '0', STR_PAD_LEFT));
            $productBatch = ProductBatch::create([
                'product_id' => $product->id,
                'batch_number' => $batchNumber,
                'has_variation' => true,
                'warehouse_location' => $validated['warehouse_location'] ?? null,
                'rack_number' => $validated['rack_number'] ?? null,
                'lot_number' => $validated['lot_number'] ?? null,
                'manufacture_date' => null,
                'expiry_date' => null,
                'received_by' => auth()->id(),
                'received_date' => now(),
                'status' => 'active',
                'remarks' => null,
            ]);
            foreach ($variants as $item) {
                BatchVariant::create([
                    'product_batch_id' => $productBatch->id,
                    'variant_id' => $item['model']->id,
                    'quantity' => $item['quantity'],
                    'base_price' => $validated['base_price'] ?? null,
                    'selling_price' => null,
                    'applicable_tax' => $validated['applicable_tax'] ?? 0,
                ]);
            }
        } elseif (strtolower($productType->name) === 'catalogue') {
            // 🔹 catalogue product logic
            if (!empty($validated['articles'])) {
                if (!empty($validated['articles'])) {
                    foreach ($validated['articles'] as $index => $articleData) {
                        $article = CatalogProductArticle::create([
                            'product_id' => $product->id,
                            'article_number' => $articleData['article_number'],
                            'is_active' => true,
                        ]);
                        // ✅ EXACTLY ONE IMAGE PER ARTICLE
                        if ($request->hasFile("articles.$index.image")) {
                            $imageFile = $request->file("articles.$index.image");
                            $path = $imageFile->store('products', 'public');
                            $article->images()->create([
                                'image_url' => $path,
                                'display_order' => 0,
                                'is_primary' => true,
                            ]);
                        }
                        // ✅ Lots
                        foreach ($articleData['lots'] ?? [] as $lotData) {
                            CatalogProductArticleLot::create([
                                'article_id' => $article->id,
                                'lot_number' => $lotData['lot_number'],
                                'quantity' => $lotData['quantity'],
                                'warehouse_location' => $lotData['warehouse_location'] ?? null,
                                'rack_number' => $lotData['rack_number'] ?? null,
                                'supplier_id' => $lotData['supplier_id'] ?? $product->supplier_id,
                                'is_active' => true,
                            ]);
                        }
                    }
                }
            }
            if (!empty($validated['shape_id'])) {
                CatalogueProductAttribute::create([
                    'product_id' => $product->id,
                    'attributable_id' => $validated['shape_id'],
                    'attributable_type' => CatalogueShape::class,
                ]);
            }
            if (!empty($validated['color_id'])) {
                CatalogueProductAttribute::create([
                    'product_id' => $product->id,
                    'attributable_id' => $validated['color_id'],
                    'attributable_type' => CatalogueColor::class,
                ]);
            }
        } else {
            // 🔹 Non-variant / single product logic
            $autoSku = strtoupper($product->sku_prefix);
            $variant = ProductVariant::create([
                'product_id' => $product->id,
                'variant_value_id' => null,
                'sku' => $autoSku,
                'is_active' => true,
            ]);

            Inventory::create([
                'variant_id' => $variant->id,
                'current_stock' => $validated['quantity'] ?? 0,
                'low_stock_threshold' => 5,
                'reorder_level' => 10,
                'last_restocked' => now(),
            ]);

            $prefix = 'B' . now()->format('md');
            $countToday = ProductBatch::whereDate('created_at', today())->count() + 1;
            $batchNumber = strtoupper($prefix . '-' . str_pad($countToday, 3, '0', STR_PAD_LEFT));

            ProductBatch::create([
                'product_id' => $product->id,
                'batch_number' => $batchNumber,
                'has_variation' => false,
                'manufacture_date' => null,
                'expiry_date' => null,
                'quantity' => $validated['quantity'] ?? 0,
                'warehouse_location' => $validated['warehouse_location'] ?? null,
                'rack_number' => $validated['rack_number'] ?? null,
                'base_price' => $validated['base_price'] ?? null,
                'lot_number' => $validated['lot_number'] ?? null,
            ]);
        }

        DB::commit();

        return $this->formatResponse($product->id, 'Product Created Successfully');
    }


    // public function store(Request $request)
    // {
    //     $validated = $request->validate([
    //         // Product fields
    //         'name' => 'required|string|max:255',
    //         'sku_prefix' => 'nullable|string|max:100|unique:products,sku_prefix',
    //         'product_type' => 'required|string',
    //         'category_id' => 'required|exists:categories,id',
    //         'brand_id' => 'nullable|exists:brands,id',
    //         'supplier_id' => 'nullable|exists:suppliers,id',
    //         // 🔹 Unit handling
    //         'unit' => 'nullable|string|max:100',
    //         'unit_value' => 'nullable|string|max:100',

    //         // ✅ Optional base unit
    //         'base_unit_name' => 'nullable|string|max:100',
    //         'base_unit_value' => 'nullable|numeric|min:0',

    //         'tax_type_id' => 'nullable|exists:tax_types,id',
    //         'description' => 'nullable|string',
    //         'applicable_tax' => 'nullable|numeric|min:0',
    //         'is_variant_product' => 'required|boolean',
    //         'article_number' => 'nullable|string|max:100',
    //         'book_number' => 'nullable|string|max:100',
    //         'barcode' => 'nullable|string|max:100',
    //         // Non-variant specific
    //         'quantity' => 'nullable|integer|min:0',
    //         // Batch fields
    //         'warehouse_location' => 'nullable|string|max:100',
    //         'rack_number' => 'nullable|string|max:100',
    //         'base_price' => 'nullable|numeric|min:0',
    //         'lot_number' => 'nullable|string|max:100',
    //         // Pricing
    //         'prices' => 'nullable|array',
    //         'prices.*.customer_type_id' => 'required_with:prices|exists:customer_types,id',
    //         'prices.*.price' => 'required_with:prices|numeric|min:0',
    //         'prices.*.effective_from' => 'nullable|date',
    //         'prices.*.effective_to' => 'nullable|date|after_or_equal:prices.*.effective_from',

    //         // Variants
    //         // Variants
    //         'variants' => 'required_if:is_variant_product,true|array',
    //         'variants.*.variant_value_id' => 'required_with:variants|exists:variant_values,id',
    //         'variants.*.sku' => 'nullable|string|unique:product_variants,sku',
    //         'variants.*.quantity' => 'nullable|integer|min:0',

    //         // 'images' => 'nullable|array',
    //         'image' => 'nullable|image|mimes:jpeg,png,jpg,webp|max:2048',
    //     ]);
    //     // Log::info('Validated Array:', $validated);

    //     DB::beginTransaction();
    //     // ✅ Product type
    //     $productTypeName = ucfirst(string: trim($validated['product_type']));
    //     $productType = ProductType::firstOrCreate(
    //         ['name' => $productTypeName],
    //         ['description' => null]
    //     );

    //     // // ✅ Tax type
    //     // $taxTypeName = ucfirst(trim($validated['tax_type'] ?? ''));
    //     // $taxType = TaxType::firstOrCreate(
    //     //     ['name' => $taxTypeName],
    //     //     ['rate' => 0]
    //     // );

    //     // ✅ Normalize and find/create the main unit (always lowercase)
    //     $unit = null;
    //     if (!empty($validated['unit'])) {
    //         $unitName = strtolower(trim($validated['unit']));
    //         $unit = Unit::firstOrCreate(
    //             ['name' => $unitName],
    //             ['abbreviation' => substr($unitName, 0, 5)]
    //         );
    //     }

    //     // ---------------------------------------------
    //     // 🔹 Generate category-based SKU prefix
    //     // ---------------------------------------------
    //     if (empty($validated['sku_prefix'])) {
    //         $category = Category::find($validated['category_id']);
    //         $categoryName = strtoupper($category->name); // e.g., 'ELEC' from 'Electronics'
    //         // Find the last product in this category
    //         $lastProduct = Product::where('category_id', $category->id)
    //             ->whereNotNull('sku_prefix')
    //             ->orderBy('id', 'desc')
    //             ->first();
    //         // Extract the numeric part if exists, otherwise start from 1
    //         if ($lastProduct && preg_match('/-(\d+)$/', $lastProduct->sku_prefix, $matches)) {
    //             $nextNumber = (int) $matches[1] + 1;
    //         } else {
    //             $nextNumber = 1;
    //         }
    //         $skuPrefix = $categoryName . '-' . str_pad($nextNumber, 3, '0', STR_PAD_LEFT);
    //     } else {
    //         $skuPrefix = strtoupper(trim($validated['sku_prefix']));
    //     }
    //     // ----------------------------
    //     // ✅ CREATE PRODUCT
    //     // ----------------------------
    //     $product = Product::create([
    //         'name' => $validated['name'],
    //         'sku_prefix' => $skuPrefix,
    //         'product_type_id' => $productType->id,
    //         'category_id' => $validated['category_id'],
    //         'brand_id' => $validated['brand_id'] ?? null,
    //         'supplier_id' => $validated['supplier_id'] ?? null,
    //         'unit_id' => $unit->id ?? null,
    //         'unit_value' => $validated['unit_value'] ?? null,
    //         'base_unit_name' => strtolower($validated['base_unit_name'] ?? null),
    //         'base_unit_value' => $validated['base_unit_value'] ?? null,
    //         'tax_type_id' => $validated['tax_type_id'] ?? null,
    //         'description' => $validated['description'] ?? null,
    //         'applicable_tax' => $validated['applicable_tax'] ?? 0,
    //         'is_variant_product' => $validated['is_variant_product'],
    //         'article_number' => $validated['article_number'] ?? null,
    //         'book_number' => $validated['book_number'] ?? null,
    //         'barcode' => $validated['barcode'] ?? null,
    //     ]);
    //     // Log::info('Created product:', $product->toArray());

    //     // ----------------------------
    //     // ✅ Prices
    //     // ----------------------------
    //     if (!empty($validated['prices'])) {
    //         foreach ($validated['prices'] as $p) {
    //             ProductPrice::create([
    //                 'customer_type_id' => $p['customer_type_id'],
    //                 'product_id' => $product->id,
    //                 'price' => $p['price'],
    //                 'effective_from' => $p['effective_from'] ?? null,
    //                 'effective_to' => $p['effective_to'] ?? null,
    //             ]);
    //         }
    //     }

    //     // ----------------------------
    //     // ✅ Product Images
    //     // ----------------------------
    //     if ($request->hasFile('image')) {
    //         $imageFile = $request->file('image');
    //         $path = $imageFile->store('products', 'public');

    //         $product->images()->create([
    //             'image_url' => $path,
    //             'display_order' => 0,
    //             'is_primary' => true,
    //         ]);
    //     }


    //     // ----------------------------
    //     // ✅ VARIANT HANDLING
    //     // ----------------------------
    //     if ($validated['is_variant_product']) {
    //         // 🔹 Step 1: Create all product variants first
    //         $variants = [];
    //         if (!empty($validated['variants'])) {
    //             foreach ($validated['variants'] as $index => $v) {
    //                 $variantValue = VariantValue::find($v['variant_value_id']);
    //                 $basePrefix = $product->sku_prefix;
    //                 $variantSlug = strtoupper(Str::slug($variantValue->value ?? 'VARIANT', '-'));
    //                 $autoSku = "{$basePrefix}-{$variantSlug}";

    //                 $variant = ProductVariant::create([
    //                     'product_id' => $product->id,
    //                     'variant_value_id' => $v['variant_value_id'],
    //                     'sku' => $autoSku,
    //                     'is_active' => true,
    //                 ]);

    //                 // Create inventory entry
    //                 Inventory::create([
    //                     'variant_id' => $variant->id,
    //                     'current_stock' => $v['quantity'] ?? 0,
    //                     'low_stock_threshold' => 5,
    //                     'reorder_level' => 10,
    //                     'last_restocked' => now(),
    //                 ]);

    //                 $variants[] = [
    //                     'model' => $variant,
    //                     'quantity' => $v['quantity'] ?? 0,
    //                 ];
    //             }
    //         }

    //         // 🔹Step 2: Create ONE ProductBatch for the product
    //         $prefix = 'B' . now()->format('md');
    //         $countToday = ProductBatch::whereDate('created_at', today())->count() + 1;
    //         $batchNumber = strtoupper($prefix . '-' . str_pad($countToday, 3, '0', STR_PAD_LEFT));

    //         $productBatch = ProductBatch::create([
    //             'product_id' => $product->id,
    //             'batch_number' => $batchNumber,
    //             'has_variation' => true, // ✅ important flag
    //             'warehouse_location' => $validated['warehouse_location'] ?? null,
    //             'rack_number' => $validated['rack_number'] ?? null,
    //             'lot_number' => $validated['lot_number'] ?? null,
    //             'manufacture_date' => null,
    //             'expiry_date' => null,
    //             // 'supplier_id' => $validated['supplier_id'] ?? null,
    //             'received_by' => auth()->id(),
    //             'received_date' => now(),
    //             'status' => 'active',
    //             'remarks' => null,
    //         ]);

    //         // 🔹 Step 3: Create BatchVariant rows for each variant
    //         foreach ($variants as $item) {
    //             BatchVariant::create([
    //                 'product_batch_id' => $productBatch->id,
    //                 'variant_id' => $item['model']->id,
    //                 'quantity' => $item['quantity'],
    //                 'base_price' => $validated['base_price'] ?? null,
    //                 'selling_price' => null,
    //                 'applicable_tax' => $validated['applicable_tax'] ?? 0,
    //             ]);
    //         }

    //     } else {
    //         // ----------------------------
    //         // 🔹 Non-variant product
    //         // ----------------------------
    //         $basePrefix = $product->sku_prefix;
    //         $autoSku = strtoupper($basePrefix);

    //         // Default variant entry (for consistency)
    //         $variant = ProductVariant::create([
    //             'product_id' => $product->id,
    //             'variant_value_id' => null,
    //             'sku' => $autoSku,
    //             'is_active' => true,
    //         ]);
    //         Inventory::create([
    //             'variant_id' => $variant->id,
    //             'current_stock' => $validated['quantity'] ?? 0,
    //             'low_stock_threshold' => 5,
    //             'reorder_level' => 10,
    //             'last_restocked' => now(),
    //         ]);
    //         // Single batch record for simple product
    //         $prefix = 'B' . now()->format('md');
    //         $countToday = ProductBatch::whereDate('created_at', today())->count() + 1;
    //         $batchNumber = strtoupper($prefix . '-' . str_pad($countToday, 3, '0', STR_PAD_LEFT));
    //         ProductBatch::create([
    //             'product_id' => $product->id,
    //             'batch_number' => $batchNumber,
    //             'has_variation' => false, // ✅ simple product
    //             'manufacture_date' => null,
    //             'expiry_date' => null,
    //             'quantity' => $validated['quantity'] ?? 0,
    //             // 'supplier_id' => $validated['supplier_id'] ?? null,
    //             'warehouse_location' => $validated['warehouse_location'] ?? null,
    //             'rack_number' => $validated['rack_number'] ?? null,
    //             'base_price' => $validated['base_price'] ?? null,
    //             'lot_number' => $validated['lot_number'] ?? null,

    //         ]);
    //     }

    //     DB::commit();

    //     return $this->formatResponse($product->id, 'Product Created Successfully');
    // }

    /**
     * Display the specified resource.
     */
    //

    // public function show($id, $message = null): JsonResponse
    // {
    //     $product = Product::with([
    //         'brand:id,name',
    //         'category:id,name',
    //         'unit:id,name',
    //         'type:id,name',
    //         'taxType:id,name,rate',
    //         'prices.customerType:id,name,discount_rate',
    //         'images:id,imageable_id,imageable_type,image_url,is_primary,display_order',
    //         // ✅ Catalogue
    //         'articles' => function ($q) {
    //             $q->select('id', 'product_id', 'article_number', 'is_active')
    //                 ->where('is_active', true)
    //                 ->with([
    //                         'primaryImage:id,imageable_id,imageable_type,image_url,is_primary',
    //                         'lots' => function ($lq) {
    //                             $lq->where('is_active', true);
    //                         },
    //                     ]);
    //         },
    //         'variants' => function ($query) {
    //             $query->select('id', 'product_id', 'variant_value_id', 'sku', 'is_active')
    //                 ->with([
    //                         'value:id,attribute_id,value',
    //                         'value.attribute:id,name',
    //                         'inventory:id,variant_id,current_stock,low_stock_threshold,reorder_level,last_restocked',
    //                     ]);
    //         },
    //         'batches' => function ($query) {
    //             $query->select(
    //                 'id',
    //                 'product_id',
    //                 'batch_number',
    //                 'has_variation',
    //                 'warehouse_location',
    //                 'rack_number',
    //                 'lot_number',
    //                 'manufacture_date',
    //                 'expiry_date',
    //                 'created_at',
    //                 'quantity',
    //                 'base_price',
    //                 'purchase_price'
    //             )->with([
    //                         'batchVariants' => function ($q) {
    //                             $q->select(
    //                                 'id',
    //                                 'product_batch_id',
    //                                 'variant_id',
    //                                 'quantity',
    //                                 'base_price'
    //                             );
    //                         },
    //                     ]);
    //         },
    //     ])
    //         ->select([
    //                 'id',
    //                 'name',
    //                 'sku_prefix',
    //                 'product_type_id',
    //                 'category_id',
    //                 'brand_id',
    //                 'unit_id',
    //                 'supplier_id',
    //                 'base_unit_name',
    //                 'base_unit_value',
    //                 'description',
    //                 'tax_type_id',
    //                 'applicable_tax',
    //                 'article_number',
    //                 'book_number',
    //                 'is_variant_product',
    //                 'barcode',
    //             ])
    //         ->findOrFail($id);

    //     // --------------------------------------
    //     // ✅ Product Base Info
    //     // --------------------------------------
    //     $data = [
    //         'product_id' => $product->id,
    //         'name' => $product->name,
    //         'sku' => $product->sku_prefix ?? 'N/A',
    //         'description' => $product->description,
    //         'barcode' => $product->barcode,
    //         'is_variant_product' => $product->is_variant_product,
    //         'applicable_tax' => (float) $product->applicable_tax,
    //         'brand' => optional($product->brand)->name,
    //         'supplier' => optional($product->supplier)->name,
    //         'category' => optional($product->category)->name,
    //         'unit' => optional($product->unit)->name,
    //         'base_unit_name' => $product->base_unit_name ?? null,
    //         'base_unit_value' => $product->base_unit_value ?? null,
    //         'type' => optional($product->type)->name,
    //         'tax_type' => optional($product->taxType)->name,
    //         'tax_rate' => optional($product->taxType)->rate,
    //     ];

    //     // 🔹 Prices
    //     $data['prices'] = $product->prices->map(fn($price) => [
    //         'customer_type_id' => optional($price->customerType)->id,
    //         'customer_type' => optional($price->customerType)->name,
    //         'discount_rate' => optional($price->customerType)->discount_rate,
    //         'price' => $price->price,
    //     ]);

    //     // 🔹 Images
    //     $data['images'] = $product->images->map(fn($img) => [
    //         'image_url' => asset('storage/' . $img->image_url),
    //         'is_primary' => $img->is_primary,
    //         'display_order' => $img->display_order,
    //     ]);
    //     $primary = $product->images->firstWhere('is_primary', true) ?? $product->images->first();
    //     $data['primary_image'] = $primary ? asset('storage/' . $primary->image_url) : null;

    //     // =======================================
    //     // ✅ Variants (same pattern as before)
    //     // =======================================
    //     $productType = strtolower(optional($product->type)->name);
    //     if ($product->is_variant_product && $productType === 'variable') {
    //         $data['variants'] = $product->variants->map(function ($variant) {
    //             return [
    //                 'variant_id' => $variant->id,
    //                 'sku' => $variant->sku,
    //                 'is_active' => $variant->is_active,
    //                 'attribute' => optional(optional($variant->value)->attribute)->name,
    //                 'attribute_id' => optional(optional($variant->value)->attribute)->id,
    //                 'value' => optional($variant->value)->value,
    //                 'variant_value_id' => optional($variant->value)->id,
    //                 'quantity' => $variant->inventory->current_stock ?? 0,
    //             ];
    //         });
    //     }else{
    //     }
    //     // =======================================
    //     // ✅ Batches (product-level, old shape)
    //     // =======================================
    //     $batches = collect();

    //     foreach ($product->batches as $batch) {
    //         if ($batch->has_variation) {
    //             // 🔹 Combine all batch variant quantities for this batch
    //             $totalQty = $batch->batchVariants->sum('quantity');
    //             $avgPrice = $batch->batchVariants->avg('base_price');

    //             $batches->push([
    //                 'batch_id' => $batch->id,
    //                 'variant_id' => null, // Not needed now
    //                 'batch_number' => $batch->batch_number,
    //                 'quantity' => $totalQty ?? 0,
    //                 'manufacture_date' => $batch->manufacture_date,
    //                 'expiry_date' => $batch->expiry_date,
    //                 'warehouse_location' => $batch->warehouse_location,
    //                 'rack_number' => $batch->rack_number,
    //                 'base_price' => $avgPrice ?? $batch->base_price,
    //                 'purchase_price' => $avgPrice ?? $batch->purchase_price,
    //                 'lot_number' => $batch->lot_number,
    //                 'created_at' => $batch->created_at,
    //             ]);
    //         } else {
    //             // 🔹 Non-variant batch as is
    //             $batches->push([
    //                 'batch_id' => $batch->id,
    //                 'variant_id' => null,
    //                 'batch_number' => $batch->batch_number,
    //                 'quantity' => $batch->quantity ?? 0,
    //                 'manufacture_date' => $batch->manufacture_date,
    //                 'expiry_date' => $batch->expiry_date,
    //                 'warehouse_location' => $batch->warehouse_location,
    //                 'rack_number' => $batch->rack_number,
    //                 'base_price' => $batch->base_price,
    //                 'purchase_price' => $batch->purchase_price,
    //                 'lot_number' => $batch->lot_number,
    //                 'created_at' => $batch->created_at,
    //             ]);
    //         }
    //     }

    //     $data['batches'] = $batches->values();
    //     // =======================================
    //     // ✅ Inventory Summary (same shape)
    //     // =======================================
    //     if ($product->is_variant_product) {
    //         $inventories = $product->variants->pluck('inventory')->filter();
    //         $data['inventory'] = [
    //             'total_current_stock' => $inventories->sum('current_stock'),
    //             'total_low_stock_threshold' => $inventories->max('low_stock_threshold'),
    //             'total_reorder_level' => $inventories->max('reorder_level'),
    //             'total_batches' => $batches->count(),
    //             'last_restocked' => $inventories
    //                 ->pluck('last_restocked')
    //                 ->filter()
    //                 ->sortDesc()
    //                 ->first(),
    //         ];
    //     } else {
    //         $variant = $product->variants->first();
    //         $inventory = $variant?->inventory;
    //         $data['inventory'] = [
    //             'total_current_stock' => $inventory?->current_stock ?? 0,
    //             'total_low_stock_threshold' => $inventory?->low_stock_threshold ?? 0,
    //             'total_reorder_level' => $inventory?->reorder_level ?? 0,
    //             'total_batches' => $batches->count(),
    //             'last_restocked' => $inventory?->last_restocked,
    //         ];
    //     }

    //     // ✅ Unified Response
    //     return response()->json([
    //         'success' => true,
    //         'message' => $message ?? 'Product details fetched successfully',
    //         'data' => $data,
    //         'errors' => null,
    //     ]);
    // }
    public function show($id, $message = null): JsonResponse
    {
        $product = Product::with([
            'brand:id,name',
            'category:id,name',
            'unit:id,name',
            'type:id,name',
            'taxType:id,name,rate',
            'prices.customerType:id,name,discount_rate',
            // 🔹 Product-level images (single / variable)
            'images:id,imageable_id,imageable_type,image_url,display_order,created_at',
            // 🔹 Catalogue articles
            'articles' => function ($q) {
                $q->select('id', 'product_id', 'article_number', 'is_active')
                    ->where('is_active', true)
                    ->with([
                        'images:id,imageable_id,imageable_type,image_url,created_at',
                        'lots' => fn($lq) => $lq->where('is_active', true),
                    ]);
            },
            'colors:name',
            'shapes:name',
            // 🔹 Variants
            'variants' => function ($q) {
                $q->select('id', 'product_id', 'variant_value_id', 'sku', 'is_active')
                    ->with([
                        'value:id,attribute_id,value',
                        'value.attribute:id,name',
                        'inventory:id,variant_id,current_stock,low_stock_threshold,reorder_level,last_restocked',
                    ]);
            },
            // 🔹 Legacy batches (unchanged)
            'batches' => function ($q) {
                $q->select(
                    'id',
                    'product_id',
                    'batch_number',
                    'has_variation',
                    'warehouse_location',
                    'rack_number',
                    'lot_number',
                    'manufacture_date',
                    'expiry_date',
                    'created_at',
                    'quantity',
                    'base_price',
                    'purchase_price'
                )->with([
                            'batchVariants:id,product_batch_id,variant_id,quantity,base_price',
                        ]);
            },
        ])
            ->select([
                'id',
                'name',
                'sku_prefix',
                'product_type_id',
                'category_id',
                'brand_id',
                'unit_id',
                'supplier_id',
                'base_unit_name',
                'base_unit_value',
                'description',
                'tax_type_id',
                'applicable_tax',
                'article_number',
                'book_number',
                'is_variant_product',
                'barcode',
            ])
            ->findOrFail($id);
        $productType = strtolower(optional($product->type)->name);
        // =====================================================
        // ✅ Base Product Info
        // =====================================================
        $data = [
            'product_id' => $product->id,
            'name' => $product->name,
            'sku' => $product->sku_prefix ?? 'N/A',
            'description' => $product->description,
            'barcode' => $product->barcode,
            'is_variant_product' => $product->is_variant_product,
            'applicable_tax' => (float) $product->applicable_tax,
            'brand' => optional($product->brand)->name,
            'supplier' => optional($product->supplier)->name,
            'category' => optional($product->category)->name,
            'unit' => optional($product->unit)->name,
            'base_unit_name' => $product->base_unit_name,
            'base_unit_value' => $product->base_unit_value,
            'type' => optional($product->type)->name,
            'tax_type' => optional($product->taxType)->name,
            'tax_rate' => optional($product->taxType)->rate,
            'shape' => optional($product->shapes->first())->name, // first shape only
            'color' => optional($product->colors->first())->name, // first color only
        ];

        // =====================================================
        // 🔹 Prices (unchanged)
        // =====================================================
        $data['prices'] = $product->prices->map(fn($price) => [
            'customer_type_id' => optional($price->customerType)->id,
            'customer_type' => optional($price->customerType)->name,
            'discount_rate' => optional($price->customerType)->discount_rate,
            'price' => $price->price,
        ]);
        // =====================================================
        // 🔹 Images (FIXED & TYPE-AWARE)
        // =====================================================
        if ($productType === 'catalogue') {
            // Collect one image per article
            $articleImages = $product->articles
                ->map(fn($article) => $article->images->first())
                ->filter()
                ->sortBy('created_at')
                ->values();
            $data['images'] = $articleImages->map(fn($img) => [
                'image_url' => asset('storage/' . $img->image_url),
                'display_order' => 0,
            ]);
            // Latest article image = primary image
            $latestImage = $articleImages->last();
            $data['primary_image'] = $latestImage
                ? asset('storage/' . $latestImage->image_url)
                : null;
        } else {
            // Single / Variable products (existing behavior)
            $data['images'] = $product->images->map(fn($img) => [
                'image_url' => asset('storage/' . $img->image_url),
                'display_order' => $img->display_order,
            ]);

            $primary = $product->images
                ->sortBy('created_at')
                ->last();

            $data['primary_image'] = $primary
                ? asset('storage/' . $primary->image_url)
                : null;
        }
        // =====================================================
        // ✅ Variants / Catalogue switch
        // =====================================================
        if ($product->is_variant_product && $productType === 'variable') {
            $data['is_catalogue_product'] = false;
            $data['variants'] = $product->variants->map(function ($variant) {
                return [
                    'variant_id' => $variant->id,
                    'sku' => $variant->sku,
                    'is_active' => $variant->is_active,
                    'attribute' => optional(optional($variant->value)->attribute)->name,
                    'attribute_id' => optional(optional($variant->value)->attribute)->id,
                    'value' => optional($variant->value)->value,
                    'variant_value_id' => optional($variant->value)->id,
                    'quantity' => $variant->inventory->current_stock ?? 0,
                ];
            });
        } elseif ($productType === 'catalogue') {
            $data['is_catalogue_product'] = true;
            $data['articles'] = $product->articles->map(function ($article) {
                return [
                    'article_id' => $article->id,
                    'article_number' => $article->article_number,
                    'is_active' => $article->is_active,
                    'current_stock' => $article->lots->sum('quantity'),
                    'image' => optional(
                        $article->images->first(),
                        fn($img) => asset('storage/' . $img->image_url)
                    ),
                    'lots' => $article->lots->map(function ($lot) {
                        return [
                            'lot_number' => $lot->lot_number,
                            'quantity' => $lot->quantity,
                            'warehouse_location' => $lot->warehouse_location,
                            'rack_number' => $lot->rack_number,
                        ];
                    }),
                ];
            });
        }

        // =====================================================
        // ✅ Inventory Summary (Type Aware)
        // =====================================================
        if ($productType === 'catalogue') {

            $lots = $product->articles->flatMap(fn($a) => $a->lots);

            $data['inventory'] = [
                'total_current_stock' => $lots->sum('quantity'),
                'total_batches' => $lots->count(),
            ];

        } elseif ($product->is_variant_product) {

            $inventories = $product->variants->pluck('inventory')->filter();

            $data['inventory'] = [
                'total_current_stock' => $inventories->sum('current_stock'),
                'total_low_stock_threshold' => $inventories->max('low_stock_threshold'),
                'total_reorder_level' => $inventories->max('reorder_level'),
                'total_batches' => $product->batches->count(),
                'last_restocked' => $inventories->pluck('last_restocked')->filter()->sortDesc()->first(),
            ];

        } else {

            $inventory = $product->variants->first()?->inventory;

            $data['inventory'] = [
                'total_current_stock' => $inventory?->current_stock ?? 0,
                'total_low_stock_threshold' => $inventory?->low_stock_threshold ?? 0,
                'total_reorder_level' => $inventory?->reorder_level ?? 0,
                'total_batches' => $product->batches->count(),
                'last_restocked' => $inventory?->last_restocked,
            ];
        }

        return response()->json([
            'success' => true,
            'message' => $message ?? 'Product details fetched successfully',
            'data' => $data,
            'errors' => null,
        ]);
    }


    /**
     * Show the form for editing the specified resource.
     */
    public function edit(Product $product)
    {
        //
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(Request $request, $id)
    {
        $product = Product::findOrFail($id);

        $validated = $request->validate([
            // Product info only
            'name' => 'sometimes|string|max:255',
            'sku_prefix' => [
                'sometimes',
                'nullable',
                'string',
                'max:100',
                Rule::unique('products', 'sku_prefix')->ignore($product->id),
            ],
            'product_type' => 'sometimes|string',
            'category_id' => 'sometimes|exists:categories,id',
            'brand_id' => 'sometimes|nullable|exists:brands,id',
            'unit' => 'sometimes|nullable|string|max:100',
            'unit_value' => 'sometimes|nullable|string',
            // ✅ Optional base unit
            'base_unit_name' => 'sometimes|nullable|string|max:100',
            'base_unit_value' => 'sometimes|nullable|numeric|min:0.0001',

            'tax_type_id' => 'sometimes|nullable|exists:tax_types,id',
            'description' => 'sometimes|nullable|string',
            'applicable_tax' => 'sometimes|nullable|numeric|min:0',
            'is_variant_product' => 'sometimes|boolean',
            'article_number' => 'sometimes|nullable|string|max:100',
            'book_number' => 'sometimes|nullable|string|max:100',
            'barcode' => 'sometimes|nullable|string|max:100',
            // Pricing
            'prices' => 'sometimes|nullable|array',
            'prices.*.customer_type_id' => 'required_with:prices|exists:customer_types,id',
            'prices.*.price' => 'required_with:prices|numeric|min:0',
            'prices.*.effective_from' => 'sometimes|nullable|date',
            'prices.*.effective_to' => 'sometimes|nullable|date|after_or_equal:prices.*.effective_from',
            // Images
            'images' => 'sometimes|nullable|array',
            'images.*' => 'sometimes|nullable|image|mimes:jpeg,png,jpg,webp|max:2048',
            // Variants
            'variants' => 'sometimes|array',
            'variants.*.id' => 'sometimes|nullable|exists:product_variants,id',
            'variants.*.variant_value_id' => 'required_without:variants.*.id|exists:variant_values,id',
            'variants.*.is_active' => 'sometimes|boolean',
        ]);
        DB::beginTransaction();
        /** -----------------------------
         * ✅ Handle related entities
         * ----------------------------- */
        if (!empty($validated['product_type'])) {
            $type = ProductType::firstOrCreate(
                ['name' => ucfirst(trim($validated['product_type']))],
                ['description' => null]
            );
            $validated['product_type_id'] = $type->id;
        }
        $unit = null;
        // ✅ Normalize and find/create the main unit (always lowercase)
        if (!empty($validated['unit'])) {
            $unitName = strtolower(trim($validated['unit']));
            $unit = Unit::firstOrCreate(
                ['name' => $unitName],
                ['abbreviation' => substr($unitName, 0, 5)]
            );
        }

        /** -----------------------------
         * ✅ Update product itself
         * ----------------------------- */
        $product->update([
            'name' => $validated['name'] ?? $product->name,
            'sku_prefix' => $validated['sku_prefix'] ?? $product->sku_prefix,
            'product_type_id' => $validated['product_type_id'] ?? $product->product_type_id,
            'category_id' => $validated['category_id'] ?? $product->category_id,
            'brand_id' => $validated['brand_id'] ?? $product->brand_id,
            'unit_id' => $unit->id ?? $product->unit_id,
            'unit_value' => $validated['unit_value'] ?? $product->unit_value,
            'base_unit_name' => $validated['base_unit_name'] ?? $product->base_unit_name,
            'base_unit_value' => $validated['base_unit_value'] ?? $product->base_unit_value,
            'tax_type_id' => $validated['tax_type_id'] ?? $product->tax_type_id,
            'description' => $validated['description'] ?? $product->description,
            'applicable_tax' => $validated['applicable_tax'] ?? $product->applicable_tax,
            'is_variant_product' => $validated['is_variant_product'] ?? $product->is_variant_product,
            'article_number' => $validated['article_number'] ?? $product->article_number,
            'book_number' => $validated['book_number'] ?? $product->book_number,
            'barcode' => $validated['barcode'] ?? $product->barcode,
        ]);

        /** -----------------------------
         * ✅ Handle Variants (update or add new)
         * ----------------------------- */
        if (!empty($validated['variants'])) {
            foreach ($validated['variants'] as $v) {
                $variant = null;
                if (!empty($v['id'])) {
                    // 🔹 Update existing variant (only name or active state)
                    $variant = ProductVariant::find($v['id']);
                    if ($variant) {
                        $variant->update([
                            'variant_value_id' => $v['variant_value_id'] ?? $variant->variant_value_id,
                            'is_active' => $v['is_active'] ?? $variant->is_active,
                        ]);
                    }
                } else {
                    // 🔹 Create new variant
                    $variantValue = VariantValue::find($v['variant_value_id']);
                    $autoSku = strtoupper(($product->sku_prefix ?? 'PRD') . '-' . Str::slug($variantValue->value, '-'));
                    $variant = ProductVariant::create([
                        'product_id' => $product->id,
                        'variant_value_id' => $v['variant_value_id'],
                        'sku' => $autoSku,
                        'is_active' => $v['is_active'] ?? true,
                    ]);
                }
            }
        }

        /** -----------------------------
         * ✅ Handle prices
         * ----------------------------- */
        if (!empty($validated['prices'])) {
            foreach ($validated['prices'] as $p) {
                ProductPrice::updateOrCreate(
                    [
                        'product_id' => $product->id,
                        'customer_type_id' => $p['customer_type_id'],
                    ],
                    [
                        'price' => $p['price'],
                        'effective_from' => $p['effective_from'] ?? null,
                        'effective_to' => $p['effective_to'] ?? null,
                    ]
                );
            }
        }

        /** -----------------------------
         * ✅ Handle images
         * ----------------------------- */
        if ($request->hasFile('images')) {
            foreach ($request->file('images') as $i => $imageFile) {
                $path = $imageFile->store('products', 'public');
                // $fullUrl = asset('storage/'.$path);
                ProductImage::create([
                    'product_id' => $product->id,
                    'image_url' => $path,
                    'display_order' => $i,
                    'is_primary' => $i === 0,
                ]);
            }
        } elseif (!empty($validated['images'])) {
            foreach ($validated['images'] as $i => $imagePath) {
                ProductImage::create([
                    'product_id' => $product->id,
                    'image_url' => asset($imagePath),
                    'display_order' => $i,
                    'is_primary' => $i === 0,
                ]);
            }
        }

        DB::commit();
        return $this->formatResponse($product->id, 'Product Updated Successfully');
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(Product $product)
    {
    }

    /**
     * Summary of formatResponse
     */
    private function formatResponse($id, $message = null)
    {
        $product = Product::with([
            // 🔹 Basic info
            'brand:id,name',
            'category:id,name',
            'unit:id,name,abbreviation',
            'type:id,name',
            'taxType:id,name,rate',
            // 🔹 Product-level images
            'images:id,imageable_id,imageable_type,image_url,is_primary,display_order',
            // 🔹 Variants (without images now)
            'variants:id,product_id,variant_value_id,sku,is_active',
            'variants.value:id,attribute_id,value',
            'variants.value.attribute:id,name',
            'variants.inventory:id,variant_id,current_stock,low_stock_threshold,reorder_level,last_restocked',
            // 🔹 Product-level prices
            'prices.customerType:id,name,discount_rate',
        ])
            ->select([
                'id',
                'name',
                'sku_prefix',
                'product_type_id',
                'category_id',
                'brand_id',
                'unit_id',
                'description',
                'tax_type_id',
                'applicable_tax',
                'is_variant_product',
                'barcode',
                'base_unit_name',
                'base_unit_value',
            ])
            ->findOrFail($id);
        // 🔸 Common product structure
        $data = [
            'id' => $product->id,
            'name' => $product->name,
            'sku' => $product->sku_prefix,
            'description' => $product->description,
            'barcode' => $product->barcode,
            'is_variant_product' => $product->is_variant_product,
            'applicable_tax' => $product->applicable_tax,
            'brand' => optional($product->brand)->name,
            'category' => optional($product->category)->name,
            'unit' => optional($product->unit)->name,
            'base_unit_name' => $product->base_unit_name,
            'base_unit_value' => $product->base_unit_value,
            'type' => optional($product->type)->name,
            'tax_type' => optional($product->taxType)->name,
            'tax_rate' => optional($product->taxType)->rate,

        ];
        // ✅ Product-level images
        $primary = $product->images->firstWhere('is_primary', true)
            ?? $product->images->first();
        $data['primary_image'] = $primary
            ? asset('storage/' . $primary->image_url)
            : null;
        $data['images'] = $product->images->map(fn($img) => [
            'url' => asset('storage/' . $img->image_url),
            'is_primary' => $img->is_primary,
            'display_order' => $img->display_order,
        ]);

        // ✅ Product-level prices
        $data['prices'] = $product->prices->map(fn($price) => [
            'customer_type' => optional($price->customerType)->name,
            'discount_rate' => optional($price->customerType)->discount_rate,
            'price' => $price->price,
            'effective_from' => $price->effective_from,
            'effective_to' => $price->effective_to,
        ]);

        // ✅ If product is variant-based
        if ($product->is_variant_product) {
            $data['variants'] = $product->variants->map(function ($variant) {
                return [
                    'id' => $variant->id,
                    'sku' => $variant->sku,
                    'is_active' => $variant->is_active,
                    'attribute' => optional(optional($variant->value)->attribute)->name,
                    'value' => optional($variant->value)->value,
                ];
            });

            // Inventory summary
            $totalStock = $product->variants->sum(fn($v) => $v->inventory->current_stock ?? 0);
            $data['inventory'] = [
                'total_stock' => $totalStock,
                'variants_count' => $product->variants->count(),
                'low_stock_threshold' => 5,
            ];
        } else {
            // ✅ For non-variant products
            $variant = $product->variants->first();
            $data['sku'] = $variant?->sku ?? $product->sku_prefix . '-DEFAULT';
            $data['inventory'] = $variant && $variant->inventory ? [
                'current_stock' => $variant->inventory->current_stock,
                'low_stock_threshold' => $variant->inventory->low_stock_threshold,
                'reorder_level' => $variant->inventory->reorder_level,
                'last_restocked' => $variant->inventory->last_restocked,
            ] : null;
        }

        return response()->json([
            'success' => true,
            'message' => $message ?? 'Product details fetched successfully',
            'data' => $data,
            'errors' => null,
        ], 200);
    }

    public function addImage(Request $request, $productId)
    {
        // ✅ Validate input
        $validated = $request->validate([
            'image' => 'required|image|mimes:jpeg,png,jpg,webp|max:4096', // 4MB max
        ]);

        // ✅ Ensure the product exists
        $product = Product::findOrFail($productId);

        // ✅ Store the image in 'public/products'
        $filename = time() . '_' . $request->file('image')->getClientOriginalName();
        $path = $request->file('image')->storeAs('products', $filename, 'public');

        // ✅ Save record to DB
        $image = ProductImage::create([
            'product_id' => $product->id,
            'image_url' => $path,
            'display_order' => 0,
            'is_primary' => true,
        ]);

        // ✅ Return success response
        return response()->json([
            'success' => true,
            'message' => 'Product image added successfully.',
            'data' => [
                'id' => $image->id,
                'product_id' => $image->product_id,
                'image_url' => asset('storage/' . $image->image_url),
                'is_primary' => $image->is_primary,
                'display_order' => $image->display_order,
            ],
            'errors' => null,
        ], 201);
    }
}
