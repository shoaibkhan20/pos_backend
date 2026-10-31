<?php

namespace App\Http\Controllers\Products;

use App\Http\Controllers\Controller;
use App\Models\Inventory;
use App\Models\Product;
use Illuminate\Http\Request;

class InventoryController extends Controller
{
    public function inventoryReport()
    {
        $query = Product::query()
            ->select(['id', 'name', 'sku_prefix', 'category_id', 'brand_id', 'product_type_id', 'is_variant_product'])
            ->with([
                'category:id,name',
                'brand:id,name',
                'type:id,name',

                'prices.customerType:id,name',
                'prices:id,product_id,customer_type_id,price,effective_from,effective_to',

                'variants:id,product_id,variant_value_id,sku',
                'variants.inventory:id,variant_id,current_stock',
                'variants.value:id,value',

                'batches:id,product_id,batch_number,has_variation,quantity,warehouse_location,rack_number,base_price',
            ])
            ->orderBy('id')->tap(fn ($query) => $this->applySearch($query));
        $products = $query->get()->map(function ($product) {

                /** -----------------------------------------------
                 *  1️⃣ VARIANT PRODUCT FLOW
                 * ------------------------------------------------*/
                if ($product->is_variant_product) {

                    // Total stock from all variants
                    $totalStock = $product->variants->sum(fn ($v) => $v->inventory->current_stock ?? 0);

                    return [
                        'product_id' => $product->id,
                        'name' => $product->name,
                        'sku_prefix' => $product->sku_prefix,
                        'category' => $product->category->name ?? null,
                        'brand' => $product->brand->name ?? null,
                        'product_type' => $product->type->name ?? null,
                        'is_variant_product' => true,
                        'total_stock' => $totalStock,
                        // Variants list
                        'variants' => $product->variants->map(function ($variant) {
                            return [
                                'variant_id' => $variant->id,
                                'variant_value' => $variant->value->value ?? '',
                                'sku' => $variant->sku,
                                'current_stock' => $variant->inventory->current_stock ?? 0,
                            ];
                        }),

                        'prices' => $product->prices->map(function ($price) {
                            return [
                                'customer_type' => $price->customerType->name,
                                'price' => $price->price,
                            ];
                        }),

                        'batches' => $product->batches->map(function ($batch) {
                            return [
                                'batch_number' => $batch->batch_number,
                                'has_variation' => $batch->has_variation,
                                'quantity' => $batch->quantity,
                                'warehouse_location' => $batch->warehouse_location,
                                'rack_number' => $batch->rack_number,
                                'base_price' => $batch->base_price,
                            ];
                        }),
                    ];
                }

                /** -----------------------------------------------
                 *  2️⃣ SIMPLE PRODUCT FLOW (NO VARIANTS)
                 * ------------------------------------------------*/
                $defaultVariant = $product->variants->first(); // inventory stored here

                return [
                    'product_id' => $product->id,
                    'name' => $product->name,
                    'sku_prefix' => $product->sku_prefix,
                    'category' => $product->category->name ?? null,
                    'brand' => $product->brand->name ?? null,
                    'product_type' => $product->type->name ?? null,
                    'is_variant_product' => false,

                    // Simple product stock
                    'total_stock' => $defaultVariant?->inventory?->current_stock ?? 0,

                    // Return only one "default" variant record
                    'variant' => [
                        'variant_id' => $defaultVariant?->id,
                        'sku' => $defaultVariant?->sku,
                        'current_stock' => $defaultVariant?->inventory?->current_stock ?? 0,
                    ],

                    // Price matrix stays same
                    'prices' => $product->prices->map(function ($price) {
                        return [
                            'customer_type' => $price->customerType->name,
                            'price' => $price->price,
                        ];
                    }),

                    'batches' => $product->batches->map(function ($batch) {
                        return [
                            'batch_number' => $batch->batch_number,
                            'has_variation' => $batch->has_variation,
                            'quantity' => $batch->quantity,
                            'warehouse_location' => $batch->warehouse_location,
                            'rack_number' => $batch->rack_number,
                            'base_price' => $batch->base_price,
                        ];
                    }),
                ];
            });

        return response()->json([
            'success' => true,
            'message' => 'Inventory report generated successfully.',
            'data' => $products,
            'errors' => null,
        ]);
    }

    /**
     * Display a listing of the resource.
     */
    public function index()
    {
        //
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
        //
    }

    /**
     * Display the specified resource.
     */
    public function show(Inventory $inventory)
    {
        //
    }

    /**
     * Show the form for editing the specified resource.
     */
    public function edit(Inventory $inventory)
    {
        //
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(Request $request, Inventory $inventory)
    {
        //
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(Inventory $inventory)
    {
        //
    }
}
