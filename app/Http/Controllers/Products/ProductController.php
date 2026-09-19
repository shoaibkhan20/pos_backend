<?php

namespace App\Http\Controllers\Products;

use App\Http\Controllers\Controller;
use App\Http\Services\SupplierLedgerService;
use App\Models\BatchVariant;
use App\Models\CatalogProductArticle;
use App\Models\CatalogProductArticleLot;
use App\Models\Tag;
use App\Models\Category;
use App\Models\Inventory;
use App\Models\Product;
use App\Models\ProductBatch;
use App\Models\ProductImage;
use App\Models\ProductPrice;
use App\Models\ProductType;
use App\Models\ProductVariant;
use App\Models\Purchase;
use App\Models\PurchaseItem;
use App\Models\PurchaseItemReceiving;
use App\Models\StockLot;
use App\Models\SupplierAccount;
use App\Models\WarehouseLocation;
use App\Models\TaxType;
use App\Models\Unit;
use App\Models\VariantValue;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Support\Facades\Storage;
class ProductController extends Controller
{
    protected SupplierLedgerService $ledgerService;

    public function __construct(SupplierLedgerService $ledgerService)
    {
        $this->ledgerService = $ledgerService;
    }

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
            'variants.stockLots:id,itemable_id,itemable_type,quantity,remaining_qty,cost_price,expiry_date',
            'prices.customerType:id,name,discount_rate',
            'articles.activeLots.warehouseLocations',
            'articles.activeLots.stockLots:id,itemable_id,itemable_type,expiry_date',
            'articles.primaryImage',
            'articles.colors:name',
            'articles.shapes:name',
            'colors:id,name',
            'shapes:id,name',
            'activeStockCheck.flaggedBy',
            // Variant-level flags
            'variants.activeStockCheck.flaggedBy',
            // Article lot-level flags
            'articles.activeLots.activeStockCheck.flaggedBy',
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
                'expiry_threshold',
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
                    // Search in supplier (via stock lots)
                    ->orWhereHas('variants.activeStockLots.supplier', function ($supplierQuery) use ($searchQuery) {
                        $supplierQuery->where('name', 'like', "%{$searchQuery}%");
                    })
                    ->orWhereHas('articles.activeLots.activeStockLots.supplier', function ($supplierQuery) use ($searchQuery) {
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
                    ->orWhereHas('articles.colors', function ($colorQuery) use ($searchQuery) {
                        $colorQuery->where('name', 'like', "%{$searchQuery}%");
                    })
                    // Search in shapes
                    ->orWhereHas('articles.shapes', function ($shapeQuery) use ($searchQuery) {
                        $shapeQuery->where('name', 'like', "%{$searchQuery}%");
                    })
                    // Search in product colors
                    ->orWhereHas('colors', function ($colorQuery) use ($searchQuery) {
                        $colorQuery->where('name', 'like', "%{$searchQuery}%");
                    })
                    // Search in product shapes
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
            $query->where(function ($q) use ($colorFilter) {
                $q->whereHas('colors', function ($colorQuery) use ($colorFilter) {
                    $colorQuery->where('name', 'like', "%{$colorFilter}%");
                })->orWhereHas('articles.colors', function ($colorQuery) use ($colorFilter) {
                    $colorQuery->where('name', 'like', "%{$colorFilter}%");
                });
            });
        }
        // Filter by Shape
        if ($shapeFilter) {
            $query->where(function ($q) use ($shapeFilter) {
                $q->whereHas('shapes', function ($shapeQuery) use ($shapeFilter) {
                    $shapeQuery->where('name', 'like', "%{$shapeFilter}%");
                })->orWhereHas('articles.shapes', function ($shapeQuery) use ($shapeFilter) {
                    $shapeQuery->where('name', 'like', "%{$shapeFilter}%");
                });
            });
        }
        // Filter by Brand
        if ($brandFilter) {
            $query->whereHas('brand', function ($brandQuery) use ($brandFilter) {
                $brandQuery->where('name', 'like', "%{$brandFilter}%");
            });
        }
        // Filter by Supplier (via stock lots)
        if ($supplierFilter) {
            $query->where(function ($q) use ($supplierFilter) {
                $q->whereHas('variants.activeStockLots.supplier', function ($supplierQuery) use ($supplierFilter) {
                    $supplierQuery->where('name', 'like', "%{$supplierFilter}%");
                })->orWhereHas('articles.activeLots.activeStockLots.supplier', function ($supplierQuery) use ($supplierFilter) {
                    $supplierQuery->where('name', 'like', "%{$supplierFilter}%");
                });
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
                'shape' => optional($product->shapes->first())->name ?? optional($product->articles->flatMap->shapes->first())->name,
                'color' => optional($product->colors->first())->name ?? optional($product->articles->flatMap->colors->first())->name,
                'shapes' => $product->shapes->map(fn($s) => ['id' => $s->id, 'name' => $s->name])->values(),
                'colors' => $product->colors->map(fn($c) => ['id' => $c->id, 'name' => $c->name])->values(),
                'expiry_threshold' => $product->expiry_threshold,
                // 'purchase_prices' => $product->variants->flatMap->activeStockLots->pluck('cost_price')->values(),
            ];
            $data['prices'] = $product->prices->map(fn($price) => [
                'customer_type' => optional($price->customerType)->name,
                'discount_rate' => optional($price->customerType)->discount_rate,
                'price' => $price->price,
                'effective_from' => $price->effective_from,
                'effective_to' => $price->effective_to,
            ]);

            // Replace everything from $check = $product->activeStockCheck->first(); onwards
            // down to the $productType = strtolower(...) line with this:
            // ─── Global stock check (product → variants → lots) ──────────
            $check = $product->activeStockCheck->first()
                ?? $product->variants->flatMap->activeStockCheck->first()
                ?? $product->articles->flatMap->activeLots->flatMap->activeStockCheck->first();
            $data['is_flagged'] = $check ? true : false;
            // $data['stock-check-status'] = $check->status;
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
                // Stock lots are authoritative once a variant has them. Older
                // variants may only have an inventory row, so retain that as a
                // backwards-compatible fallback.
                $currentStockForVariant = static function (ProductVariant $variant): int {
                    if ($variant->stockLots->isNotEmpty()) {
                        return (int) $variant->stockLots->sum('remaining_qty');
                    }

                    return (int) ($variant->inventory?->current_stock ?? 0);
                };

                $data['variants'] = $product->variants->map(function ($variant) use ($currentStockForVariant) {

                    return [
                        'id' => $variant->id,
                        'sku' => $variant->sku,
                        'is_active' => $variant->is_active,
                        'attribute' => optional(optional($variant->value)->attribute)->name,
                        'attribute_id' => optional(optional($variant->value)->attribute)->id,
                        'value' => optional($variant->value)->value,
                        'value_id' => optional($variant->value)->id,
                        'current_stock' => $currentStockForVariant($variant),
                        'stock_lots' => $variant->stockLots->map(fn($sl) => [
                            'id' => $sl->id,
                            'quantity' => $sl->quantity,
                            'remaining_qty' => $sl->remaining_qty,
                            'cost_price' => $sl->cost_price,
                            'expiry_date' => $sl->expiry_date?->toDateString(),
                        ])->values(),
                    ];
                });
                $totalStock = $product->variants->sum($currentStockForVariant);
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
                        'stock_lots' => $variant->stockLots->map(fn($sl) => [
                            'id' => $sl->id,
                            'quantity' => $sl->quantity,
                            'remaining_qty' => $sl->remaining_qty,
                            'cost_price' => $sl->cost_price,
                            'expiry_date' => $sl->expiry_date?->toDateString(),
                        ])->values(),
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
                                    'warehouse_locations' => $lot->warehouseLocations->map(fn($loc) => [
                                        'id' => $loc->id,
                                        'warehouse_location' => $loc->warehouse_location,
                                        'rack_number' => $loc->rack_number,
                                        'quantity' => $loc->quantity,
                                    ])->values(),
                                    'supplier' => optional($lot->supplier)->name,
                                    'expiry_date' => $lot->stockLots->first()?->expiry_date?->toDateString(),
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
            'expiry_date' => 'nullable|date',
            'expiry_threshold' => 'nullable|integer|min:0',
            // Non-variant specific
            'quantity' => 'required_if:supplier_id,>0|integer|min:0',
            // Batch fields
            'warehouse_location' => 'nullable|string|max:100',
            'rack_number' => 'nullable|string|max:100',
            'base_price' => 'nullable|numeric|min:0',
            'purchase_price' => 'required_if:quantity,>0|numeric|min:0',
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
            'variants.*.expiry_date' => 'nullable|date',
            // 'variants.*.purchase_price' => 'nullable|numeric|min:0',
            // Catalog-specific
            'articles' => 'nullable|array',
            'articles.*.article_number' => 'required|string|max:100',
            'articles.*.image' => 'nullable|image|mimes:jpeg,png,jpg,webp|max:2048',
            'articles.*.lots' => 'nullable|array',
            'articles.*.lots.*.lot_number' => 'required|string|max:100',
            'articles.*.lots.*.quantity' => 'nullable|integer|min:0',
            'articles.*.lots.*.purchase_price' => 'nullable|numeric|min:0',
            'articles.*.lots.*.expiry_date' => 'nullable|date',
            'articles.*.lots.*.locations' => 'required|array|min:1',
            'articles.*.lots.*.locations.*.warehouse_location' => 'required|string|max:100',
            'articles.*.lots.*.locations.*.rack_number' => 'nullable|string|max:100',
            'articles.*.lots.*.locations.*.quantity' => 'required|integer|min:0',
            'articles.*.lots.*.supplier_id' => 'nullable|exists:suppliers,id',
            'articles.*.lots.*.description' => 'nullable|string|max:255',
            'articles.*.shape_id' => 'nullable|exists:tags,id',
            'articles.*.color_id' => 'nullable|exists:tags,id',
            'color_id' => 'nullable|exists:tags,id',
            'shape_id' => 'nullable|exists:tags,id',
            'color_ids' => 'nullable|array',
            'color_ids.*' => 'exists:tags,id',
            'shape_ids' => 'nullable|array',
            'shape_ids.*' => 'exists:tags,id',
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
            'expiry_threshold' => $validated['expiry_threshold'] ?? 10,
        ]);

        // Sync product-level colors and shapes
        $productTags = [];
        if (!empty($validated['color_ids'])) {
            $productTags = array_merge($productTags, $validated['color_ids']);
        } elseif (!empty($validated['color_id'])) {
            $productTags[] = $validated['color_id'];
        }
        if (!empty($validated['shape_ids'])) {
            $productTags = array_merge($productTags, $validated['shape_ids']);
        } elseif (!empty($validated['shape_id'])) {
            $productTags[] = $validated['shape_id'];
        }
        if (!empty($productTags)) {
            $product->tags()->sync($productTags);
        }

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
        if (strtolower($productType->name) !== 'catalogue' && $validated['is_variant_product']) {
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
                    if (!empty($v['quantity'])) {
                        \App\Models\StockLot::create([
                            'itemable_type' => \App\Models\ProductVariant::class,
                            'itemable_id' => $variant->id,
                            'quantity' => $v['quantity'],
                            'remaining_qty' => $v['quantity'],
                            'cost_price' => $v['purchase_price'] ?? $validated['purchase_price'] ?? 0,
                            'source' => 'Add Product',
                            'supplier_id' => $validated['supplier_id'] ?? null,
                            'expiry_date' => $v['expiry_date'] ?? $validated['expiry_date'] ?? null,
                        ]);
                    }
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
                            // Calculate total quantity from warehouse locations
                            $locationQuantity = collect($lotData['locations'] ?? [])
                                ->sum(fn($location) => (int) ($location['quantity'] ?? 0));
                            $createdLot = CatalogProductArticleLot::create([
                                'article_id' => $article->id,
                                'lot_number' => $lotData['lot_number'],
                                'quantity' => $locationQuantity,
                                'description' => $lotData['description'] ?? null,
                                'supplier_id' => $lotData['supplier_id'] ?? $validated['supplier_id'] ?? null,
                                'is_active' => true,
                            ]);

                            // Create warehouse location records for this lot
                            if (!empty($lotData['locations']) && is_array($lotData['locations'])) {
                                foreach ($lotData['locations'] as $locData) {
                                    $createdLot->warehouseLocations()->create([
                                        'warehouse_location' => $locData['warehouse_location'],
                                        'rack_number' => $locData['rack_number'] ?? null,
                                        'quantity' => $locData['quantity'] ?? 0,
                                    ]);
                                }
                            }

                            if (!empty($lotData['quantity']) && !empty($validated['purchase_price'])) {
                                \App\Models\StockLot::create([
                                    'itemable_type' => \App\Models\CatalogProductArticleLot::class,
                                    'itemable_id' => $createdLot->id,
                                    'quantity' => $locationQuantity,
                                    'remaining_qty' => $locationQuantity,
                                    'cost_price' => $lotData['purchase_price'] ?? $validated['purchase_price'],
                                    'source' => 'Add Product',
                                    'supplier_id' => $lotData['supplier_id'] ?? $validated['supplier_id'] ?? null,
                                    'expiry_date' => $lotData['expiry_date'] ?? $validated['expiry_date'] ?? null,
                                ]);
                            }
                        }
                        if (!empty($articleData['shape_id'])) {
                            $article->tags()->attach($articleData['shape_id']);
                        }
                        if (!empty($articleData['color_id'])) {
                            $article->tags()->attach($articleData['color_id']);
                        }
                    }
                }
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

            if (!empty($validated['quantity']) && !empty($validated['purchase_price'])) {
                \App\Models\StockLot::create([
                    'itemable_type' => \App\Models\ProductVariant::class,
                    'itemable_id' => $variant->id,
                    'quantity' => $validated['quantity'],
                    'remaining_qty' => $validated['quantity'],
                    'cost_price' => $validated['purchase_price'],
                    'source' => 'Add Product',
                    'supplier_id' => $validated['supplier_id'] ?? null,
                    'expiry_date' => $validated['expiry_date'] ?? null,
                ]);
            }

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
                'quantity' => $validated['quantity'] ?? 0,
                'warehouse_location' => $validated['warehouse_location'] ?? null,
                'rack_number' => $validated['rack_number'] ?? null,
                'base_price' => $validated['base_price'] ?? null,
                'lot_number' => $validated['lot_number'] ?? null,
            ]);
        }
        // ─────────────────────────────────────────────────────────────────
        // ✅ AUTO-PURCHASE RECORD
        // Create a Purchase + PurchaseItem(s) to track the initial stock as
        // a purchase — mirrors PurchaseController::store() exactly.
        // Only created when the product has a supplier AND purchase_price > 0.
        // ─────────────────────────────────────────────────────────────────
        $supplierId = $validated['supplier_id'] ?? null;
        $purchasePrice = (float) ($validated['purchase_price'] ?? 0);

        if ($supplierId && $purchasePrice > 0) {
            // 1) Header — one Purchase per product creation
            $purchase = Purchase::create([
                'supplier_id' => $supplierId,
                'invoice_no' => null,
                'invoice_date' => now()->toDateString(),
                'total_amount' => 0,
                'due_amount' => 0,
                'status' => 'received',  // stock is in-hand immediately
                'payment_status' => 'due',
                'notes' => 'Auto-created on product addition',
            ]);

            $totalPurchaseAmount = 0;

            // Initial stock is already physically available, so every auto-created
            // purchase line must also have a receiving record. Do not create a
            // StockMovement here: inventory and StockLot were populated above and
            // a movement would count the same opening stock twice.
            $createReceivedPurchaseItem = static function (array $attributes, float $unitPrice): PurchaseItem {
                $purchaseItem = PurchaseItem::create($attributes);

                PurchaseItemReceiving::create([
                    'purchase_item_id' => $purchaseItem->id,
                    'received_quantity' => $attributes['quantity'],
                    'purchase_price' => $unitPrice,
                    'sale_prices' => null,
                    'received_at' => now(),
                    'batch_no' => null,
                    'remarks' => 'Initial stock received on product creation',
                ]);

                return $purchaseItem;
            };

            // 2) Line items — shape depends on product type
            if (strtolower($productType->name) === 'catalogue') {
                // One PurchaseItem per catalogue article lot
                foreach ($product->articles()->with('activeLots')->get() as $article) {
                    foreach ($article->activeLots as $lot) {
                        $lineTotal = $lot->quantity * $purchasePrice;
                        $createReceivedPurchaseItem([
                            'purchase_id' => $purchase->id,
                            'itemable_type' => CatalogProductArticleLot::class,
                            'itemable_id' => $lot->id,
                            'batch_id' => null,
                            'quantity' => $lot->quantity,
                            'received_quantity' => $lot->quantity, // already received
                            'tax_percent' => $validated['applicable_tax'] ?? 0,
                            'status' => 'received',
                        ], $purchasePrice);
                        $totalPurchaseAmount += $lineTotal;
                    }
                }
            } elseif ($validated['is_variant_product']) {
                // One PurchaseItem per variant with quantity
                foreach ($validated['variants'] as $v) {
                    if (empty($v['quantity']))
                        continue;

                    // Resolve the variant model we just created
                    $variantValue = VariantValue::find($v['variant_value_id']);
                    $autoSku = strtoupper($product->sku_prefix . '-' . Str::slug($variantValue?->value ?? 'VARIANT', '-'));
                    $variant = ProductVariant::where('product_id', $product->id)
                        ->where('sku', $autoSku)
                        ->first();

                    if (!$variant)
                        continue;

                    $lineTotal = $v['quantity'] * $purchasePrice;
                    $createReceivedPurchaseItem([
                        'purchase_id' => $purchase->id,
                        'itemable_type' => ProductVariant::class,
                        'itemable_id' => $variant->id,
                        'batch_id' => null,
                        'quantity' => $v['quantity'],
                        'received_quantity' => $v['quantity'],
                        'tax_percent' => $validated['applicable_tax'] ?? 0,
                        'status' => 'received',
                    ], $purchasePrice);
                    $totalPurchaseAmount += $lineTotal;
                }
            } else {
                // Single / simple product — use the auto-created default variant
                $qty = $validated['quantity'] ?? 0;
                $variant = $product->variants()->first();
                if ($variant && $qty > 0) {
                    $createReceivedPurchaseItem([
                        'purchase_id' => $purchase->id,
                        'itemable_type' => ProductVariant::class,
                        'itemable_id' => $variant->id,
                        'batch_id' => null,
                        'quantity' => $qty,
                        'received_quantity' => $qty,
                        'tax_percent' => $validated['applicable_tax'] ?? 0,
                        'status' => 'received',
                    ], $purchasePrice);
                    $totalPurchaseAmount = $qty * $purchasePrice;
                }
            }
            // 3) Finalise purchase totals
            $purchase->update([
                'total_amount' => $totalPurchaseAmount,
                'due_amount' => $totalPurchaseAmount,
            ]);

            // 4) Supplier ledger debit (we owe the supplier this amount)
            if ($totalPurchaseAmount > 0) {
                $account = SupplierAccount::firstOrCreate(
                    ['supplier_id' => $supplierId],
                    ['balance' => 0]
                );
                $this->ledgerService->debit(
                    $account,
                    $totalPurchaseAmount,
                    $purchase->id,
                    null,
                    'Initial stock purchase — ' . $product->name
                );
            }
        }
        // ─────────────────────────────────────────────────────────────────
        DB::commit();
        return response()->json([
            'success' => true,
            'message' => 'Product created successfully',
            'errors' => null,
        ], 201);
    }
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
            'colors:id,name',
            'shapes:id,name',
            // 🔹 Catalogue articles
            'articles' => function ($q) {
                $q->select('id', 'product_id', 'article_number', 'is_active')
                    ->where('is_active', true)
                    ->with([
                        'images:id,imageable_id,imageable_type,image_url,created_at',
                        'lots' => fn($lq) => $lq->where('is_active', true)->with(['warehouseLocations', 'stockLots']),
                        'colors:name',
                        'shapes:name',
                    ]);
            },
            'activeStockCheck.flaggedBy',
            // Variant-level flags
            'variants.activeStockCheck.flaggedBy',
            // Article lot-level flags
            'articles.activeLots.activeStockCheck.flaggedBy',
            // 🔹 Variants
            'variants' => function ($q) {
                $q->select('id', 'product_id', 'variant_value_id', 'sku', 'is_active')
                    ->with([
                        'value:id,attribute_id,value',
                        'value.attribute:id,name',
                        'inventory:id,variant_id,current_stock,low_stock_threshold,reorder_level,last_restocked',
                        'stockLots',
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
                'base_unit_name',
                'base_unit_value',
                'description',
                'tax_type_id',
                'applicable_tax',
                'article_number',
                'book_number',
                'is_variant_product',
                'barcode',
                'expiry_threshold',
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
            'active_suppliers' => $product->active_suppliers->map(fn($s) => [
                'id' => $s->id,
                'name' => $s->name,
            ])->values(),
            'category' => optional($product->category)->name,
            'unit' => optional($product->unit)->name,
            'base_unit_name' => $product->base_unit_name,
            'base_unit_value' => $product->base_unit_value,
            'type' => optional($product->type)->name,
            'tax_type' => optional($product->taxType)->name,
            'tax_rate' => optional($product->taxType)->rate,
            'shape' => optional($product->shapes->first())->name ?? optional($product->articles->flatMap->shapes->first())->name, // first shape only
            'color' => optional($product->colors->first())->name ?? optional($product->articles->flatMap->colors->first())->name, // first color only
            'shapes' => $product->shapes->map(fn($s) => ['id' => $s->id, 'name' => $s->name])->values(),
            'colors' => $product->colors->map(fn($c) => ['id' => $c->id, 'name' => $c->name])->values(),
            'expiry_threshold' => $product->expiry_threshold,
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
        // Purchase history
        // =====================================================
        $variantIds = $product->variants->pluck('id');
        $catalogueLotIds = $product->articles->flatMap(fn($article) => $article->lots)->pluck('id');

        $purchaseItems = PurchaseItem::query()
            ->with([
                'purchase.supplier:id,name',
                'purchase.products:id,purchase_id,quantity',
                'receivings:id,purchase_item_id,received_quantity,purchase_price',
            ])
            ->where(function ($query) use ($product, $variantIds, $catalogueLotIds) {
                $query->where(function ($productQuery) use ($product) {
                    $productQuery->where('itemable_type', Product::class)
                        ->where('itemable_id', $product->id);
                });

                if ($variantIds->isNotEmpty()) {
                    $query->orWhere(function ($variantQuery) use ($variantIds) {
                        $variantQuery->where('itemable_type', ProductVariant::class)
                            ->whereIn('itemable_id', $variantIds);
                    });
                }

                if ($catalogueLotIds->isNotEmpty()) {
                    $query->orWhere(function ($lotQuery) use ($catalogueLotIds) {
                        $lotQuery->where('itemable_type', CatalogProductArticleLot::class)
                            ->whereIn('itemable_id', $catalogueLotIds);
                    });
                }
            })
            ->whereHas('purchase')
            ->get()
            ->sortByDesc(fn($item) => $item->purchase?->invoice_date ?? $item->created_at)
            ->values();

        $data['purchase_history'] = $purchaseItems->map(function (PurchaseItem $item) {
            $receivedQuantity = $item->receivings->sum('received_quantity');
            $receivedValue = $item->receivings->sum(
                fn($receiving) => (float) $receiving->purchase_price * (int) $receiving->received_quantity
            );

            $price = $receivedQuantity > 0
                ? $receivedValue / $receivedQuantity
                : null;

            // Auto-created initial-stock purchases predate receiving records, but all
            // of their lines use the same unit price.
            if ($price === null && $item->purchase?->notes === 'Auto-created on product addition') {
                $purchaseQuantity = $item->purchase->products->sum('quantity');
                $price = $purchaseQuantity > 0
                    ? (float) $item->purchase->total_amount / $purchaseQuantity
                    : null;
            }

            return [
                'purchase_id' => $item->purchase_id,
                'purchase_date' => $item->purchase?->invoice_date?->format('Y-m-d'),
                'supplier' => [
                    'id' => $item->purchase?->supplier?->id,
                    'name' => $item->purchase?->supplier?->name,
                ],
                'quantity' => $item->quantity,
                'price' => $price !== null ? round($price, 2) : null,
            ];
        });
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
            $primary = $product->images
                ->sortBy('created_at')
                ->last();
            $data['primary_image'] = $primary
                ? asset('storage/' . $primary->image_url)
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
        if ($product->is_variant_product) {
            $data['is_catalogue_product'] = false;
            $data['variants'] = $product->variants->map(function ($variant) {
                $check = $variant->activeStockCheck->first();
                return [
                    'variant_id' => $variant->id,
                    'sku' => $variant->sku,
                    'is_active' => $variant->is_active,
                    'attribute' => optional(optional($variant->value)->attribute)->name,
                    'attribute_id' => optional(optional($variant->value)->attribute)->id,
                    'value' => optional($variant->value)->value,
                    'variant_value_id' => optional($variant->value)->id,
                    'quantity' => $variant->inventory->current_stock ?? 0,
                    'stock_check' => $check ? [
                        'is_flagged' => true,
                        'check_id' => $check->id,
                        'status' => $check->status,
                        'flagged_by' => $check->flaggedBy->name,
                        'flagged_at' => $check->flagged_at->toDateTimeString(),
                    ] : ['is_flagged' => false],
                    'stock_lots' => $variant->stockLots->map(fn($sl) => [
                        'id' => $sl->id,
                        'quantity' => $sl->quantity,
                        'remaining_qty' => $sl->remaining_qty,
                        'cost_price' => $sl->cost_price,
                        'expiry_date' => $sl->expiry_date?->toDateString(),
                    ])->values(),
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
                        $check = $lot->activeStockCheck->first();
                        return [
                            'lot_id' => $lot->id,
                            'lot_number' => $lot->lot_number,
                            'quantity' => $lot->quantity,
                            'warehouse_locations' => $lot->warehouseLocations->map(fn($loc) => [
                                'id' => $loc->id,
                                'warehouse_location' => $loc->warehouse_location,
                                'rack_number' => $loc->rack_number,
                                'quantity' => $loc->quantity,
                            ])->values(),
                            'description' => $lot->description,
                            'expiry_date' => $lot->stockLots->first()?->expiry_date?->toDateString(),
                            'stock_check' => $check ? [
                                'is_flagged' => true,
                                'check_id' => $check->id,
                                'status' => $check->status,
                                'flagged_by' => $check->flaggedBy->name,
                                'flagged_at' => $check->flagged_at->toDateTimeString(),
                            ] : ['is_flagged' => false],
                        ];
                    }),
                ];
            });
        } else {
            $check = $product->activeStockCheck->first();
            $data['stock_check'] = $check ? [
                'is_flagged' => true,
                'check_id' => $check->id,
                'status' => $check->status,
                'flagged_by' => $check->flaggedBy->name,
                'flagged_at' => $check->flagged_at->toDateTimeString(),
            ] : ['is_flagged' => false];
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
            $variant = $product->variants->first();

            $data['inventory'] = [
                'total_current_stock' => $inventory?->current_stock ?? 0,
                'total_low_stock_threshold' => $inventory?->low_stock_threshold ?? 0,
                'total_reorder_level' => $inventory?->reorder_level ?? 0,
                'total_batches' => $product->batches->count(),
                'last_restocked' => $inventory?->last_restocked,
                'stock_lots' => $variant ? $variant->stockLots->map(fn($sl) => [
                    'id' => $sl->id,
                    'quantity' => $sl->quantity,
                    'remaining_qty' => $sl->remaining_qty,
                    'cost_price' => $sl->cost_price,
                    'expiry_date' => $sl->expiry_date?->toDateString(),
                ])->values() : [],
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
     * Display a listing of soft-deleted products.
     */
    public function trashedProducts(Request $request): JsonResponse
    {
        $limit = max(1, min((int) $request->query('limit', 10), 100));
        $searchQuery = $request->query('search');

        $query = Product::onlyTrashed()
            ->with([
                'brand:id,name',
                'category:id,name',
                'unit:id,name,abbreviation',
                'type:id,name',
            ])
            ->when($searchQuery, function ($query, $searchQuery) {
                $query->where(function ($query) use ($searchQuery) {
                    $query->where('name', 'like', "%{$searchQuery}%")
                        ->orWhere('sku_prefix', 'like', "%{$searchQuery}%")
                        ->orWhere('barcode', 'like', "%{$searchQuery}%");
                });
            })
            ->latest('deleted_at');

        return response()->json([
            'success' => true,
            'message' => 'Soft-deleted products retrieved successfully',
            'data' => $query->paginate($limit),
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
     * Updates product name, description, and prices.
     */
    public function update(Request $request, $id)
    {
        $product = Product::findOrFail($id);

        $validated = $request->validate([
            'name' => 'sometimes|string|max:255',
            'description' => 'sometimes|nullable|string',
            // Prices — same shape as store()
            'prices' => 'sometimes|nullable|array',
            'prices.*.customer_type_id' => 'required_with:prices|exists:customer_types,id',
            'prices.*.price' => 'required_with:prices|numeric|min:0',
            'prices.*.effective_from' => 'nullable|date',
            'prices.*.effective_to' => 'nullable|date|after_or_equal:prices.*.effective_from',
            'color_id' => 'sometimes|nullable|exists:tags,id',
            'shape_id' => 'sometimes|nullable|exists:tags,id',
            'color_ids' => 'sometimes|nullable|array',
            'color_ids.*' => 'exists:tags,id',
            'shape_ids' => 'sometimes|nullable|array',
            'shape_ids.*' => 'exists:tags,id',
        ]);
        DB::beginTransaction();

        try {
            /** ─────────────────────────────────────
             * ✅ 1. Update core product fields
             * ───────────────────────────────────── */
            $product->update([
                'name' => $validated['name'] ?? $product->name,
                'description' => $validated['description'] ?? $product->description,
            ]);

            if ($request->has('color_ids') || $request->has('color_id')) {
                $colorsToSync = [];
                if ($request->has('color_ids')) {
                    $colorsToSync = $validated['color_ids'] ?? [];
                } elseif ($request->has('color_id')) {
                    $colorsToSync = $validated['color_id'] ? [$validated['color_id']] : [];
                }
                $existingShapes = $product->shapes()->pluck('tags.id')->toArray();
                $product->tags()->sync(array_merge($colorsToSync, $existingShapes));
            }

            if ($request->has('shape_ids') || $request->has('shape_id')) {
                $shapesToSync = [];
                if ($request->has('shape_ids')) {
                    $shapesToSync = $validated['shape_ids'] ?? [];
                } elseif ($request->has('shape_id')) {
                    $shapesToSync = $validated['shape_id'] ? [$validated['shape_id']] : [];
                }
                $existingColors = $product->colors()->pluck('tags.id')->toArray();
                $product->tags()->sync(array_merge($shapesToSync, $existingColors));
            }

            /** ─────────────────────────────────────
             * ✅ 2. Sync prices
             *
             * Strategy: delete all existing price rows for this product,
             * For each entry in prices[]:
             *  - Find existing row by (product_id + customer_type_id)
             *  - If found  → update price / effective dates in place
             *  - If not    → create a new row
             *
             * If `prices` key is absent from the request, prices are left untouched.
             * ───────────────────────────────────── */
            if ($request->has('prices') && !empty($validated['prices'])) {
                foreach ($validated['prices'] as $p) {
                    ProductPrice::updateOrCreate(
                        // 🔑 Lookup key — unique per product + customer type
                        [
                            'product_id' => $product->id,
                            'customer_type_id' => $p['customer_type_id'],
                        ],
                        // 📝 Fields to set on create OR update
                        [
                            'price' => $p['price'],
                            'effective_from' => $p['effective_from'] ?? null,
                            'effective_to' => $p['effective_to'] ?? null,
                        ]
                    );
                }
            }

            DB::commit();

            return $this->show($id, 'Product updated successfully');

        } catch (\Throwable $e) {
            DB::rollBack();
            Log::error('Product update failed', ['id' => $id, 'error' => $e->getMessage()]);
            return response()->json([
                'success' => false,
                'message' => 'Product update failed: ' . $e->getMessage(),
                'data' => null,
                'errors' => null,
            ], 500);
        }
    }
    /**
     * Update editable fields of a CatalogProductArticleLot.
     * Quantity and stock-related fields are intentionally excluded.
     */
    public function updateCatalogLot(Request $request, int $lotId)
    {
        $validated = $request->validate([
            'lot_number' => 'sometimes|required|string|max:100',
            'description' => 'nullable|string|max:255',
            // Warehouse locations: array of { warehouse_location, rack_number, quantity }
            'locations' => 'nullable|array',
            'locations.*.warehouse_location' => 'nullable|string|max:100',
            'locations.*.rack_number' => 'nullable|string|max:100',
            'locations.*.quantity' => 'nullable|integer|min:0',
        ]);
        $lot = CatalogProductArticleLot::findOrFail($lotId);

        // Update lot-level fields (lot_number, description)
        $lot->update(collect($validated)->only(['lot_number', 'description'])->toArray());

        // Upsert warehouse locations
        if (!empty($validated['locations'])) {
            foreach ($validated['locations'] as $locData) {
                $wh = $locData['warehouse_location'] ?? null;
                $rack = $locData['rack_number'] ?? null;

                // If same warehouse+rack combo already exists on this lot, update quantity
                $existing = $lot->warehouseLocations()
                    ->where('warehouse_location', $wh)
                    ->where('rack_number', $rack)
                    ->first();

                if ($existing) {
                    $existing->update(['quantity' => $locData['quantity'] ?? 0]);
                } else {
                    $lot->warehouseLocations()->create([
                        'warehouse_location' => $wh,
                        'rack_number' => $rack,
                        'quantity' => $locData['quantity'] ?? 0,
                    ]);
                }
            }
        }

        return response()->json([
            'success' => true,
            'message' => 'Catalogue lot updated successfully',
            'data' => $lot->load('warehouseLocations'),
            'errors' => null,
        ], 200);
    }

    /**
     * Add a new lot to an existing catalogue article.
     * Also creates a StockLot for FIFO cost tracking.
     */
    public function addCatalogueLot(Request $request)
    {
        $validated = $request->validate([
            'article_id' => 'required|exists:catalog_product_articles,id',
            'lot_number' => 'required|string|max:100',
            'quantity' => 'required|integer|min:1',
            'purchase_price' => 'required|numeric|min:0',
            'locations' => 'nullable|array',
            'locations.*.warehouse_location' => 'nullable|string|max:100',
            'locations.*.rack_number' => 'nullable|string|max:100',
            'locations.*.quantity' => 'nullable|integer|min:0',
            'description' => 'nullable|string|max:255',
            'supplier_id' => 'nullable|exists:suppliers,id',
            'expiry_date' => 'nullable|date',
        ]);
        DB::beginTransaction();
        try {
            // 1. Create the catalogue lot
            $lot = CatalogProductArticleLot::create([
                'article_id' => $validated['article_id'],
                'lot_number' => $validated['lot_number'],
                'quantity' => $validated['quantity'],
                'description' => $validated['description'] ?? null,
                'supplier_id' => $validated['supplier_id'] ?? null,
                'is_active' => true,
            ]);

            // 2. Create warehouse location records
            if (!empty($validated['locations'])) {
                foreach ($validated['locations'] as $locData) {
                    $wh = $locData['warehouse_location'] ?? null;
                    $rack = $locData['rack_number'] ?? null;

                    // If same warehouse+rack combo already exists, update quantity
                    $existing = $lot->warehouseLocations()
                        ->where('warehouse_location', $wh)
                        ->where('rack_number', $rack)
                        ->first();

                    if ($existing) {
                        $existing->update(['quantity' => $locData['quantity'] ?? 0]);
                    } else {
                        $lot->warehouseLocations()->create([
                            'warehouse_location' => $wh,
                            'rack_number' => $rack,
                            'quantity' => $locData['quantity'] ?? 0,
                        ]);
                    }
                }
            }

            // 3. Create corresponding StockLot for FIFO cost tracking
            $stockLot = StockLot::create([
                'itemable_type' => CatalogProductArticleLot::class,
                'itemable_id' => $lot->id,
                'quantity' => $validated['quantity'],
                'remaining_qty' => $validated['quantity'],
                'cost_price' => $validated['purchase_price'],
                'source' => 'Manual Entry',
                'supplier_id' => $validated['supplier_id'] ?? null,
                'expiry_date' => $validated['expiry_date'] ?? null,
            ]);

            DB::commit();

            return response()->json([
                'success' => true,
                'message' => 'Catalogue lot created successfully',
                'data' => [
                    'lot' => $lot->load('warehouseLocations'),
                    'stock_lot' => $stockLot,
                ],
                'errors' => null,
            ], 201);
        } catch (\Throwable $e) {
            DB::rollBack();
            return response()->json([
                'success' => false,
                'message' => $e->getMessage(),
                'errors' => null,
            ], 500);
        }
    }

    /**
     * Add a new article to an existing catalogue product (without initial lots).
     */
    public function addCatalogueArticle(Request $request)
    {
        $validated = $request->validate([
            'product_id' => 'required|exists:products,id',
            'article_number' => 'required|string|max:100',
            'image' => 'nullable|image|mimes:jpeg,png,jpg,webp|max:2048',
            'shape_id' => 'nullable|exists:tags,id',
            'color_id' => 'nullable|exists:tags,id',
            'lots' => 'nullable|array',
            'lots.*.lot_number' => 'required|string|max:100',
            'lots.*.purchase_price' => 'required|numeric|min:0',
            'lots.*.locations' => 'required|array|min:1',
            'lots.*.locations.*.warehouse_location' => 'required|string|max:100',
            'lots.*.locations.*.rack_number' => 'nullable|string|max:100',
            'lots.*.locations.*.quantity' => 'required|integer|min:1',
            'lots.*.description' => 'nullable|string|max:255',
            'lots.*.supplier_id' => 'nullable|exists:suppliers,id',
            'lots.*.expiry_date' => 'nullable|date',
        ]);

        DB::beginTransaction();
        try {
            $product = \App\Models\Product::findOrFail($validated['product_id']);

            $article = CatalogProductArticle::create([
                'product_id' => $validated['product_id'],
                'article_number' => $validated['article_number'],
                'is_active' => true,
            ]);

            if ($request->hasFile('image')) {
                $imageFile = $request->file('image');
                $path = $imageFile->store('products', 'public');
                $article->images()->create([
                    'image_url' => $path,
                    'display_order' => 0,
                    'is_primary' => true,
                ]);
            }

            if (!empty($validated['shape_id'])) {
                $article->tags()->attach($validated['shape_id']);
            }

            if (!empty($validated['color_id'])) {
                $article->tags()->attach($validated['color_id']);
            }

            $createdLots = [];
            if (!empty($validated['lots'])) {
                foreach ($validated['lots'] as $lotData) {
                    // Calculate quantity from warehouse locations
                    $lotQty = 0;
                    foreach ($lotData['locations'] as $locData) {
                        $lotQty += (int) $locData['quantity'];
                    }

                    // 1. Create the catalogue lot
                    $lot = CatalogProductArticleLot::create([
                        'article_id' => $article->id,
                        'lot_number' => $lotData['lot_number'],
                        'quantity' => $lotQty,
                        'description' => $lotData['description'] ?? null,
                        'supplier_id' => $lotData['supplier_id'] ?? null,
                        'is_active' => true,
                    ]);

                    // 2. Create warehouse location records
                    foreach ($lotData['locations'] as $locData) {
                        $wh = $locData['warehouse_location'];
                        $rack = $locData['rack_number'] ?? null;

                        // If same warehouse+rack combo already exists, update quantity
                        $existing = $lot->warehouseLocations()
                            ->where('warehouse_location', $wh)
                            ->where('rack_number', $rack)
                            ->first();

                        if ($existing) {
                            $existing->update(['quantity' => $locData['quantity']]);
                        } else {
                            $lot->warehouseLocations()->create([
                                'warehouse_location' => $wh,
                                'rack_number' => $rack,
                                'quantity' => $locData['quantity'],
                            ]);
                        }
                    }

                    // 3. Create corresponding StockLot for FIFO cost tracking
                    $stockLot = StockLot::create([
                        'itemable_type' => CatalogProductArticleLot::class,
                        'itemable_id' => $lot->id,
                        'quantity' => $lotQty,
                        'remaining_qty' => $lotQty,
                        'cost_price' => $lotData['purchase_price'],
                        'source' => 'Manual Entry',
                        'supplier_id' => $lotData['supplier_id'] ?? null,
                        'expiry_date' => $lotData['expiry_date'] ?? null,
                    ]);

                    $createdLots[] = [
                        'lot' => $lot->load('warehouseLocations'),
                        'stock_lot' => $stockLot,
                    ];
                }
            }

            DB::commit();

            return response()->json([
                'success' => true,
                'message' => 'Catalogue article created successfully',
                'data' => [
                    'article' => $article->load(['images', 'colors', 'shapes']),
                    'lots' => $createdLots,
                ],
                'errors' => null,
            ], 201);
        } catch (\Throwable $e) {
            DB::rollBack();
            return response()->json([
                'success' => false,
                'message' => $e->getMessage(),
                'errors' => null,
            ], 500);
        }
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy($id): JsonResponse
    {
        $product = Product::findOrFail($id);
        $product->delete();

        return response()->json([
            'success' => true,
            'message' => 'Product deleted successfully',
            'data' => null,
            'errors' => null,
        ]);
    }

    /**
     * Restore a soft-deleted product.
     */
    public function restore($id): JsonResponse
    {
        $product = Product::onlyTrashed()->findOrFail($id);
        $product->restore();

        return response()->json([
            'success' => true,
            'message' => 'Product restored successfully',
            'data' => $product->fresh(),
            'errors' => null,
        ]);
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
            'colors:id,name',
            'shapes:id,name',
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

            'shape' => optional($product->shapes->first())->name,
            'color' => optional($product->colors->first())->name,
            'shapes' => $product->shapes->map(fn($s) => ['id' => $s->id, 'name' => $s->name])->values(),
            'colors' => $product->colors->map(fn($c) => ['id' => $c->id, 'name' => $c->name])->values(),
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
        $request->validate([
            'image' => 'required|image|mimes:jpeg,png,jpg,webp|max:2096',
        ]);
        $product = Product::findOrFail($productId);
        $path = $request->file('image')->store('products', 'public');
        // Mark all existing images as non-primary
        $product->images()->update(['is_primary' => false]);
        // Create new primary image
        $image = $product->images()->create([
            'image_url' => $path,
            'display_order' => 0,
            'is_primary' => true,
        ]);
        return response()->json([
            'success' => true,
            'message' => 'Product image added successfully.',
            'data' => [
                'id' => $image->id,
                'image_url' => asset('storage/' . $image->image_url),
                'is_primary' => $image->is_primary,
            ],
            'errors' => null,
        ], 201);
    }

    public function removeImage(Request $request, $productId)
    {
        $request->validate([
            'image_url' => 'required|string',
        ]);
        $product = Product::findOrFail($productId);

        // Strip full URL to get relative storage path (e.g. "products/abc.jpg")
        $imageUrl = $request->input('image_url');
        $relativePath = str_replace(asset('storage') . '/', '', $imageUrl);

        $image = $product->images()->where('image_url', $relativePath)->first();

        if (!$image) {
            return response()->json([
                'success' => false,
                'message' => 'Image not found.',
                'data' => null,
                'errors' => null,
            ], 404);
        }

        $wasPrimary = $image->is_primary;
        // Delete file from storage
        Storage::disk('public')->delete($relativePath);
        // Delete DB record
        $image->delete();

        // If deleted image was primary, promote the next one
        if ($wasPrimary) {
            $nextImage = $product->images()->first();
            if ($nextImage) {
                $nextImage->update(['is_primary' => true]);
            }
        }

        return response()->json([
            'success' => true,
            'message' => 'Image removed successfully.',
            'data' => null,
            'errors' => null,
        ]);
    }
}
