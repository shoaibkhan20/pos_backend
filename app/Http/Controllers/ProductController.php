<?php

namespace App\Http\Controllers;

use App\Models\Inventory;
use App\Models\Product;
use App\Models\ProductBatch;
use App\Models\ProductImage;
use App\Models\ProductPrice;
use App\Models\ProductType;
use App\Models\ProductVariant;
use App\Models\TaxType;
use App\Models\Unit;
use App\Models\UnitConversion;
use App\Models\VariantValue;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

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
            'product_type' => 'required',
            'category_id' => 'required|exists:categories,id',
            'brand_id' => 'required|exists:brands,id',
            // 🔹 Changed unit handling
            'unit' => 'nullable|string|max:100',
            'unit_conversion' => 'nullable|array',
            'unit_conversion.from_unit' => 'required_with:unit_conversion|string|max:100',
            'unit_conversion.to_unit' => 'required_with:unit_conversion|string|max:100',
            'unit_conversion.conversion_factor' => 'required_with:unit_conversion|numeric|min:0.0001',
            'unit_value' => 'nullable|string',
            'tax_type' => 'required',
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
            'variants' => 'nullable|array',
            'variants.*.variant_value_id' => 'required_with:variants|exists:variant_values,id',
            'variants.*.sku' => 'nullable|string|unique:product_variants,sku',
            'variants.*.quantity' => 'nullable|integer|min:0',
            // 'variants.*.images' => 'nullable|array',
            // 'variants.*.images.*' => 'nullable|image|mimes:jpeg,png,jpg,webp|max:2048',
            // Images for non-variant products
            'images' => 'nullable|array',
            'images.*' => 'nullable|image|mimes:jpeg,png,jpg,webp|max:2048',
        ]);
        DB::beginTransaction();
        // ✅ Handle product type (string only)
        $ProductTypeName = ucfirst(trim($validated['product_type']));
        $productType = ProductType::firstOrCreate(
            ['name' => $ProductTypeName],
            ['description' => null]
        );
        // Now use this type for the product record
        $validated['product_type_id'] = $productType->id;


        // ✅ Handle Tax type (string only)
        $TaxtypeName = ucfirst(trim($validated['tax_type']));
        $TaxType = TaxType::firstOrCreate(
            ['name' => $TaxtypeName],
            ['rate' => 0]
        );
        // Now use this type for the product record
        $validated['tax_type_id'] = $TaxType->id;


        // 🔹 Helper: find or create unit by name
        $findOrCreateUnit = function ($name) {
            if (! $name) {
                return null;
            }
            return Unit::firstOrCreate(
                ['name' => ucfirst(trim($name))],
                ['abbreviation' => strtoupper(substr($name, 0, 5))]
            )->id;
        };

        // 🔹 Determine product unit and conversion
        $mainUnitId = null;
        if (! empty($validated['unit_conversion'])) {
            $fromUnitId = $findOrCreateUnit($validated['unit_conversion']['from_unit']);
            $toUnitId = $findOrCreateUnit($validated['unit_conversion']['to_unit']);
            $mainUnitId = $fromUnitId;
        } elseif (! empty($validated['unit'])) {
            $mainUnitId = $findOrCreateUnit($validated['unit']);
        } else {
            return response()->json([
                'success' => false,
                'message' => 'A valid unit or unit conversion must be provided.',
                'data' => null,
                'errors' => ['unit' => ['Please provide a unit or conversion data.']],
            ], 422);
        }

        // ----------------------------
        // CREATE PRODUCT
        // ----------------------------
        $product = Product::create([
            'name' => $validated['name'],
            'sku_prefix' => $validated['sku_prefix'],
            'product_type_id' => $validated['product_type_id'],
            'category_id' => $validated['category_id'],
            'brand_id' => $validated['brand_id'],
            'unit_id' => $mainUnitId,
            'unit_value' => $validated['unit_value'] ?? null,
            'tax_type_id' => $validated['tax_type_id'] ?? null,
            'description' => $validated['description'] ?? null,
            'applicable_tax' => $validated['applicable_tax'] ?? 0,
            'is_variant_product' => $validated['is_variant_product'],
            'article_number' => $validated['article_number'] ?? null,
            'book_number' => $validated['book_number'] ?? null,
            'barcode' => $validated['barcode'] ?? null,
        ]);

        // 🔹 If conversion exists, insert it
        if (! empty($validated['unit_conversion'])) {
            UnitConversion::create([
                'product_id' => $product->id,
                'from_unit_id' => $fromUnitId,
                'to_unit_id' => $toUnitId,
                'conversion_factor' => $validated['unit_conversion']['conversion_factor'],
            ]);
        }

        // 🔹 Continue rest of your logic (unchanged)
        // Prices
        if (! empty($validated['prices'])) {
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

        if ($request->hasFile('images')) {
            foreach ($request->file('images') as $i => $imageFile) {
                $path = $imageFile->store('products', 'public');
                $fullUrl = asset('storage/'.$path);
                ProductImage::create([
                    'product_id' => $product->id,
                    'image_url' => $fullUrl,
                    'display_order' => $i,
                    'is_primary' => $i === 0,
                ]);
            }
        }
        // ----------------------------
        // VARIANT HANDLING
        // ----------------------------
        $variations = [];
        if ($validated['is_variant_product']) {
            foreach ($validated['variants'] as $index => $v) {
                // Fetch the variant value (e.g. "Red", "Blue", "Large")
                $variantValue = VariantValue::find($v['variant_value_id']);

                // Generate SKU using product sku_prefix + variant value
                $autoSku = strtoupper($product->sku_prefix.'-'.Str::slug($variantValue->value, '-'));

                $variant = ProductVariant::create([
                    'product_id' => $product->id,
                    'variant_value_id' => $v['variant_value_id'],
                    'sku' => $autoSku,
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
                // 🔹 Generate Batch Number (B + month + day + counter)
                $prefix = 'B'.now()->format('md'); // e.g., B1022 (Oct 22)
                $countToday = ProductBatch::whereDate('created_at', today())->count() + 1;
                $batchNumber = strtoupper($prefix.'-'.str_pad($countToday, 3, '0', STR_PAD_LEFT)); // e.g., B1022-001
                ProductBatch::create([
                    'variant_id' => $variant->id,
                    'batch_number' => $batchNumber,
                    'manufacture_date' => null,
                    'expiry_date' => null,
                    'quantity' => $v['quantity'] ?? 0,
                    'warehouse_location' => $validated['warehouse_location'] ?? null,
                    'rack_number' => $validated['rack_number'] ?? null,
                    'base_price' => $validated['base_price'] ?? null,
                    'lot_number' => $validated['lot_number'] ?? null,
                ]);

                // // Variant Images
                // if ($request->hasFile("variants.$index.images")) {
                //     foreach ($request->file("variants.$index.images") as $i => $imageFile) {
                //         $path = $imageFile->store('products', 'public');
                //         $fullUrl = asset('storage/'.$path);
                //         ProductImage::create([
                //             'variant_id' => $variant->id,
                //             'image_url' => $fullUrl,
                //             'display_order' => $i,
                //             'is_primary' => $i === 0,
                //         ]);
                //     }
                // }
            }
        } else {
            // Non-variant product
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
            // 🔹 Generate Batch Number (B + month + day + counter)
            $prefix = 'B'.now()->format('md'); // e.g., B1022 (Oct 22)
            $countToday = ProductBatch::whereDate('created_at', today())->count() + 1;
            $batchNumber = strtoupper($prefix.'-'.str_pad($countToday, 3, '0', STR_PAD_LEFT)); // e.g., B1022-001
            ProductBatch::create([
                'variant_id' => $variant->id,
                'batch_number' => $batchNumber,
                'manufacture_date' => null,
                'expiry_date' => null,
                'quantity' => $validated['quantity'] ?? 0,
                'warehouse_location' => $validated['warehouse_location'] ?? null,
                'rack_number' => $validated['rack_number'] ?? null,
                'base_price' => $validated['base_price'] ?? null,
                'lot_number' => $validated['lot_number'] ?? null,
            ]);

            // Product-level Images
            // if ($request->hasFile('images')) {
            //     foreach ($request->file('images') as $i => $imageFile) {
            //         $path = $imageFile->store('products', 'public');
            //         $fullUrl = asset('storage/'.$path);
            //         ProductImage::create([
            //             'variant_id' => $variant->id,
            //             'image_url' => $fullUrl,
            //             'display_order' => $i,
            //             'is_primary' => $i === 0,
            //         ]);
            //     }
            // }
        }

        DB::commit();

        // 🔹 Return response (reusing show)
        return $this->show($product->id);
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

            // 🔹 Variants and related data (no images here anymore)
            'variants' => function ($query) {
                $query->select('id', 'product_id', 'variant_value_id', 'sku', 'is_active')
                    ->with([
                        'value:id,attribute_id,value',
                        'value.attribute:id,name',
                        'inventory:id,variant_id,current_stock,low_stock_threshold,reorder_level,last_restocked',
                        'batches',
                    ]);
            },

            // 🔹 Product-level relationships
            'prices.customerType:id,name,discount_rate',
            'images:id,product_id,image_url,is_primary,display_order',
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
                'article_number',
                'book_number',
                'is_variant_product',
                'barcode',
            ])
            ->findOrFail($id);

        // 🔸 Common product details
        $data = [
            'id' => $product->id,
            'name' => $product->name,
            'sku_prefix' => $product->sku_prefix,
            'description' => $product->description,
            'barcode' => $product->barcode,
            'is_variant_product' => $product->is_variant_product,
            'applicable_tax' => $product->applicable_tax,
            'brand' => optional($product->brand)->name,
            'category' => optional($product->category)->name,
            'unit' => optional($product->unit)->name,
            'unit_abbreviation' => optional($product->unit)->abbreviation,
            'type' => optional($product->type)->name,
            'tax_type' => optional($product->taxType)->name,
            'tax_rate' => optional($product->taxType)->rate,
        ];

        // 🔹 Product-level Prices
        $data['prices'] = $product->prices->map(fn ($price) => [
            'customer_type' => optional($price->customerType)->name,
            'discount_rate' => optional($price->customerType)->discount_rate,
            'price' => $price->price,
            'effective_from' => $price->effective_from,
            'effective_to' => $price->effective_to,
        ]);

        // 🔹 If product has variants
        if ($product->is_variant_product) {
            $data['variants'] = $product->variants->map(function ($variant) {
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
                    'batches' => $variant->batches->map(fn ($batch) => [
                        'batch_number' => $batch->batch_number,
                        'quantity' => $batch->quantity,
                        'manufacture_date' => $batch->manufacture_date,
                        'expiry_date' => $batch->expiry_date,
                        'warehouse_location' => $batch->warehouse_location,
                        'rack_number' => $batch->rack_number,
                        'base_price' => $batch->base_price,
                        'lot_number' => $batch->lot_number,
                        'created_at' => $batch->created_at,
                    ]),
                ];
            });
        }
        // 🔹 Non-variant product
        else {
            $variant = $product->variants->first();

            $data['sku'] = $variant?->sku ?? $product->sku_prefix.'-DEFAULT';
            $data['inventory'] = $variant && $variant->inventory ? [
                'current_stock' => $variant->inventory->current_stock,
                'low_stock_threshold' => $variant->inventory->low_stock_threshold,
                'reorder_level' => $variant->inventory->reorder_level,
                'last_restocked' => $variant->inventory->last_restocked,
            ] : null;

            // Include batch info
            $data['batches'] = $variant?->batches->map(fn ($batch) => [
                'batch_number' => $batch->batch_number,
                'quantity' => $batch->quantity,
                'manufacture_date' => $batch->manufacture_date,
                'expiry_date' => $batch->expiry_date,
                'warehouse_location' => $batch->warehouse_location,
                'rack_number' => $batch->rack_number,
                'base_price' => $batch->base_price,
                'lot_number' => $batch->lot_number,
                'created_at' => $batch->created_at,
            ]) ?? [];
        }

        // ✅ Always include product-level images (since variant images are not used)
        $data['images'] = $product->images->map(fn ($img) => [
            'image_url' => $img->image_url,
            'is_primary' => $img->is_primary,
            'display_order' => $img->display_order,
        ]);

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
