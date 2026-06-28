<?php

namespace App\Http\Controllers\Pos;
use App\Http\Controllers\Controller;
use App\Models\BorrowItem;
use App\Models\CatalogProductArticleLot;
use App\Models\Category;
use App\Models\Customer;
use App\Models\CustomerLedger;
use App\Models\CustomerLedgerTransaction;
use App\Models\CustomerType;
use App\Models\Invoice;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\Sale;
use App\Models\SaleItem;
use App\Models\SalePayment;
use App\Models\SaleTax;
use App\Models\StockMovement;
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
        // Step 1: Customer type lookup
        // =============================
        $typeSlug = $request->query('customer_type');
        $searchQuery = $request->query('search');

        if (!$typeSlug) {
            return response()->json([
                'success' => true,
                'message' => 'You must add customer type and products prices for customer type',
                'data' => [],
            ], 200);
        }

        $customerType = CustomerType::where('name', 'like', $typeSlug)->first();

        if (!$customerType) {
            return response()->json([
                'success' => false,
                'message' => "Customer type '{$typeSlug}' not found.",
                'data' => [],
            ], 404);
        }

        $customerTypeId = $customerType->id;

        // =============================
        // Step 2: Optional category filter
        // =============================
        $categoryName = $request->query('category');
        $categoryId = null;

        if ($categoryName && strtolower($categoryName) !== 'all') {
            $category = Category::where('name', 'like', $categoryName)->first();

            if (!$category) {
                return response()->json([
                    'success' => false,
                    'message' => "Category '{$categoryName}' not found.",
                    'data' => [],
                ], 404);
            }

            $categoryId = $category->id;
        }
        // =============================
        // Step 3: Pagination params
        // =============================
        $perPage = $request->query('limit', 10);
        // =============================
        // Step 4: Query with SQL Filtering
        // =============================
        $productsQuery = Product::query()
            // Must have valid price
            ->whereHas('prices', function ($q) use ($customerTypeId) {
                $q->where('customer_type_id', $customerTypeId)
                    ->whereNotNull('price')
                    ->where('price', '>', 0);
            })
            // Must have stock
            ->where(function ($query) {
                // Non-variant stock
                $query->where(function ($q) {
                    $q->where('is_variant_product', false)
                        ->whereHas('variants.inventory', function ($inv) {
                            $inv->where('current_stock', '>', 0);
                        });
                })

                    // Variant stock
                    ->orWhere(function ($q) {
                    $q->where('is_variant_product', true)
                        ->whereHas('variants', function ($variant) {
                            $variant->where('is_active', true)
                                ->whereNotNull('variant_value_id')
                                ->whereHas('inventory', function ($inv) {
                                    $inv->where('current_stock', '>', 0);
                                });
                        });
                })

                    // Catalogue stock
                    ->orWhere(function ($q) {
                    $q->whereHas('articles.lots', function ($lot) {
                        $lot->where('is_active', true)
                            ->where('quantity', '>', 0);
                    });
                });
            })

            ->with([
                'category:id,name',
                'brand:id,name',
                'unit:id,name',
                'type:id,name',
                'taxType:id,name,rate',
                'images:id,imageable_id,imageable_type,image_url,created_at',
                'activeStockCheck.flaggedBy',
                'variants.activeStockCheck.flaggedBy',
                'articles.lots.activeStockCheck.flaggedBy',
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

                'articles' => function ($q) {
                    $q->where('is_active', true)
                        ->select('id', 'product_id', 'article_number', 'is_active')
                        ->with([
                            'lots' => fn($lq) => $lq->where('is_active', true),
                            'images:id,imageable_id,imageable_type,image_url,created_at',
                        ]);
                },
            ])

            ->select(
                'id',
                'name',
                'category_id',
                'brand_id',
                'unit_id',
                'base_unit_value',
                'base_unit_name',
                'is_variant_product',
                'tax_type_id',
                'product_type_id'
            );

        // =============================
        // Step 4.5: Apply Search Filter
        // =============================
        if ($searchQuery) {
            $productsQuery->where(function ($q) use ($searchQuery) {
                $q->where('name', 'like', "%{$searchQuery}%")
                    // Search in category name
                    ->orWhereHas('category', function ($categoryQuery) use ($searchQuery) {
                        $categoryQuery->where('name', 'like', "%{$searchQuery}%");
                    })
                    // Search in brand name
                    ->orWhereHas('brand', function ($brandQuery) use ($searchQuery) {
                        $brandQuery->where('name', 'like', "%{$searchQuery}%");
                    })
                    // Search in unit name
                    ->orWhereHas('unit', function ($unitQuery) use ($searchQuery) {
                        $unitQuery->where('name', 'like', "%{$searchQuery}%");
                    })
                    // Search in product type
                    ->orWhereHas('type', function ($typeQuery) use ($searchQuery) {
                        $typeQuery->where('name', 'like', "%{$searchQuery}%");
                    })
                    // Search in variant SKU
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
                    // Search in article numbers (for catalogue products)
                    ->orWhereHas('articles', function ($articleQuery) use ($searchQuery) {
                        $articleQuery->where('article_number', 'like', "%{$searchQuery}%");
                    })
                    // Search in lot numbers (for catalogue products)
                    ->orWhereHas('articles.lots', function ($lotQuery) use ($searchQuery) {
                        $lotQuery->where('lot_number', 'like', "%{$searchQuery}%");
                    });
            });
        }

        if ($categoryId) {
            $productsQuery->where('category_id', $categoryId);
        }

        $products = $productsQuery
            ->orderByDesc('id')
            ->paginate($perPage);
        // =============================
        // Step 5: Transform response (FULL ORIGINAL STRUCTURE)
        // =============================
        $formatted = $products->getCollection()->map(function ($product) use ($customerTypeId) {

            $price = optional($product->prices->first())->price ?? 0;
            $productType = strtolower(optional($product->type)->name);
            $baseData = [
                'product_id' => $product->id,
                'name' => $product->name,
                'category' => optional($product->category)->name,
                'brand' => optional($product->brand)->name,
                'product_type' => $productType,
                'is_variant_product' => $product->is_variant_product,
                'customer_type_id' => (int) $customerTypeId,
                'price' => (float) $price,
                'tax_type' => optional($product->taxType)->name,
                'tax_rate' => (float) (optional($product->taxType)->rate ?? 0),
                'unit' => optional($product->unit)->name,
                'base_unit' => $product->base_unit_name,
                'base_unit_value' => $product->base_unit_value,
                'has_baseUnit' => !empty($product->base_unit_value),
                'is_catalogue_product' => false,
            ];
            // ─── Global stock check (cascades: product → variants → lots) ───
            if ($product->activeStockCheck->first()) {
                $check = $product->activeStockCheck->first();
                $baseData['stock_check'] = $check ? [
                    'is_flagged' => true,
                    'check_id' => $check->id,
                    'status' => $check->status,
                    'flagged_by' => $check->flaggedBy->name,
                    'flagged_at' => $check->flagged_at->toDateTimeString(),
                ] : ['is_flagged' => false];
            }
            $globalCheck = $product->activeStockCheck->first()
                ?? $product->variants->flatMap->activeStockCheck->first()
                ?? $product->articles->flatMap(fn($a) => $a->lots)->flatMap->activeStockCheck->first();

            $baseData['is_flagged'] = $globalCheck ? true : false;

            // =============================
            // Catalogue products
            // =============================
            if ($productType === 'catalogue') {

                $baseData['is_catalogue_product'] = true;

                $articles = $product->articles ?? collect();

                $totalStock = $articles->flatMap(fn($a) => $a->lots ?? collect())
                    ->sum('quantity');

                $latestImage = $articles->flatMap(fn($a) => $a->images ?? collect())
                    ->sortBy('created_at')
                    ->last();

                $baseData['image_url'] = $latestImage
                    ? asset('storage/' . $latestImage->image_url)
                    : null;

                $baseData['current_stock'] = (int) $totalStock;

                $baseData['articles'] = $articles->map(function ($article) {

                    $lots = $article->lots ?? collect();
                    $articleStock = $lots->sum('quantity');

                    return [
                        'article_id' => $article->id,
                        'article_number' => $article->article_number,
                        'current_stock' => (int) $articleStock,
                        'lots' => $lots->map(function ($lot) {
                            $check = $lot->activeStockCheck->first();
                            return [
                                'lot_id' => $lot->id,
                                'lot_number' => $lot->lot_number,
                                'quantity' => (int) $lot->quantity,
                                'warehouse_location' => $lot->warehouse_location ?? '',
                                'rack_number' => $lot->rack_number ?? '',
                                // ✅ Per-lot check
                                'stock_check' => $check ? [
                                    'is_flagged' => true,
                                    'check_id' => $check->id,
                                    'status' => $check->status,
                                    'flagged_by' => $check->flaggedBy->name,
                                    'flagged_at' => $check->flagged_at->toDateTimeString(),
                                ] : ['is_flagged' => false],
                            ];
                        })->values()->all(),
                        'images' => ($article->images ?? collect())
                            ->map(fn($img) => asset('storage/' . $img->image_url))
                            ->values()
                            ->all(),
                    ];
                })->values();

                return $baseData;
            }

            // =============================
            // Non-variant product
            // =============================
            if (!$product->is_variant_product) {

                $variant = $product->variants->first();
                $inventory = $variant?->inventory;
                $primary = $product->images->sortBy('created_at')->last();
                $baseData['image_url'] = $primary
                    ? asset('storage/' . $primary->image_url)
                    : null;

                $baseData['current_stock'] = (int) ($inventory?->current_stock ?? 0);

                $baseData['variants'] = [
                    [
                        'variant_id' => $variant?->id,
                        'attribute' => null,
                        'value' => 'Default',
                        'sku' => $variant?->sku,
                        'current_stock' => (int) ($inventory?->current_stock ?? 0),
                    ]
                ];
                return $baseData;
            }

            // =============================
            // Variant products
            // =============================
            $inStockVariants = $product->variants
                ->filter(
                    fn($variant) =>
                    $variant->is_active &&
                    $variant->variant_value_id &&
                    ($variant->inventory?->current_stock ?? 0) > 0
                )
                ->map(function ($variant) {
                    $check = $variant->activeStockCheck->first();
                    return [
                        'variant_id' => $variant->id,
                        'attribute' => optional(optional($variant->value)->attribute)->name,
                        'value' => optional($variant->value)->value,
                        'sku' => $variant->sku,
                        'current_stock' => (int) ($variant->inventory?->current_stock ?? 0),
                        // ✅ Per-variant check
                        'stock_check' => $check ? [
                            'is_flagged' => true,
                            'check_id' => $check->id,
                            'status' => $check->status,
                            'flagged_by' => $check->flaggedBy->name,
                            'flagged_at' => $check->flagged_at->toDateTimeString(),
                        ] : ['is_flagged' => false],
                    ];
                })
                ->values();
            $primary = $product->images->sortBy('created_at')->last();
            $baseData['image_url'] = $primary
                ? asset('storage/' . $primary->image_url)
                : null;

            $baseData['variants'] = $inStockVariants;

            return $baseData;
        });
        $products->setCollection($formatted);
        // =============================
        // Final Response
        // =============================
        return response()->json([
            'success' => true,
            'message' => 'Products fetched successfully',
            'data' => $products->items(),
            'pagination' => [
                'current_page' => $products->currentPage(),
                'per_page' => $products->perPage(),
                'total' => $products->total(),
                'last_page' => $products->lastPage(),
                'has_more' => $products->hasMorePages(),
                'next_page' => $products->hasMorePages()
                    ? $products->currentPage() + 1
                    : null,
            ],
            'search_query' => $searchQuery, // Optional: include search term in response
        ]);
    }

    public function sell(Request $request)
    {
        $validated = $request->validate([
            'customer_id' => 'nullable|exists:customers,id',
            'items' => 'required|array|min:1',

            'items.*.product_type' => 'required|string|in:single,variant,borrowed,catalogue',
            'items.*.id' => 'nullable|integer|min:1',

            'items.*.borrow' => 'nullable|array',
            'items.*.borrow.item_name' => 'required_if:items.*.product_type,borrowed|string|max:255',
            'items.*.borrow.supplier_name' => 'nullable|string|max:255',
            'items.*.borrow.purchase_price' => 'required_if:items.*.product_type,borrowed|numeric|min:1',

            'items.*.quantity' => 'required|numeric|min:1',
            'items.*.price' => 'required|numeric|min:0',
            'items.*.tax_rate' => 'nullable|numeric|min:0',

            'payments' => 'nullable|array|min:1',
            'sale_tax_amount' => 'nullable|numeric',
            'sale_tax_percent' => 'nullable|numeric',
        ]);

        DB::beginTransaction();

        try {
            $customer = Customer::find($validated['customer_id'] ?? null);
            $sale = Sale::create([
                'customer_id' => $customer?->id,
                'user_id' => auth()->id(),
                'sale_date' => now(),
                'total_amount' => 0,
                'discount_amount' => 0,
                'tax_amount' => 0,
                'grand_total' => 0,
                'payment_method' => 'none',
                'status' => 'unpaid',
            ]);
            $totalAmount = 0;
            foreach ($validated['items'] as $item) {

                $qty = (float) $item['quantity'];
                $price = (float) $item['price'];
                $taxRate = ($item['tax_rate'] ?? 0) / 100;

                $itemTaxAmount = $taxRate * ($price * $qty);
                $itemTotal = ($price * $qty) + $itemTaxAmount;

                $totalAmount += $itemTotal;

                /* =====================================================
                 | BORROWED
                 ===================================================== */
                if ($item['product_type'] === 'borrowed') {

                    $borrowItem = BorrowItem::create([
                        'sale_id' => $sale->id,
                        'item_name' => $item['borrow']['item_name'],
                        'supplier_name' => $item['borrow']['supplier_name'] ?? null,
                    ]);

                    SaleItem::create([
                        'sale_id' => $sale->id,
                        'itemable_id' => $borrowItem->id,
                        'itemable_type' => BorrowItem::class,
                        'quantity' => $qty,
                        'unit_price' => $price,
                        'cost_price' => $item['borrow']['purchase_price'],
                        'tax_rate' => $item['tax_rate'] ?? 0,
                        'tax_amount' => $itemTaxAmount,
                        'total_price' => $itemTotal,
                    ]);

                    continue;
                }

                /* =====================================================
                 | CATALOGUE (LOT BASED)
                 ===================================================== */
                if ($item['product_type'] === 'catalogue') {

                    $lot = CatalogProductArticleLot::lockForUpdate()->find($item['id']);

                    if (!$lot || !$lot->is_active || $lot->quantity < $qty) {
                        throw new \Exception('Insufficient catalogue lot stock');
                    }

                    $lot->decrement('quantity', $qty);

                    $stockLots = \App\Models\StockLot::where('itemable_type', CatalogProductArticleLot::class)
                        ->where('itemable_id', $lot->id)
                        ->where('remaining_qty', '>', 0)
                        ->orderBy('created_at', 'asc')
                        ->lockForUpdate()
                        ->get();

                    $remainingToFulfill = $qty;
                    $totalCost = 0;

                    foreach ($stockLots as $sLot) {
                        $take = min($remainingToFulfill, $sLot->remaining_qty);
                        $totalCost += ($take * $sLot->cost_price);
                        $sLot->decrement('remaining_qty', $take);
                        $remainingToFulfill -= $take;
                        if ($remainingToFulfill <= 0)
                            break;
                    }

                    // $costPrice = $qty > 0 ? round($totalCost / $qty, 2) : 0;

                    SaleItem::create([
                        'sale_id' => $sale->id,
                        'itemable_id' => $lot->id,
                        'itemable_type' => CatalogProductArticleLot::class,
                        'quantity' => $qty,
                        'unit_price' => $price,
                        'cost_price' => 0,
                        'tax_rate' => $item['tax_rate'] ?? 0,
                        'tax_amount' => $itemTaxAmount,
                        'total_price' => $itemTotal,
                    ]);

                    continue;
                }

                /* =====================================================
                 | SINGLE / VARIANT
                 ===================================================== */
                if ($item['product_type'] === 'variant') {
                    $variant = ProductVariant::with('inventory')->find($item['id']);
                } else {
                    $variant = ProductVariant::with('inventory')
                        ->where('product_id', $item['id'])
                        ->first();
                }

                if (!$variant || !$variant->inventory || $variant->inventory->current_stock < $qty) {
                    throw new \Exception('Insufficient product stock');
                }

                $stockLots = \App\Models\StockLot::where('itemable_type', ProductVariant::class)
                    ->where('itemable_id', $variant->id)
                    ->where('remaining_qty', '>', 0)
                    ->orderBy('created_at', 'asc')
                    ->lockForUpdate()
                    ->get();

                $remainingToFulfill = $qty;
                $totalCost = 0;
                foreach ($stockLots as $sLot) {
                    $take = min($remainingToFulfill, $sLot->remaining_qty);
                    $totalCost += ($take * $sLot->cost_price);
                    $sLot->decrement('remaining_qty', $take);
                    $remainingToFulfill -= $take;
                    if ($remainingToFulfill <= 0)
                        break;
                }
                $costPrice = $qty > 0 ? round($totalCost / $qty, 2) : 0;
                SaleItem::create([
                    'sale_id' => $sale->id,
                    'itemable_id' => $variant->id,
                    'itemable_type' => ProductVariant::class,
                    'quantity' => $qty,
                    'unit_price' => $price,
                    'cost_price' => $costPrice,
                    'tax_rate' => $item['tax_rate'] ?? 0,
                    'tax_amount' => $itemTaxAmount,
                    'total_price' => $itemTotal,
                ]);
                StockMovement::create([
                    'variant_id' => $variant->id,
                    'movement_type' => 'out',
                    'quantity' => $qty,
                    'reference_type' => Sale::class,
                    'reference_id' => $sale->id,
                ]);
            }
            /* =============================
             | SALE TAX
             ============================= */
            $saleTaxAmount = 0;
            if (!empty($validated['sale_tax_amount'])) {
                $saleTax = SaleTax::create([
                    'sale_id' => $sale->id,
                    'rate' => $validated['sale_tax_percent'] ?? 0,
                    'amount' => $validated['sale_tax_amount'],
                ]);
                $saleTaxAmount = $saleTax->amount;
            }
            $grandTotal = $totalAmount + $saleTaxAmount;
            $sale->update([
                'total_amount' => $totalAmount,
                'grand_total' => $grandTotal,
            ]);
            /* =============================
             | PAYMENTS
             ============================= */
            $paidAmount = 0;
            $methods = [];
            foreach ($validated['payments'] ?? [] as $payment) {
                $paidAmount += $payment['amount'];
                $methods[] = $payment['method'];
                SalePayment::create([
                    'sale_id' => $sale->id,
                    'payment_method' => $payment['method'],
                    'amount' => $payment['amount'],
                    'received_by' => auth()->id(),
                    'payment_date' => now(),
                ]);
            }
            $sale->update([
                'payment_method' => count(array_unique($methods)) === 1
                    ? ($methods[0] ?? 'none')
                    : 'multiple',
            ]);

            /* =============================
             | LEDGER & STATUS UPDATE
             ============================= */
            if ($customer) {
                $ledger = CustomerLedger::firstOrCreate(['customer_id' => $customer->id]);
                $preSaleBalance = (float) $ledger->balance;
                // 1) Evaluate Advance
                $advanceAvailable = $preSaleBalance < 0 ? abs($preSaleBalance) : 0;
                
                // 2) How much of the UNPAID portion can be covered by advance?
                $unpaidPortion = max(0, $grandTotal - $paidAmount);
                $coveredByAdvance = min($advanceAvailable, $unpaidPortion);

                // 3) Create SalePayment for the advance portion
                // (The cash portion $paidAmount was already handled in the payments loop above)
                if ($coveredByAdvance > 0) {
                    SalePayment::create([
                        'sale_id' => $sale->id,
                        'payment_method' => 'advance_allocation',
                        'amount' => $coveredByAdvance,
                        'received_by' => auth()->id(),
                        'payment_date' => now(),
                    ]);
                    
                }


                // 4) Update Sale Status
                $totalEffectivePayments = $paidAmount + $coveredByAdvance;
                
                if ($totalEffectivePayments <= 0) {
                    $status = 'unpaid';
                } elseif ($totalEffectivePayments >= $grandTotal) {
                    $status = 'paid';
                } else {
                    $status = 'partial';
                }
                
                $sale->update(['status' => $status]);

                // 5) Ledger Net Balance Math
                // ALWAYS debit the full sale amount (Customer owes for the purchase)
                if ($grandTotal > 0) {
                    $ledger->balance += $grandTotal;
                    $ledger->save();
                    
                    \App\Models\CustomerLedgerTransaction::create([
                        'customer_id'   => $customer->id,
                        'sale_id'       => $sale->id,
                        'type'          => 'debit',
                        'amount'        => $grandTotal,
                        'balance_after' => $ledger->balance,
                        'remarks'       => 'Sale Charges',
                    ]);
                }

                // ALWAYS credit the paid amount (Customer paid)
                if ($paidAmount > 0) {
                    $ledger->balance -= $paidAmount;
                    $ledger->save();
                    
                    \App\Models\CustomerLedgerTransaction::create([
                        'customer_id'   => $customer->id,
                        'sale_id'       => $sale->id,
                        'type'          => 'credit',
                        'amount'        => $paidAmount,
                        'balance_after' => $ledger->balance,
                        'remarks'       => 'Payment Received',
                    ]);
                }
            } else {
                // Walk-in customer: just use the raw paid amount for status
                $sale->update([
                    'status' => $paidAmount == 0
                        ? 'unpaid'
                        : ($paidAmount < $grandTotal ? 'partial' : 'paid'),
                ]);
            }
            /* =============================
             | INVOICE
             ============================= */
            $invoice = Invoice::create([
                'sale_id' => $sale->id,
                'invoice_number' => Invoice::generateNumber(),
            ]);
            DB::commit();
            return response()->json([
                'success' => true,
                'message' => 'Sale recorded successfully',
                'data' => ['invoice_number' => $invoice->invoice_number],
            ]);
        } catch (\Throwable $e) {
            DB::rollBack();
            return response()->json([
                'success' => false,
                'message' => $e->getMessage(),
            ], 400);
        }
    }
    // public function sell(Request $request)
    // {
    //     // =============================
    //     // Step 1: Validate request
    //     // =============================
    //     $validated = $request->validate([
    //         'customer_id' => 'nullable|exists:customers,id',
    //         'items' => 'required|array|min:1',
    //         'items.*.is_variant' => 'nullable|boolean',
    //         'items.*.is_borrowed_item' => 'nullable|boolean',
    //         // ID is required ONLY when NOT borrowed
    //         'items.*.id' => 'nullable|integer|min:1',
    //         'items.*.borrow' => 'nullable|array',
    //         'items.*.borrow.item_name' => 'required_if:items.*.is_borrowed_item,true|string|max:255',
    //         'items.*.borrow.supplier_name' => 'nullable|string|max:255',
    //         'items.*.quantity' => 'required|numeric|min:1',
    //         'items.*.price' => 'required|numeric|min:0',
    //         'items.*.tax_rate' => 'nullable|numeric|min:0',
    //         'payments' => 'nullable|array|min:1',
    //         'sale_tax_amount' => 'nullable|numeric',
    //         'sale_tax_percent' => 'nullable|numeric',
    //     ]);
    //     DB::beginTransaction();
    //     $customer = Customer::find($validated['customer_id'] ?? null);
    //     // =============================
    //     // Step 2: Create Sale
    //     // =============================
    //     $sale = Sale::create([
    //         'customer_id' => $customer->id ?? null,
    //         'user_id' => auth()->id(),
    //         'sale_date' => now(),
    //         'total_amount' => 0,
    //         'discount_amount' => 0,
    //         'tax_amount' => 0,
    //         'grand_total' => 0,
    //         'payment_method' => 'none',
    //         'status' => 'unpaid',
    //     ]);
    //     // Optional sale-level tax
    //     $saleTaxAmount = 0;
    //     // =============================
    //     // Step 3: Process Sale Items
    //     // =============================
    //     $totalAmount = 0;
    //     foreach ($validated['items'] as $item) {
    //         $isBorrowed = $item['is_borrowed_item'] ?? false;
    //         // Calculate totals
    //         $taxRate = ($item['tax_rate'] ?? 0) / 100;
    //         $itemTaxAmount = $taxRate * ($item['price'] * $item['quantity']);
    //         $itemTotal = ($item['price'] * $item['quantity']) + $itemTaxAmount;
    //         $totalAmount += $itemTotal;
    //         // =============================
    //         // BORROWED ITEM
    //         // =============================
    //         if ($isBorrowed) {
    //             // Create borrow item (sale-owned)
    //             $borrowItem = BorrowItem::create([
    //                 'sale_id' => $sale->id,
    //                 'item_name' => $item['borrow']['item_name'],
    //                 'supplier_name' => $item['borrow']['supplier_name'] ?? null,
    //             ]);
    //             // Create sale item WITHOUT variant
    //             $saleItem = SaleItem::create([
    //                 'sale_id' => $sale->id,
    //                 'variant_id' => null,
    //                 'is_borrowed_item' => true,
    //                 'borrow_item_id' => $borrowItem->id,
    //                 'quantity' => $item['quantity'],
    //                 'unit_price' => $item['price'],
    //                 'tax_rate' => $item['tax_rate'] ?? 0,
    //                 'tax_amount' => $itemTaxAmount,
    //                 'total_price' => $itemTotal,
    //             ]);
    //             continue; // VERY IMPORTANT
    //         }
    //         // =============================
    //         // NORMAL INVENTORY ITEM
    //         // =============================
    //         if ($item['is_variant']) {
    //             $variant = ProductVariant::with('inventory')->find($item['id']);
    //         } else {
    //             $variant = ProductVariant::with('inventory')
    //                 ->where('product_id', $item['id'])
    //                 ->first();
    //         }
    //         if (!$variant) {
    //             DB::rollBack();
    //             return response()->json([
    //                 'success' => false,
    //                 'message' => "Product/Variant ID {$item['id']} not found.",
    //             ], 400);
    //         }
    //         // Stock check
    //         $inventory = $variant->inventory;
    //         if (!$inventory || $inventory->current_stock < $item['quantity']) {
    //             DB::rollBack();
    //             return response()->json([
    //                 'success' => false,
    //                 'message' => "Insufficient stock for product: {$variant->product->name}",
    //             ], 400);
    //         }
    //         // Create sale item
    //         SaleItem::create([
    //             'sale_id' => $sale->id,
    //             'variant_id' => $variant->id,
    //             'is_borrowed_item' => false,
    //             'quantity' => $item['quantity'],
    //             'unit_price' => $item['price'],
    //             'tax_rate' => $item['tax_rate'],
    //             'tax_amount' => $itemTaxAmount,
    //             'total_price' => $itemTotal,
    //         ]);
    //         // Stock movement
    //         StockMovement::create([
    //             'variant_id' => $variant->id,
    //             'movement_type' => 'out',
    //             'quantity' => $item['quantity'],
    //             'reference_type' => Sale::class,
    //             'reference_id' => $sale->id,
    //         ]);
    //     }
    //     // =============================
    //     // Step 4: Update Sale Totals
    //     // =============================
    //     if (!empty($validated['sale_tax_amount'])) {
    //         $tax_percentage = ($validated['sale_tax_amount'] / $totalAmount) * 100;
    //         $saleTax = SaleTax::create([
    //             'sale_id' => $sale->id,
    //             'name' => null,
    //             'rate' => $validated['sale_tax_percent'] ?? $tax_percentage,
    //             'amount' => $validated['sale_tax_amount'],
    //         ]);
    //         $saleTaxAmount = $saleTax->amount;
    //     }
    //     $grandTotal = $totalAmount + $saleTaxAmount;
    //     $sale->update([
    //         'total_amount' => $totalAmount,
    //         'grand_total' => $grandTotal,
    //     ]);
    //     // =============================
    //     // Step 5: Record Payments
    //     // =============================
    //     $paidAmount = 0;
    //     $paymentMethods = [];
    //     if (!empty($validated['payments'])) {
    //         foreach ($validated['payments'] as $payment) {
    //             $paidAmount += $payment['amount'];
    //             SalePayment::create([
    //                 'sale_id' => $sale->id,
    //                 'payment_method' => $payment['method'],
    //                 'amount' => $payment['amount'],
    //                 'card_type' => $payment['card_type'] ?? null,
    //                 'payment_option_id' => $payment['payment_option_id'] ?? null,
    //                 'received_by' => auth()->id(),
    //                 'payment_date' => now(),
    //             ]);
    //             $paymentMethods[] = $payment['method'];
    //         }
    //     }

    //     // =============================
    //     // Step 6: Update Sale Status & Method
    //     // =============================
    //     $status = $paidAmount == 0 ? 'unpaid' : ($paidAmount < $grandTotal ? 'partial' : 'paid');
    //     // $uniqueMethods = array_unique($paymentMethods);
    //     $finalMethod = !empty($paymentMethods) ? (count(array_unique($paymentMethods)) === 1 ? $paymentMethods[0] : 'multiple') : 'none';
    //     $sale->update([
    //         'status' => $status,
    //         'payment_method' => $finalMethod,
    //     ]);

    //     // =============================
    //     // Step 7: Handle Customer Ledger & Transactions
    //     // =============================

    //     if ($customer) {
    //         // Positive → OWES, Negative → Overpaid
    //         $balanceChange = $grandTotal - $paidAmount;

    //         if ($balanceChange != 0) {

    //             $ledger = CustomerLedger::firstOrCreate(
    //                 ['customer_id' => $customer->id],
    //                 ['balance' => 0]
    //             );

    //             // Update balance using your new meaning
    //             $ledger->balance += $balanceChange;
    //             $ledger->save();

    //             CustomerLedgerTransaction::create([
    //                 'customer_id' => $customer->id,
    //                 'sale_id' => $sale->id,
    //                 'type' => $balanceChange >= 0 ? 'debit' : 'credit', // credit = overpaid, debit = owes
    //                 'amount' => abs($balanceChange),
    //                 'balance_after' => $ledger->balance,
    //                 'remarks' => $balanceChange >= 0
    //                     ? 'Customer Owes for Sale'
    //                     : 'Customer Overpaid',
    //             ]);
    //         }
    //     }

    //     // =============================
    //     // Step 7: Handle Invoice with unique numbers
    //     // =============================
    //     $invoiceNumber = Invoice::generateNumber();
    //     $invoice = Invoice::create([
    //         'sale_id' => $sale->id,
    //         'invoice_number' => $invoiceNumber,
    //     ]);

    //     DB::commit();

    //     // =============================
    //     // Step 8: Load Related Records
    //     // =============================
    //     // $sale->load([
    //     //     'customer',
    //     //     'items',
    //     //     'payments',
    //     //     'taxes',
    //     // ]);

    //     return response()->json([
    //         'success' => true,
    //         'message' => 'Sale recorded successfully',
    //         'data' => [
    //             'invoice_number' => $invoice->invoice_number,
    //             // 'sale' => $sale,
    //         ],
    //     ]);
    // }
    public function sales()
    {
        $sales = Sale::with(['customer', 'items', 'payments.paymentOption', 'taxes'])->orderBy('id', 'desc')->get();

        return response()->json([
            'success' => true,
            'data' => $sales,
        ]);
    }
}
