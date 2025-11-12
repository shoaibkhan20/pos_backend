<?php

namespace App\Http\Controllers;

use App\Models\Category;
use App\Models\CustomerType;
use App\Models\Product;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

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
            'unit:id,name',
            'taxType:id,name,rate',
            'images:id,product_id,image_url,is_primary,display_order',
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
                    ->whereNotNull('price')
                    ->where('price', '>', 0)
                    ->select('id', 'product_id', 'customer_type_id', 'price');
            },
        ])
            ->select('id', 'name', 'category_id', 'brand_id','unit_id','base_unit_value','base_unit_name','is_variant_product', 'tax_type_id');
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

            // ✅ Skip products with null or zero price
            if ($price === null || $price <= 0) {
                return null;
            }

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
                'unit'=> optional($product->unit)->name,
                'base_unit'=>$product->base_unit_name ?? null,
                'base_unit_value'=>$product->base_unit_value ?? null,
                'has_baseUnit' => !empty($product->base_unit_value)
            ];
            
            
            $primary = $product->images->firstWhere('is_primary', true) ?? $product->images->first();
            $baseData['image_url'] = $primary ? asset('storage/'.$primary->image_url) : null;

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
                        'attribute' => null,
                        'value' => 'Default',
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

    //     public function sell(Request $request)
    // {
    //     // =============================
    //     // Step 1: Validate request
    //     // =============================
    //     $validated = $request->validate([
    //         'customer_id' => 'nullable|exists:customers,id',
    //         'items' => 'required|array|min:1', // Each item: variant_id, quantity, price, total_price, tax
    //         'payments' => 'required|array|min:1', // Each payment: method, amount, optional card_type/reference_number
    //     ]);

    //     $customerId = $validated['customer_id'] ?? null;
    //     $grandTotal = 0;

    //     DB::beginTransaction();

    //     try {
    //         // =============================
    //         // Step 2: Create Sale
    //         // =============================
    //         $sale = Sale::create([
    //             'customer_id' => $customerId,
    //             'user_id' => auth()->id(),
    //             'sale_date' => now(),
    //             'total_amount' => 0,
    //             'discount_amount' => 0,
    //             'tax_amount' => 0,
    //             'grand_total' => 0,
    //             'payment_method' => 'multiple',
    //         ]);

    //         $totalAmount = 0;
    //         $totalTax = 0;

    //         // =============================
    //         // Step 3: Process Sale Items
    //         // =============================
    //         foreach ($validated['items'] as $item) {
    //             $variant = ProductVariant::with('inventory')->findOrFail($item['variant_id']);
    //             $inventory = $variant->inventory;

    //             if (! $inventory || $inventory->current_stock < $item['quantity']) {
    //                 throw new \Exception("Insufficient stock for variant ID {$variant->id}");
    //             }

    //             $totalAmount += $item['total_price'];
    //             $totalTax += $item['tax'];

    //             // Record sale item
    //             SaleItem::create([
    //                 'sale_id' => $sale->id,
    //                 'variant_id' => $variant->id,
    //                 'quantity' => $item['quantity'],
    //                 'unit_price' => $item['price'],
    //                 'total_price' => $item['total_price'],
    //                 'tax' => $item['tax'],
    //             ]);

    //             // Polymorphic StockMovement: inventory logs for this sale
    //             StockMovement::create([
    //                 'variant_id' => $variant->id,
    //                 'movement_type' => 'out',                  // 'out' for sale
    //                 'quantity' => $item['quantity'],
    //                 'reference_type' => \App\Models\Sale::class, // Fully qualified model class
    //                 'reference_id' => $sale->id,               // Nullable, here linking to sale
    //             ]);
    //         }

    //         $grandTotal = $totalAmount + $totalTax;

    //         $sale->update([
    //             'total_amount' => $totalAmount,
    //             'tax_amount' => $totalTax,
    //             'grand_total' => $grandTotal,
    //         ]);

    //         // =============================
    //         // Step 4: Record payments
    //         // =============================
    //         foreach ($validated['payments'] as $payment) {
    //             SalePayment::create([
    //                 'sale_id' => $sale->id,
    //                 'payment_method' => $payment['method'],
    //                 'amount' => $payment['amount'],
    //                 'card_type' => $payment['card_type'] ?? null,
    //                 'reference_number' => $payment['reference_number'] ?? null,
    //                 'received_by' => auth()->id(),
    //                 'payment_date' => now(),
    //             ]);
    //         }

    //         DB::commit();

    //         return response()->json([
    //             'success' => true,
    //             'message' => 'Sale recorded successfully',
    //             'data' => [
    //                 'sale_id' => $sale->id,
    //                 'grand_total' => $grandTotal,
    //             ],
    //         ]);
    //     } catch (\Exception $e) {
    //         DB::rollBack();
    //         return response()->json([
    //             'success' => false,
    //             'message' => $e->getMessage(),
    //         ], 400);
    //     }
    // }

}
