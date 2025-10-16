<?php

namespace App\Http\Controllers;

use App\Models\Inventory;
use App\Models\Product;
use App\Models\ProductBatch;
use App\Models\ProductImage;
use App\Models\ProductPrice;
use App\Models\ProductVariant;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class ProductController extends Controller
{
    /**
     * Display a listing of the resource.
     */
    public function index()
    {
        $products = Product::with([
            'variants.inventory:id,variant_id,current_stock',
            'variants.images' => function ($query) {
                $query->where('is_primary', true)
                    ->select('id', 'variant_id', 'image_url', 'is_primary');
            },
        ])
            ->select('id', 'name', 'sku_prefix', 'is_variant_product')
            ->latest()
            ->get()
            ->map(function ($product) {
                // ✅ Sum total stock across all variants
                $totalStock = $product->variants->sum(function ($variant) {
                    return $variant->inventory->current_stock ?? 0;
                });

                // ✅ Get first variant’s primary image (if available)
                $primaryImage = optional(
                    $product->variants->first()?->images->first()
                )->image_url ?? null; // fallback

                return [
                    'id' => $product->id,
                    'name' => $product->name,
                    'sku_prefix' => $product->sku_prefix,
                    'quantity' => $totalStock,
                    'primary_image' => $primaryImage,
                    'is_variant_product' => $product->is_variant_product,
                ];
            });

        return response()->json([
            'success' => true,
            'message' => 'Product list fetched successfully',
            'data' => $products,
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
            'sku_prefix' => 'required|string|max:100|unique:products,sku_prefix',
            'product_type_id' => 'required|exists:product_types,id',
            'category_id' => 'required|exists:categories,id',
            'brand_id' => 'required|exists:brands,id',
            'unit_id' => 'required|exists:units,id',
            'unit_value' => 'nullable|string',
            'tax_type_id' => 'nullable|exists:tax_types,id',
            'description' => 'nullable|string',
            'applicable_tax' => 'nullable|numeric|min:0',
            'is_variant_product' => 'required|boolean',
            'article_number' => 'nullable|string|max:100',
            'book_number' => 'nullable|string|max:100',
            'warehouse_location' => 'nullable|string|max:100',
            'rack_number' => 'nullable|string|max:100',
            'barcode' => 'nullable|string|max:100',
            'lot_number' => 'nullable|string|max:100',

            // Non-variant specific
            'quantity' => 'nullable|integer|min:0',

            // Pricing
            'prices' => 'nullable|array',
            'prices.*.customer_type_id' => 'required_with:prices|exists:customer_types,id',
            'prices.*.price' => 'required_with:prices|numeric|min:0',
            'prices.*.effective_from' => 'nullable|date',
            'prices.*.effective_to' => 'nullable|date|after_or_equal:prices.*.effective_from',

            // Variants
            'variants' => 'nullable|array',
            'variants.*.variant_value_id' => 'required_with:variants|exists:variant_values,id',
            'variants.*.sku' => 'required_with:variants|string',
            'variants.*.quantity' => 'nullable|integer|min:0',
            'variants.*.images' => 'nullable|array',
            'variants.*.images.*' => 'nullable|image|mimes:jpeg,png,jpg,webp|max:2048',

            // Images for non-variant products
            'images' => 'nullable|array',
            'images.*' => 'nullable|image|mimes:jpeg,png,jpg,webp|max:2048',
        ]);

        DB::beginTransaction();

        // ----------------------------
        // CREATE PRODUCT
        // ----------------------------
        $product = Product::create([
            'name' => $validated['name'],
            'sku_prefix' => $validated['sku_prefix'],
            'product_type_id' => $validated['product_type_id'],
            'category_id' => $validated['category_id'],
            'brand_id' => $validated['brand_id'],
            'unit_id' => $validated['unit_id'],
            'unit_value' => $validated['unit_value'] ?? null,
            'tax_type_id' => $validated['tax_type_id'] ?? null,
            'description' => $validated['description'] ?? null,
            'applicable_tax' => $validated['applicable_tax'] ?? 0,
            'is_variant_product' => $validated['is_variant_product'],
            'article_number' => $validated['article_number'] ?? null,
            'book_number' => $validated['book_number'] ?? null,
            'warehouse_location' => $validated['warehouse_location'] ?? null,
            'rack_number' => $validated['rack_number'] ?? null,
            'barcode' => $validated['barcode'] ?? null,
            'lot_number' => $validated['lot_number'] ?? null,
        ]);

        $variants = [];

        // ----------------------------
        // VARIANT HANDLING
        // ----------------------------
        if ($validated['is_variant_product']) {
            foreach ($validated['variants'] as $index => $v) {
                $variant = ProductVariant::create([
                    'product_id' => $product->id,
                    'variant_value_id' => $v['variant_value_id'],
                    'sku' => $v['sku'],
                    'is_active' => true,
                ]);

                // Inventory
                Inventory::create([
                    'variant_id' => $variant->id,
                    'current_stock' => $v['quantity'] ?? 0,
                    'low_stock_threshold' => 5,
                    'reorder_level' => 10,
                    'last_restocked' => now(),
                ]);

                // Batch
                $batch = ProductBatch::create([
                    'variant_id' => $variant->id,
                    'batch_number' => strtoupper(uniqid('BATCH-')),
                    'manufacture_date' => null,
                    'expiry_date' => null,
                    'quantity_available' => $v['quantity'] ?? 0,
                ]);

                // Prices
                if (! empty($validated['prices'])) {
                    foreach ($validated['prices'] as $p) {
                        ProductPrice::create([
                            'customer_type_id' => $p['customer_type_id'],
                            'batch_id' => $batch->id,
                            'price' => $p['price'],
                            'effective_from' => $p['effective_from'] ?? null,
                            'effective_to' => $p['effective_to'] ?? null,
                        ]);
                    }
                }

                // Variant Images
                if ($request->hasFile("variants.$index.images")) {
                    foreach ($request->file("variants.$index.images") as $i => $imageFile) {
                        $path = $imageFile->store('products', 'public');
                        $fullUrl = asset('storage/'.$path);

                        ProductImage::create([
                            'variant_id' => $variant->id,
                            'image_url' => $fullUrl,
                            'display_order' => $i,
                            'is_primary' => $i === 0,
                        ]);
                    }
                }

                $variants[] = $variant;
            }
        } else {
            // Non-variant mode
            $variant = ProductVariant::create([
                'product_id' => $product->id,
                'variant_value_id' => null,
                'sku' => $product->sku_prefix.'-DEFAULT',
                'is_active' => true,
            ]);

            // Inventory
            Inventory::create([
                'variant_id' => $variant->id,
                'current_stock' => $validated['quantity'] ?? 0,
                'low_stock_threshold' => 5,
                'reorder_level' => 10,
                'last_restocked' => now(),
            ]);

            // Batch
            $batch = ProductBatch::create([
                'variant_id' => $variant->id,
                'batch_number' => strtoupper(uniqid('BATCH-')),
                'manufacture_date' => null,
                'expiry_date' => null,
                'quantity_available' => $validated['quantity'] ?? 0,
            ]);

            // Prices
            if (! empty($validated['prices'])) {
                foreach ($validated['prices'] as $p) {
                    ProductPrice::create([
                        'customer_type_id' => $p['customer_type_id'],
                        'batch_id' => $batch->id,
                        'price' => $p['price'],
                        'effective_from' => $p['effective_from'] ?? null,
                        'effective_to' => $p['effective_to'] ?? null,
                    ]);
                }
            }

            // Product-level Images
            if ($request->hasFile('images')) {
                foreach ($request->file('images') as $i => $imageFile) {
                    $path = $imageFile->store('products', 'public');
                    $fullUrl = asset('storage/'.$path);

                    ProductImage::create([
                        'variant_id' => $variant->id,
                        'image_url' => $fullUrl,
                        'display_order' => $i,
                        'is_primary' => $i === 0,
                    ]);
                }
            }

            $variants[] = $variant;
        }

        DB::commit();

        $product->load([
            'variants.images',
            'brand', 'unit', 'category', 'type', 'taxType',
        ]);

        return response()->json([
            'success' => true,
            'message' => 'Product created successfully',
            'data' => $product,
            'errors' => null,
        ], 201);

    }

    /**
     * Display the specified resource.
     */
    public function show($id)
    {
        $product = Product::with([
            // 🔹 Product metadata
            'brand:id,name',
            'category:id,name',
            'unit:id,name,abbreviation',
            'type:id,name',
            'taxType:id,name,rate',

            // 🔹 Variants and related data
            'variants' => function ($query) {
                $query->select('id', 'product_id', 'variant_value_id', 'sku', 'is_active');
            },
            'variants.value:id,attribute_id,value',
            'variants.value.attribute:id,name',
            'variants.images:id,variant_id,image_url,is_primary,display_order',
            'variants.inventory:id,variant_id,current_stock,low_stock_threshold,reorder_level,last_restocked',

            // 🔹 Prices for each variant (linked via batch_id internally)
            'variants.batches.prices' => function ($query) {
                $query->select('id', 'batch_id', 'customer_type_id', 'price', 'effective_from', 'effective_to');
            },
            'variants.batches.prices.customerType:id,name,discount_rate',
        ])
            ->select([
                'id', 'name', 'sku_prefix', 'product_type_id', 'category_id', 'brand_id',
                'unit_id', 'description', 'tax_type_id', 'applicable_tax',
                'article_number', 'book_number', 'warehouse_location', 'rack_number',
                'base_price', 'is_variant_product', 'barcode', 'lot_number',
            ])
            ->findOrFail($id);

        // 🔸 Common fields
        $data = [
            'id' => $product->id,
            'name' => $product->name,
            'sku_prefix' => $product->sku_prefix,
            'description' => $product->description,
            'base_price' => $product->base_price,
            'barcode' => $product->barcode,
            'lot_number' => $product->lot_number,
            'warehouse_location' => $product->warehouse_location,
            'rack_number' => $product->rack_number,
            'is_variant_product' => $product->is_variant_product,
            'applicable_tax' => $product->applicable_tax,
            'brand' => optional($product->brand)->name,
            'category' => optional($product->category)->name,
            'unit' => optional($product->unit)->name,
            'unit_abbreviation' => optional($product->unit)->abbreviation,
            'unit_value' =>$product->unit_value,
            'type' => optional($product->type)->name,
            'tax_type' => optional($product->taxType)->name,
            'tax_rate' => optional($product->taxType)->rate,
        ];

        // 🔹 If product has variants
        if ($product->is_variant_product) {
            $data['variants'] = $product->variants->map(function ($variant) {
                // Merge all prices for this variant (from all its batches)
                $prices = $variant->batches
                    ->flatMap(fn ($batch) => $batch->prices)
                    ->map(fn ($price) => [
                        'customer_type' => optional($price->customerType)->name,
                        'discount_rate' => optional($price->customerType)->discount_rate,
                        'price' => $price->price,
                        'effective_from' => $price->effective_from,
                        'effective_to' => $price->effective_to,
                    ])->values();

                return [
                    'id' => $variant->id,
                    'sku' => $variant->sku,
                    'is_active' => $variant->is_active,
                    'attribute' => optional(optional($variant->value)->attribute)->name,
                    'value' => optional($variant->value)->value,
                    'inventory' => $variant->inventory ? [
                        'current_stock' => $variant->inventory->current_stock,
                        'low_stock_threshold' => $variant->inventory->low_stock_threshold,
                        'reorder_level' => $variant->inventory->reorder_level,
                        'last_restocked' => $variant->inventory->last_restocked,
                    ] : null,
                    'images' => $variant->images->map(fn ($img) => [
                        'image_url' => $img->image_url,
                        'is_primary' => $img->is_primary,
                        'display_order' => $img->display_order,
                    ]),
                    'prices' => $prices,
                ];
            });
        }
        // 🔹 Non-variant product
        else {
            $variant = $product->variants->first();

            // Merge all prices for this non-variant
            $prices = $variant?->batches
                ->flatMap(fn ($batch) => $batch->prices)
                ->map(fn ($price) => [
                    'customer_type' => optional($price->customerType)->name,
                    'discount_rate' => optional($price->customerType)->discount_rate,
                    'price' => $price->price,
                    'effective_from' => $price->effective_from,
                    'effective_to' => $price->effective_to,
                ])->values() ?? [];

            $data['sku'] = $variant?->sku ?? $product->sku_prefix.'-DEFAULT';
            $data['inventory'] = $variant && $variant->inventory ? [
                'current_stock' => $variant->inventory->current_stock,
                'low_stock_threshold' => $variant->inventory->low_stock_threshold,
                'reorder_level' => $variant->inventory->reorder_level,
                'last_restocked' => $variant->inventory->last_restocked,
            ] : null;
            $data['prices'] = $prices;
        }

        return response()->json([
            'success' => true,
            'message' => 'Product details fetched successfully',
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
    public function update(Request $request, Product $product)
    {
        //
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(Product $product)
    {
        //
    }
}
