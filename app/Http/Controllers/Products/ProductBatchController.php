<?php

namespace App\Http\Controllers\Products;

use App\Http\Controllers\Controller;
use App\Models\Inventory;
use App\Models\Product;
use App\Models\ProductBatch;
use App\Models\ProductVariant;
use App\Models\StockMovement;
use App\Models\VariantValue;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ProductBatchController extends Controller
{
    /**
     * Display a listing of the resource.
     */
    public function index()
    {
        //
        $batches = ProductBatch::orderByDesc('id')->tap(fn ($query) => $this->applySearch($query))->paginate($this->pageSize());

        return response()->json([
            'data' => $batches->items(),
            'pagination' => $this->pagination($batches),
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
            'product_id' => 'required|exists:products,id',
            'batch_number' => 'nullable|unique:product_batches,batch_number',
            'warehouse_location' => 'nullable|string',
            'rack_number' => 'nullable|string',
            'base_price' => 'nullable|numeric',
            'lot_number' => 'nullable|string',
            'manufacture_date' => 'nullable|date',
            'quantity' => 'nullable|integer|min:0',
            'purchase_price' => 'nullable|numeric|min:0',
            'selling_price' => 'nullable|numeric|min:0',
            'applicable_tax' => 'nullable|numeric|min:0|max:100',
            'supplier_id' => 'nullable|exists:suppliers,id',
            'received_date' => 'nullable|date',
            'received_by' => 'nullable|exists:users,id',
            'status' => 'nullable|string',
            'remarks' => 'nullable|string',
            'attribute_id' => 'nullable',
            'variants' => 'nullable|array',
        ]);

        DB::beginTransaction();

        $product = Product::findOrFail($validated['product_id']);
        $user = $request->user();

        // Generate batch number
        $prefix = 'B'.now()->format('md');
        $countToday = ProductBatch::whereDate('created_at', today())->count() + 1;
        $batchNumber = strtoupper($prefix.'-'.str_pad($countToday, 3, '0', STR_PAD_LEFT));

        // Determine if batch has variants
        $hasVariants = ! empty($validated['variants']);

        // Create ProductBatch
        $batch = ProductBatch::create([
            'product_id' => $product->id,
            'has_variation' => $hasVariants,
            'batch_number' => $validated['batch_number'] ?? $batchNumber,
            'warehouse_location' => $validated['warehouse_location'] ?? null,
            'rack_number' => $validated['rack_number'] ?? null,
            'base_price' => $validated['base_price'] ?? null,
            'lot_number' => $validated['lot_number'] ?? null,
            'manufacture_date' => $validated['manufacture_date'] ?? null,
            'quantity' => $hasVariants ? 0 : ($validated['quantity'] ?? 0), // quantity stored at variant level if has variants
            'purchase_price' => $validated['purchase_price'] ?? null,
            'selling_price' => $validated['selling_price'] ?? null,
            'applicable_tax' => $validated['applicable_tax'] ?? null,
            'supplier_id' => $validated['supplier_id'] ?? null,
            'received_date' => $validated['received_date'],
            'received_by' => $validated['received_by'] ?? $user->id,
            'status' => $validated['status'] ?? 'active',
            'remarks' => $validated['remarks'] ?? null,
            'has_variations' => $hasVariants,
        ]);
        $createdVariants = [];
        $totalQuantity = 0;
        if ($hasVariants) {
            foreach ($validated['variants'] as $v) {
                $variant = $this->resolveVariant($product, $v, $validated['attribute_id']);
                $batchVariant = $batch->Batchvariants()->create([
                    'variant_id' => $variant->id,
                    'quantity' => $v['quantity'],
                    'base_price' => $v['base_price'] ?? $validated['base_price'] ?? null,
                    'selling_price' => $v['selling_price'] ?? $validated['selling_price'] ?? null,
                    'applicable_tax' => $v['applicable_tax'] ?? $validated['applicable_tax'] ?? null,
                ]);
                // Record stock movement for each variant
                $this->recordStockMovement($variant->id, $v['quantity'], $batch->id);
                $createdVariants[] = $batchVariant;
                $totalQuantity += $v['quantity'];
            }
            $batch->update(['quantity' => $totalQuantity]);
        } else {
            // Record stock movement for default variant
            $defaultVariant = ProductVariant::where('product_id', $product->id)->first();
            $this->recordStockMovement($defaultVariant->id, $validated['quantity'] ?? 0, $batch->id);
        }

        DB::commit();

        return response()->json([
            'success' => true,
            'message' => 'Batch created successfully',
            'data' => [
                'batch' => $batch,
                'variants' => $createdVariants,
            ],
        ], 201);
    }

    // public function store(Request $request)
    // {
    //     $validated = $request->validate([
    //         'product_id' => 'required|exists:products,id',
    //         'batch_number' => 'nullable|unique:product_batches,batch_number',
    //         'warehouse_location' => 'nullable|string',
    //         'rack_number' => 'nullable|string',
    //         'base_price' => 'nullable|numeric',
    //         'lot_number' => 'nullable|string',
    //         'manufacture_date' => 'nullable|date',
    //         'expiry_date' => 'nullable|date|after_or_equal:manufacture_date',
    //         'quantity' => 'nullable|integer|min:0',
    //         'purchase_price' => 'nullable|numeric|min:0',
    //         'selling_price' => 'nullable|numeric|min:0',
    //         'applicable_tax' => 'nullable|numeric|min:0|max:100',
    //         'supplier_id' => 'nullable|exists:suppliers,id',
    //         'received_date' => 'nullable|date',
    //         'received_by' => 'nullable|exists:users,id',
    //         'status' => 'nullable|string',
    //         'remarks' => 'nullable|string',
    //         'attribute_id'=> 'nullable',
    //         'variants' => 'nullable|array',
    //     ]);

    //     DB::beginTransaction();

    //     $product = Product::findOrFail($validated['product_id']);
    //     $createdBatches = [];
    //     $user = $request->user();
    //     // 🧩 CASE 1: Variants provided
    //     if (! empty($validated['variants'])) {
    //         foreach ($validated['variants'] as $v) {
    //             // Batch
    //             $prefix = 'B'.now()->format('md');
    //             $countToday = ProductBatch::whereDate('created_at', today())->count() + 1;
    //             $batchNumber = strtoupper($prefix.'-'.str_pad($countToday, 3, '0', STR_PAD_LEFT));
    //             $variant = $this->resolveVariant($product, $v , $validated['attribute_id']);
    //             $batch = ProductBatch::create([
    //                 // 'product_id' => $product->id,
    //                 'variant_id' => $variant->id,
    //                 'batch_number' => $validated['batch_number'] ?? $batchNumber,
    //                 'warehouse_location' => $validated['warehouse_location'] ?? null,
    //                 'rack_number' => $validated['rack_number'] ?? null,
    //                 'base_price' => $validated['base_price'] ?? null,
    //                 'lot_number' => $validated['lot_number'] ?? null,
    //                 'manufacture_date' => $validated['manufacture_date'] ?? null,
    //                 'expiry_date' => $validated['expiry_date'] ?? null,
    //                 'quantity' => $v['quantity'],
    //                 'purchase_price' => $validated['purchase_price'] ?? null,
    //                 'selling_price' => $validated['selling_price'] ?? null,
    //                 'applicable_tax' => $validated['applicable_tax'] ?? null,
    //                 'supplier_id' => $validated['supplier_id'] ?? null,
    //                 'received_date' => $validated['received_date'],
    //                 'received_by' => $validated['received_by'] ?? $user->id,
    //                 'status' => $validated['status'] ?? 'active',
    //                 'remarks' => $validated['remarks'] ?? null,
    //             ]);
    //             // Record stock movement (movement_type = 'in')
    //             $this->recordStockMovement($variant->id, $v['quantity'], $batch->id);
    //             $createdBatches[] = $batch;
    //         }
    //     }
    //     // 🧩 CASE 2: No variants — use default variant
    //     else {
    //         $defaultVariant = ProductVariant::where('product_id', $product->id)->first();
    //         // Batch
    //         $prefix = 'B'.now()->format('md');
    //         $countToday = ProductBatch::whereDate('created_at', today())->count() + 1;
    //         $batchNumber = strtoupper($prefix.'-'.str_pad($countToday, 3, '0', STR_PAD_LEFT));
    //         $batch = ProductBatch::create([
    //             // 'product_id' => $product->id,
    //             'variant_id' => $defaultVariant->id,
    //             'batch_number' => $validated['batch_number'] ?? $batchNumber,
    //             'warehouse_location' => $validated['warehouse_location'] ?? null,
    //             'rack_number' => $validated['rack_number'] ?? null,
    //             'base_price' => $validated['base_price'] ?? null,
    //             'lot_number' => $validated['lot_number'] ?? null,
    //             'manufacture_date' => $validated['manufacture_date'] ?? null,
    //             'expiry_date' => $validated['expiry_date'] ?? null,
    //             'quantity' => $validated['quantity'] ?? 0,
    //             'purchase_price' => $validated['purchase_price'] ?? null,
    //             'selling_price' => $validated['selling_price'] ?? null,
    //             'applicable_tax' => $validated['applicable_tax'] ?? null,
    //             'supplier_id' => $validated['supplier_id'] ?? null,
    //             'received_date' => $validated['received_date'],
    //             'received_by' => $validated['received_by'],
    //             'status' => $validated['status'] ?? 'active',
    //             'remarks' => $validated['remarks'] ?? null,
    //         ]);
    //         $this->recordStockMovement($defaultVariant->id, $validated['quantity'] ?? 0, $batch->id);
    //         $createdBatches[] = $batch;
    //     }

    //     DB::commit();

    //     return response()->json([
    //         'success' => true,
    //         'message' => 'Batch(es) created successfully',
    //         'data' => $createdBatches,
    //     ], 201);

    // }

    /**
     * 🧠 Variant resolution logic (simplified)
     * Supports:
     *  - existing variant_value_id
     *  - new variant_value (string)
     */
    /**
     * 🧠 Simplified Variant Resolution
     * - Reads attribute_id from parent request if not in each variant
     */
    protected function resolveVariant($product, array $v, ?int $parentAttributeId = null)
    {
        try {
            // Step 1 — Validate Required Inputs
            $attributeId = $parentAttributeId ?? $v['attribute_id'] ?? null;

            if (empty($attributeId)) {
                throw ValidationException::withMessages([
                    'attribute_id' => ['The attribute_id field is required.'],
                ]);
            }

            if (empty($v['variant_value'])) {
                throw ValidationException::withMessages([
                    'variant_value' => ['The variant_value field is required.'],
                ]);
            }

            // Step 2 — Find or Create Variant Value
            $variantValue = VariantValue::firstOrCreate([
                'attribute_id' => $attributeId,
                'value' => $v['variant_value'],
            ]);

            if (! $variantValue) {
                throw new \RuntimeException('Failed to create or retrieve the variant value.');
            }

            // Step 3 — Locate Existing Product Variant
            $variant = ProductVariant::where('product_id', $product->id)
                ->where('variant_value_id', $variantValue->id)
                ->first();

            // Step 4 — Create variant if missing
            if (! $variant) {
                $variant = ProductVariant::create([
                    'product_id' => $product->id,
                    'variant_value_id' => $variantValue->id,
                    'sku' => $product->sku_prefix.'-'
                        .strtoupper(substr($variantValue->value, 0, 3))
                        .rand(100, 999),
                    'is_active' => true,
                ]);

                if (! $variant) {
                    throw new \RuntimeException('Failed to create product variant.');
                }
            }

            return $variant;

        } catch (\Throwable $e) {
            // Re-throw so your global API exception handler
            // can generate uniform API responses for the mobile app.
            throw $e;
        }
    }

    /**
     * 📦 Record Stock Movement (inventory auto-updates via observer)
     */
    protected function recordStockMovement(int $variantId, int $quantity, int $batchId)
    {
        if ($quantity <= 0) {
            return;
        }
        StockMovement::create([
            'variant_id' => $variantId,
            'movement_type' => 'in',
            'quantity' => $quantity,
            'reference_type' => ProductBatch::class,
            'reference_id' => $batchId,
        ]);
    }

    // public function store(Request $request)
    // {
    //     $validated = $request->validate([
    //         'product_id' => 'nullable|exists:products,id',
    //         'variant_id' => 'nullable|exists:product_variants,id',
    //         'batch_number' => 'nullable|string|max:255|unique:product_batches,batch_number',
    //         'manufacture_date' => 'nullable|date',
    //         'expiry_date' => 'nullable|date|after_or_equal:manufacture_date',
    //         'quantity' => 'required|numeric|min:1',
    //         'remarks' => 'nullable|string|max:500',
    //         // Newly added fields for product_batches
    //         'warehouse_location' => 'nullable|string|max:100',
    //         'rack_number' => 'nullable|string|max:100',
    //         'base_price' => 'nullable|numeric|min:0',
    //         'lot_number' => 'nullable|string|max:100',
    //     ]);

    //     DB::transaction(function () use (&$validated) {
    //         // 🧩 Step 1: Determine variant ID (handle non-variant products)
    //         $variantId = $validated['variant_id'] ?? null;

    //         if (! $variantId && isset($validated['product_id'])) {
    //             $variant = ProductVariant::where('product_id', $validated['product_id'])->first();

    //             if (!$variant) {
    //                 $product = Product::find($validated['product_id']);
    //                 $variant = ProductVariant::create([
    //                     'product_id' => $product->id,
    //                     'sku' => $product->sku_prefix.'-DEFAULT',
    //                     'is_active' => true,
    //                 ]);
    //             }

    //             $variantId = $variant->id;
    //         }

    //         // 🧩 Step 2: Auto-generate Batch Number (if not provided)
    //         if (empty($validated['batch_number'])) {
    //             $prefix = 'B'.now()->format('md'); // e.g., B1022 (Oct 22)
    //             $countToday = ProductBatch::whereDate('created_at', today())->count() + 1;
    //             $validated['batch_number'] = strtoupper($prefix.'-'.str_pad($countToday, 3, '0', STR_PAD_LEFT));
    //             // Example: B1022-001
    //         }

    //         // 🧩 Step 3: Create Product Batch
    //         $batch = ProductBatch::create([
    //             'variant_id' => $variantId,
    //             'batch_number' => $validated['batch_number'],
    //             'manufacture_date' => $validated['manufacture_date'] ?? null,
    //             'expiry_date' => $validated['expiry_date'] ?? null,
    //             'quantity' => $validated['quantity'],
    //             'remarks' => $validated['remarks'] ?? null,
    //             'warehouse_location' => $validated['warehouse_location'] ?? null,
    //             'rack_number' => $validated['rack_number'] ?? null,
    //             'base_price' => $validated['base_price'] ?? null,
    //             'lot_number' => $validated['lot_number'] ?? null,
    //         ]);

    //         // 🧩 Step 4: Log Stock Movement — inventory auto-updates via model
    //         StockMovement::create([
    //             'variant_id' => $variantId,
    //             'movement_type' => 'in',
    //             'quantity' => $validated['quantity'],
    //             'reference_type' => 'batch:'.$batch->batch_number,
    //         ]);
    //     });

    //     return response()->json([
    //         'success' => true,
    //         'message' => 'New batch added and inventory updated automatically.',
    //         'data' => null,
    //         'errors' => null,
    //     ], 201);
    // }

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
