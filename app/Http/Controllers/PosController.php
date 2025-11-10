<?php

namespace App\Http\Controllers;

use App\Models\CustomerType;
use App\Models\Product;
use App\Models\Category;
use Illuminate\Http\Request;

class PosController extends Controller
{
    /**
     * Display product list for POS (with customer-type-based pricing).
     */
    public function posProducts(Request $request)
    {
        // =============================
        // 🧩 Step 1: Customer type lookup
        // =============================
        $typeSlug = $request->query('customer_type');
        if (! $typeSlug) {
            return response()->json([
                'success' => false,
                'message' => 'Missing customer_type query parameter.',
                'data' => null,
            ], 400);
        }

        $customerType = CustomerType::where('name', 'like', $typeSlug)->first();

        if (! $customerType) {
            return response()->json([
                'success' => false,
                'message' => "Customer type '{$typeSlug}' not found.",
                'data' => null,
            ], 404);
        }

        $customerTypeId = $customerType->id;

        // =============================
        // 🧩 Step 2: Optional category filter
        // =============================
        $categoryName = $request->query('category');
        $categoryId = null;

        if ($categoryName && strtolower($categoryName) !== 'all') {
            $category = Category::where('name', 'like', $categoryName)->first();
            if (! $category) {
                return response()->json([
                    'success' => false,
                    'message' => "Category '{$categoryName}' not found.",
                    'data' => [],
                ], 404);
            }
            $categoryId = $category->id;
        }

        // =============================
        // 🧩 Step 3: Fetch products
        // =============================
        $productsQuery = Product::with([
            'category:id,name',
            'brand:id,name',
            'taxType:id,name,rate',
            'variants' => function ($q) {
                $q->select('id', 'product_id', 'variant_value_id', 'sku', 'is_active')
                    ->with([
                        'value:id,attribute_id,value',
                        'value.attribute:id,name',
                        'inventory:id,variant_id,current_stock,low_stock_threshold,reorder_level',
                    ]);
            },
            'prices' => function ($q) use ($customerTypeId) {
                $q->where('customer_type_id', $customerTypeId)
                    ->select('id', 'product_id', 'customer_type_id', 'price');
            },
        ])
            ->select('id', 'name', 'category_id', 'brand_id', 'is_variant_product', 'tax_type_id');

        if ($categoryId) {
            $productsQuery->where('category_id', $categoryId);
        }

        $products = $productsQuery->orderBy('id', 'desc')->get();

        // =============================
        // 🧩 Step 4: Transform response
        // =============================
        $formatted = $products->map(function ($product) use ($customerTypeId) {
            $tax = $product->taxType;
            $price = optional($product->prices->first())->price ?? 0;

            $baseData = [
                'product_id' => $product->id,
                'name' => $product->name,
                'category' => optional($product->category)->name,
                'brand' => optional($product->brand)->name,
                'is_variant_product' => $product->is_variant_product,
                'customer_type_id' => (int) $customerTypeId,
                'price' => (float) $price,
                'tax_type' => $tax?->name,
                'tax_rate' => (float) ($tax?->rate ?? 0),
            ];

            // 🧩 CASE 1: Non-variant product
            if (! $product->is_variant_product) {
                $variant = $product->variants->first();
                $inventory = $variant?->inventory;

                if (! $inventory || $inventory->current_stock <= 0) {
                    return null;
                }

                $baseData['variants'] = [
                    [
                        'variant_id' => $variant->id ?? null,
                        'variant_name' => 'Default',
                        'sku' => $variant?->sku,
                        'inventory' => [
                            'current_stock' => (int) ($inventory->current_stock ?? 0),
                        ],
                    ],
                ];

                return $baseData;
            }

            // 🧩 CASE 2: Variant-based product
            $inStockVariants = $product->variants
                ->filter(fn ($variant) => $variant->is_active &&
                    $variant->variant_value_id !== null &&
                    ($variant->inventory?->current_stock ?? 0) > 0
                )
                ->map(function ($variant) {
                    $inventory = $variant->inventory;

                    return [
                        'variant_id' => $variant->id,
                        'attribute' => optional(optional($variant->value)->attribute)->name,
                        'value' => optional($variant->value)->value,
                        'sku' => $variant->sku,
                        'inventory' => [
                            'current_stock' => (int) ($inventory?->current_stock ?? 0),
                        ],
                    ];
                })
                ->values();

            if ($inStockVariants->isEmpty()) {
                return null;
            }

            $baseData['variants'] = $inStockVariants;

            return $baseData;
        })
            ->filter()
            ->values();

        // =============================
        // 🧩 Step 5: Response
        // =============================
        return response()->json([
            'success' => true,
            'message' => 'Products fetched successfully',
            'data' => $formatted,
        ]);
    }
}
