<?php

namespace App\Http\Controllers;

use App\Models\Inventory;
use App\Models\Product;
use App\Models\ProductBatch;
use App\Models\ProductVariant;
use App\Models\StockMovement;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class ProductBatchController extends Controller
{
    /**
     * Display a listing of the resource.
     */
    public function index()
    {
        //
        $batches = ProductBatch::all();
        return response()->json([
            'data'=>$batches,
        ]);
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
            'product_id' => 'nullable|exists:products,id',
            'variant_id' => 'nullable|exists:product_variants,id',
            'batch_number' => 'nullable|string|max:255|unique:product_batches,batch_number',
            'manufacture_date' => 'nullable|date',
            'expiry_date' => 'nullable|date|after_or_equal:manufacture_date',
            'quantity' => 'required|numeric|min:1',
            'remarks' => 'nullable|string|max:500',
            // Newly added fields for product_batches
            'warehouse_location' => 'nullable|string|max:100',
            'rack_number' => 'nullable|string|max:100',
            'base_price' => 'nullable|numeric|min:0',
            'lot_number' => 'nullable|string|max:100',
        ]);

        DB::transaction(function () use (&$validated) {
            // 🧩 Step 1: Determine variant ID (handle non-variant products)
            $variantId = $validated['variant_id'] ?? null;

            if (! $variantId && isset($validated['product_id'])) {
                $variant = ProductVariant::where('product_id', $validated['product_id'])->first();

                if (!$variant) {
                    $product = Product::find($validated['product_id']);
                    $variant = ProductVariant::create([
                        'product_id' => $product->id,
                        'sku' => $product->sku_prefix.'-DEFAULT',
                        'is_active' => true,
                    ]);
                }

                $variantId = $variant->id;
            }

            // 🧩 Step 2: Auto-generate Batch Number (if not provided)
            if (empty($validated['batch_number'])) {
                $prefix = 'B'.now()->format('md'); // e.g., B1022 (Oct 22)
                $countToday = ProductBatch::whereDate('created_at', today())->count() + 1;
                $validated['batch_number'] = strtoupper($prefix.'-'.str_pad($countToday, 3, '0', STR_PAD_LEFT));
                // Example: B1022-001
            }

            // 🧩 Step 3: Create Product Batch
            $batch = ProductBatch::create([
                'variant_id' => $variantId,
                'batch_number' => $validated['batch_number'],
                'manufacture_date' => $validated['manufacture_date'] ?? null,
                'expiry_date' => $validated['expiry_date'] ?? null,
                'quantity' => $validated['quantity'],
                'remarks' => $validated['remarks'] ?? null,
                'warehouse_location' => $validated['warehouse_location'] ?? null,
                'rack_number' => $validated['rack_number'] ?? null,
                'base_price' => $validated['base_price'] ?? null,
                'lot_number' => $validated['lot_number'] ?? null,
            ]);

            // 🧩 Step 4: Log Stock Movement — inventory auto-updates via model
            StockMovement::create([
                'variant_id' => $variantId,
                'movement_type' => 'in',
                'quantity' => $validated['quantity'],
                'reference_type' => 'batch:'.$batch->batch_number,
            ]);
        });

        return response()->json([
            'success' => true,
            'message' => 'New batch added and inventory updated automatically.',
            'data' => null,
            'errors' => null,
        ], 201);
    }

    /**
     * Display the specified resource.
     */
    public function show(ProductBatch $productBatch)
    {
        //
    }

    /**
     * Show the form for editing the specified resource.
     */
    public function edit(ProductBatch $productBatch)
    {
        //
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(Request $request, ProductBatch $productBatch)
    {
        //
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(ProductBatch $productBatch)
    {
        //
    }
}
