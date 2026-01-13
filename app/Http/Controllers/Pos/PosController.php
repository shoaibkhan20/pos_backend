<?php

namespace App\Http\Controllers\Pos;

use App\Http\Controllers\Controller;
use App\Models\BorrowItem;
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
        // 🧩 Step 1: Customer type lookup
        // =============================
        $typeSlug = $request->query('customer_type');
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
        // 🧩 Step 3: Fetch products
        // =============================
        $productsQuery = Product::with([
            'category:id,name',
            'brand:id,name',
            'unit:id,name',
            'taxType:id,name,rate',
            'images:id,imageable_id,imageable_type,image_url,is_primary,display_order',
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
            ->select('id', 'name', 'category_id', 'brand_id', 'unit_id', 'base_unit_value', 'base_unit_name', 'is_variant_product', 'tax_type_id');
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
                'unit' => optional($product->unit)->name,
                'base_unit' => $product->base_unit_name ?? null,
                'base_unit_value' => $product->base_unit_value ?? null,
                'has_baseUnit' => !empty($product->base_unit_value),
            ];

            $primary = $product->images->firstWhere('is_primary', true) ?? $product->images->first();
            $baseData['image_url'] = $primary ? asset('storage/' . $primary->image_url) : null;

            // 🧩 CASE 1: Non-variant product
            if (!$product->is_variant_product) {
                $variant = $product->variants->first();
                $inventory = $variant?->inventory;
                if (!$inventory || $inventory->current_stock <= 0) {
                    return null;
                }

                $baseData['current_stock'] = (int) ($inventory?->current_stock ?? 0);
                $baseData['variants'] = [
                    [
                        'variant_id' => $variant->id ?? null,
                        'attribute' => null,
                        'value' => 'Default',
                        'sku' => $variant?->sku,
                        'current_stock' => (int) ($inventory?->current_stock ?? 0),

                    ],
                ];
                return $baseData;
            }
            // 🧩 CASE 2: Variant-based product
            $inStockVariants = $product->variants
                ->filter(
                    fn($variant) => $variant->is_active &&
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
                        'current_stock' => (int) ($inventory?->current_stock ?? 0),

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

    /**
     * Create New Sale.
     */
    public function sell(Request $request)
    {
        // =============================
        // Step 1: Validate request
        // =============================
        $validated = $request->validate([
            'customer_id' => 'nullable|exists:customers,id',
            'items' => 'required|array|min:1',
            'items.*.is_variant' => 'nullable|boolean',
            'items.*.is_borrowed_item' => 'nullable|boolean',
            // ID is required ONLY when NOT borrowed
            'items.*.id' => 'nullable|integer|min:1',
            'items.*.borrow' => 'nullable|array',
            'items.*.borrow.item_name' => 'required_if:items.*.is_borrowed_item,true|string|max:255',
            'items.*.borrow.supplier_name' => 'nullable|string|max:255',
            'items.*.quantity' => 'required|numeric|min:1',
            'items.*.price' => 'required|numeric|min:0',
            'items.*.tax_rate' => 'nullable|numeric|min:0',
            'payments' => 'nullable|array|min:1',
            'sale_tax_amount' => 'nullable|numeric',
            'sale_tax_percent' => 'nullable|numeric',
        ]);
        DB::beginTransaction();
        $customer = Customer::find($validated['customer_id'] ?? null);
        // =============================
        // Step 2: Create Sale
        // =============================
        $sale = Sale::create([
            'customer_id' => $customer->id ?? null,
            'user_id' => auth()->id(),
            'sale_date' => now(),
            'total_amount' => 0,
            'discount_amount' => 0,
            'tax_amount' => 0,
            'grand_total' => 0,
            'payment_method' => 'none',
            'status' => 'unpaid',
        ]);
        // Optional sale-level tax
        $saleTaxAmount = 0;
        // =============================
        // Step 3: Process Sale Items
        // =============================
        $totalAmount = 0;
        foreach ($validated['items'] as $item) {
            $isBorrowed = $item['is_borrowed_item'] ?? false;
            // Calculate totals
            $taxRate = ($item['tax_rate'] ?? 0) / 100;
            $itemTaxAmount = $taxRate * ($item['price'] * $item['quantity']);
            $itemTotal = ($item['price'] * $item['quantity']) + $itemTaxAmount;
            $totalAmount += $itemTotal;
            // =============================
            // BORROWED ITEM
            // =============================
            if ($isBorrowed) {
                // Create borrow item (sale-owned)
                $borrowItem = BorrowItem::create([
                    'sale_id' => $sale->id,
                    'item_name' => $item['borrow']['item_name'],
                    'supplier_name' => $item['borrow']['supplier_name'] ?? null,
                ]);
                // Create sale item WITHOUT variant
                $saleItem = SaleItem::create([
                    'sale_id' => $sale->id,
                    'variant_id' => null,
                    'is_borrowed_item' => true,
                    'borrow_item_id' => $borrowItem->id,
                    'quantity' => $item['quantity'],
                    'unit_price' => $item['price'],
                    'tax_rate' => $item['tax_rate'] ?? 0,
                    'tax_amount' => $itemTaxAmount,
                    'total_price' => $itemTotal,
                ]);
                continue; // VERY IMPORTANT
            }
            // =============================
            // NORMAL INVENTORY ITEM
            // =============================
            if ($item['is_variant']) {
                $variant = ProductVariant::with('inventory')->find($item['id']);
            } else {
                $variant = ProductVariant::with('inventory')
                    ->where('product_id', $item['id'])
                    ->first();
            }
            if (!$variant) {
                DB::rollBack();
                return response()->json([
                    'success' => false,
                    'message' => "Product/Variant ID {$item['id']} not found.",
                ], 400);
            }
            // Stock check
            $inventory = $variant->inventory;
            if (!$inventory || $inventory->current_stock < $item['quantity']) {
                DB::rollBack();
                return response()->json([
                    'success' => false,
                    'message' => "Insufficient stock for product: {$variant->product->name}",
                ], 400);
            }
            // Create sale item
            SaleItem::create([
                'sale_id' => $sale->id,
                'variant_id' => $variant->id,
                'is_borrowed_item' => false,
                'quantity' => $item['quantity'],
                'unit_price' => $item['price'],
                'tax_rate' => $item['tax_rate'],
                'tax_amount' => $itemTaxAmount,
                'total_price' => $itemTotal,
            ]);
            // Stock movement
            StockMovement::create([
                'variant_id' => $variant->id,
                'movement_type' => 'out',
                'quantity' => $item['quantity'],
                'reference_type' => Sale::class,
                'reference_id' => $sale->id,
            ]);
        }
        // =============================
        // Step 4: Update Sale Totals
        // =============================
        if (!empty($validated['sale_tax_amount'])) {
            $tax_percentage = ($validated['sale_tax_amount'] / $totalAmount) * 100;
            $saleTax = SaleTax::create([
                'sale_id' => $sale->id,
                'name' => null,
                'rate' => $validated['sale_tax_percent'] ?? $tax_percentage,
                'amount' => $validated['sale_tax_amount'],
            ]);
            $saleTaxAmount = $saleTax->amount;
        }
        $grandTotal = $totalAmount + $saleTaxAmount;
        $sale->update([
            'total_amount' => $totalAmount,
            'grand_total' => $grandTotal,
        ]);
        // =============================
        // Step 5: Record Payments
        // =============================
        $paidAmount = 0;
        $paymentMethods = [];
        if (!empty($validated['payments'])) {
            foreach ($validated['payments'] as $payment) {
                $paidAmount += $payment['amount'];
                SalePayment::create([
                    'sale_id' => $sale->id,
                    'payment_method' => $payment['method'],
                    'amount' => $payment['amount'],
                    'card_type' => $payment['card_type'] ?? null,
                    'payment_option_id' => $payment['payment_option_id'] ?? null,
                    'received_by' => auth()->id(),
                    'payment_date' => now(),
                ]);
                $paymentMethods[] = $payment['method'];
            }
        }

        // =============================
        // Step 6: Update Sale Status & Method
        // =============================
        $status = $paidAmount == 0 ? 'unpaid' : ($paidAmount < $grandTotal ? 'partial' : 'paid');
        // $uniqueMethods = array_unique($paymentMethods);
        $finalMethod = !empty($paymentMethods) ? (count(array_unique($paymentMethods)) === 1 ? $paymentMethods[0] : 'multiple') : 'none';
        $sale->update([
            'status' => $status,
            'payment_method' => $finalMethod,
        ]);

        // =============================
        // Step 7: Handle Customer Ledger & Transactions
        // =============================

        if ($customer) {
            // Positive → OWES, Negative → Overpaid
            $balanceChange = $grandTotal - $paidAmount;

            if ($balanceChange != 0) {

                $ledger = CustomerLedger::firstOrCreate(
                    ['customer_id' => $customer->id],
                    ['balance' => 0]
                );

                // Update balance using your new meaning
                $ledger->balance += $balanceChange;
                $ledger->save();

                CustomerLedgerTransaction::create([
                    'customer_id' => $customer->id,
                    'sale_id' => $sale->id,
                    'type' => $balanceChange >= 0 ? 'debit' : 'credit', // credit = overpaid, debit = owes
                    'amount' => abs($balanceChange),
                    'balance_after' => $ledger->balance,
                    'remarks' => $balanceChange >= 0
                        ? 'Customer Owes for Sale'
                        : 'Customer Overpaid',
                ]);
            }
        }

        // =============================
        // Step 7: Handle Invoice with unique numbers
        // =============================
        $invoiceNumber = Invoice::generateNumber();
        $invoice = Invoice::create([
            'sale_id' => $sale->id,
            'invoice_number' => $invoiceNumber,
        ]);

        DB::commit();

        // =============================
        // Step 8: Load Related Records
        // =============================
        // $sale->load([
        //     'customer',
        //     'items',
        //     'payments',
        //     'taxes',
        // ]);

        return response()->json([
            'success' => true,
            'message' => 'Sale recorded successfully',
            'data' => [
                'invoice_number' => $invoice->invoice_number,
                // 'sale' => $sale,
            ],
        ]);
    }

    public function sales()
    {
        $sales = Sale::with(['customer', 'items', 'payments.paymentOption', 'taxes'])->orderBy('id', 'desc')->get();

        return response()->json([
            'success' => true,
            'data' => $sales,
        ]);
    }
}
