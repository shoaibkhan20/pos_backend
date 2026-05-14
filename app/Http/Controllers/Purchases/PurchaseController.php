<?php

namespace App\Http\Controllers\Purchases;

use App\Http\Controllers\Controller;
use App\Http\Services\SupplierLedgerService;
use App\Http\Services\SupplierPaymentAllocationService;
use App\Models\CatalogProductArticleLot;
use App\Models\Product;
use App\Models\ProductBatch;
use App\Models\ProductVariant;
use App\Models\Purchase;
use App\Models\PurchaseItem;
use App\Models\PurchaseItemReceiving;
use App\Models\StockMovement;
use App\Models\SupplierAccount;
use App\Models\SupplierPayment;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;
use App\Models\SupplierAccountTransaction;
use Carbon\Carbon;

class PurchaseController extends Controller
{
    protected SupplierLedgerService $ledgerService;
    protected SupplierPaymentAllocationService $paymentAllocationService;
    public function __construct(SupplierLedgerService $ledgerService, SupplierPaymentAllocationService $paymentAllocationService)
    {
        $this->ledgerService = $ledgerService;
        $this->paymentAllocationService = $paymentAllocationService;
    }

    public function index(Request $request)
    {
        // Optional filters
        $query = Purchase::query()->with([
            'supplier:id,name',
            'products.batch:id,batch_number',
            'payments.payment:id,amount,supplier_account_id',
        ]);
        // Filter by date
        if ($request->filled('from_date')) {
            $query->whereDate('invoice_date', '>=', $request->from_date);
        }
        if ($request->filled('to_date')) {
            $query->whereDate('invoice_date', '<=', $request->to_date);
        }
        // Filter by supplier
        if ($request->filled('supplier_id')) {
            $query->where('supplier_id', $request->supplier_id);
        }
        $purchases = $query->orderBy('id', 'desc')->get();
        $data = $purchases->map(function ($purchase) {
            // Calculate upfront payment used
            $usedPayment = $purchase->payments
                ->whereIn('type', ['credit','debit'])
                ->sum('amount');
            $pendingPayment = $purchase->due_amount;

            return [
                'id' => $purchase->id,
                'date' => Carbon::parse($purchase->invoice_date)->format('Y-m-d'),
                'invoice_no' => $purchase->invoice_no,
                // 'location' => $purchase->products->first()?->batch->warehouse_location ?? null,
                'supplier' => $purchase->supplier->name ?? null,
                'purchase_status' => $purchase->status,
                'payment_status' => $purchase->payment_status,
                'upfront_payment' => [
                    'used' => round($usedPayment),
                    'pending' => $pendingPayment,
                ],
                'grand_total' => $purchase->total_amount,
                'payment_due' => $purchase->due_amount,
            ];
        });

        return response()->json([
            'success' => true,
            'data' => $data,
        ]);
    }

    /**
     * Store a new purchase with items, create batches and update inventory.
     */
    // public function store(Request $request)
    // {
    //     $validated = $request->validate([
    //         'supplier_id' => 'required|exists:suppliers,id',
    //         'invoice_number' => 'nullable|string|max:255',
    //         'purchase_date' => 'required|date',
    //         'purchase_status'=>'nullable|in:received,ordered,pending',
    //         'payment_status'=>'nullable|in:paid,partial,pending',
    //         'items' => 'required|array|min:1',
    //         'items.*.product_id' => 'required|exists:products,id',
    //         'items.*.variant_id' => 'nullable|integer',
    //         'items.*.quantity' => 'required|integer|min:1',
    //         'items.*.purchase_price' => 'required|numeric|min:0',
    //         'items.*.sale_price' => 'nullable|numeric|min:0',
    //         'items.*.tax_percent' => 'nullable|numeric|min:0',
    //         'items.*.batch_number' => 'nullable|string|max:100',
    //         'items.*.warehouse_location' => 'nullable|string|max:255',
    //         'items.*.rack_number' => 'nullable|string|max:255',
    //         'items.*.base_price' => 'nullable|numeric',
    //         'items.*.lot_number' => 'nullable|string|max:255',
    //         'items.*.manufacture_date' => 'nullable|date',
    //         'items.*.expiry_date' => 'nullable|date',
    //         'items.*.received_date' => 'nullable|date',
    //         'items.*.received_by' => 'nullable|integer|exists:users,id',
    //         'items.*.remarks' => 'nullable|string',
    //         'items.*.status' => 'nullable|in:ordered,received,returned',
    //         'payments'=>'nullable|array',
    //         'payments.*.amount'=>'required|numeric|min:0.01',
    //         'payments.*.payment_date'=>'required|date',
    //         'payments.*.payment_method'=>'required|in:cash,bank_transfer,cheque,mobile_wallet',
    //         'payments.*.notes'=>'nullable|string',
    //         'payments.*.receipt_image'=>'nullable|image|mimes:jpeg,png,jpg,pdf|max:2048',
    //     ]);
    //     DB::beginTransaction();
    //     try {
    //         // Create Purchase
    //         $purchase = Purchase::create([
    //             'supplier_id' => $validated['supplier_id'],
    //             'invoice_number' => $validated['invoice_number'] ?? null,
    //             'invoice_date' => $validated['purchase_date'],
    //             'total_amount' => 0,
    //             // 'total_tax' => 0,
    //             'status' => $validated['purchase_status'] ?? 'received',
    //             'payment_status' => $validated['purchase_status'] ?? 'pending',
    //         ]);
    //         $user = $request->user();
    //         $totalAmount = 0;
    //         foreach ($validated['items'] as $item) {
    //             $product = Product::findOrFail($item['product_id']);
    //             // Batch number
    //             $prefix = 'B'.now()->format('md');
    //             $countToday = ProductBatch::whereDate('created_at', today())->count() + 1;
    //             $batchNumber = strtoupper($prefix.'-'.str_pad($countToday, 3, '0', STR_PAD_LEFT));
    //             $batchNumToUse = $item['batch_number'] ?? $batchNumber;
    //             // Determine if product has variants
    //             $hasVariants = ! empty($validated['variant_id']);
    //             // Create batch
    //             $batch = ProductBatch::create([
    //                 'product_id' => $product->id,
    //                 'has_variation' => $hasVariants,
    //                 'batch_number' => $batchNumToUse,
    //                 'warehouse_location' => $item['warehouse_location'] ?? null,
    //                 'rack_number' => $item['rack_number'] ?? null,
    //                 'base_price' => $item['base_price'] ?? $item['purchase_price'],
    //                 'lot_number' => $item['lot_number'] ?? null,
    //                 'manufacture_date' => $item['manufacture_date'] ?? null,
    //                 'expiry_date' => $item['expiry_date'] ?? null,
    //                 'quantity' => $hasVariants ? 0 : $item['quantity'],
    //                 'purchase_price' => $item['purchase_price'],
    //                 'selling_price' => $item['sale_price'] ?? null,
    //                 'applicable_tax' => $item['tax_percent'] ?? 0,
    //                 'supplier_id' => $validated['supplier_id'],
    //                 'received_date' => $item['received_date'] ?? $validated['purchase_date'],
    //                 'received_by' => $item['received_by'] ?? $user->id,
    //                 'status' => 'active',
    //                 'remarks' => $item['remarks'] ?? null,
    //                 'has_variations' => $hasVariants,
    //             ]);
    //             $qty = $item['quantity'];
    //             $unitPrice = $item['purchase_price'];
    //             $taxPercent = $item['tax_percent'] ?? 0;
    //             // $lineTax = round(($unitPrice * $qty) * ($taxPercent / 100), 2);
    //             // $lineSubtotal = round(($unitPrice * $qty) + $lineTax, 2);
    //             // Create Purchase Item
    //             $purchaseItem = PurchaseItem::create([
    //                 'purchase_id' => $purchase->id,
    //                 'product_id' => $product->id,
    //                 'batch_id' => $batch->id,
    //                 'quantity' => $qty,
    //                 'purchase_price' => $unitPrice,
    //                 'sale_price' => $item['sale_price'] ?? 0,
    //                 'tax_percent' => $taxPercent,
    //                 // 'subtotal' => $lineSubtotal,
    //                 'status' => $item['status'] ?? 'received',
    //             ]);
    //             // Determine variant_id for StockMovement
    //             $variantId = $item['variant_id'] ?? null;
    //             if (empty($variantId) && !$product->is_variant_product) {
    //                 $variantId = $product->variants->first()->id;
    //             }
    //             // Create Stock Movement (auto-increments stock)
    //             StockMovement::create([
    //                 'variant_id' => $variantId,
    //                 'movement_type' => 'in',
    //                 'quantity' => $qty,
    //                 'reference_type' => ProductBatch::class,
    //                 'reference_id' => $batch->id,
    //             ]);
    //             $totalAmount += $unitPrice * $qty;
    //         }
    //         // Update purchase totals
    //         $purchase->total_amount = $totalAmount;
    //         // $purchase->status = 'pending';
    //         $purchase->save();
    //         DB::commit();
    //         return response()->json([
    //             'success' => true,
    //             'message' => 'Purchase created successfully.',
    //             'data' => ['purchase' => $purchase->load(['products.product', 'products.batch', 'supplier'])],
    //             'errors' => [],
    //         ], 201);
    //     } catch (\Throwable $e) {
    //         DB::rollBack();
    //         return response()->json([
    //             'success' => false,
    //             'message' => 'Failed to create purchase.',
    //             'data' => null,
    //             'errors' => [$e->getMessage()],
    //         ], 500);
    //     }
    // }
    public function store(Request $request)
    {
        $validated = $request->validate([
            'supplier_id' => 'required|exists:suppliers,id',
            'invoice_number' => 'nullable|string|max:255',
            'purchase_date' => 'required|date',
            'purchase_status' => 'nullable|in:received,ordered,pending',
            'payment_status' => 'nullable|in:paid,partial,pending',
            'items' => 'required|array|min:1',
            'items.*.product_id' => 'nullable|exists:products,id',
            'items.*.variant_id' => 'nullable|integer|exists:product_variants,id',
            // CATALOGUE
            'items.*.article_id' => 'nullable|exists:catalog_product_articles,id',
            'items.*.lot_number' => 'nullable|string|max:255',
            'items.*.quantity' => 'required|integer|min:1',
            'items.*.tax_percent' => 'nullable|numeric|min:0',
            'items.*.batch_number' => 'nullable|string|max:100',
            'items.*.warehouse_location' => 'nullable|string|max:255',
            'items.*.rack_number' => 'nullable|string|max:255',
            'items.*.manufacture_date' => 'nullable|date',
            'items.*.expiry_date' => 'nullable|date',
            'items.*.received_date' => 'nullable|date',
            'items.*.received_by' => 'nullable|integer|exists:users,id',
            'items.*.remarks' => 'nullable|string',
            'items.*.status' => 'nullable|in:ordered,received,pending',
            'payment' => 'nullable|array',
            'payment.amount' => 'required_with:payment|numeric|min:1',
            'payment.payment_date' => 'required_with:payment|date',
            'payment.payment_method' => 'required_with:payment|in:cash,bank_transfer,cheque,mobile_wallet',
            'payment.notes' => 'nullable|string',
            'payment.receipt_image' => 'nullable|image|mimes:jpeg,png,jpg,pdf|max:2048',
        ]);
        DB::beginTransaction();
        try {
            // -----------------------------------
            // 1) CREATE PURCHASE
            // -----------------------------------
            $purchase = Purchase::create([
                'supplier_id' => $validated['supplier_id'],
                'invoice_no' => $validated['invoice_number'] ?? null,
                'invoice_date' => $validated['purchase_date'],
                'total_amount' => 0,
                'due_amount' => 0,
                'status' => $validated['purchase_status'] ?? 'ordered',
                'payment_status' => 'due',
            ]);
            $user = $request->user();
            $totalAmount = 0;
            // -----------------------------------
            // 2) PROCESS ITEMS, CREATE BATCHES + STOCK
            // -----------------------------------
            foreach ($validated['items'] as $item) {
                $qty = $item['quantity'];
                $unitPrice = $item['purchase_price'] ?? 0;
                // Variant resolution
                $variantId = $item['variant_id'] ?? null;
                /**
                 * =========================================
                 * CATALOGUE PRODUCT → ARTICLE LOT
                 * =========================================
                 */
                if (!empty($item['article_id'])) {
                    $lot = CatalogProductArticleLot::where('article_id', $item['article_id'])
                        ->where('lot_number', $item['lot_number'])
                        ->lockForUpdate()
                        ->first();
                    if ($lot) {
                        $lot->increment('quantity', $qty);
                    } else {
                        $lot = CatalogProductArticleLot::create([
                            'article_id' => $item['article_id'],
                            'lot_number' => $item['lot_number'],
                            'quantity' => $qty,
                            'supplier_id' => $validated['supplier_id'] ?? null,
                            'warehouse_location' => $item['warehouse_location'] ?? null,
                            'rack_number' => $item['rack_number'] ?? null,
                            'status' => 'active',
                        ]);
                    }
                    PurchaseItem::create([
                        'purchase_id' => $purchase->id,
                        'itemable_id' => $lot->id,
                        'itemable_type' => CatalogProductArticleLot::class,
                        'quantity' => $qty,
                        'received_quantity' => 0,
                        'tax_percent' => $item['tax_percent'] ?? 0,
                        'status' => $item['status'] ?? $purchase->status,
                    ]);
                    $totalAmount += ($qty * $unitPrice);
                    continue;
                }
                $product = Product::findOrFail($item['product_id']);
                // Always resolve a variant if not provided
                if (!$variantId) {
                    $variant = $product->defaultVariant()->first()
                        ?? $product->variants()->first();
                    if (!$variant) {
                        throw new \Exception("No variant found for product ID {$product->id}");
                    }
                    $variantId = $variant->id;
                }
                $purchaseItem = PurchaseItem::create([
                    'purchase_id' => $purchase->id,
                    'itemable_type' => ProductVariant::class,
                    'itemable_id' => $variantId,
                    'batch_id' => null,
                    'quantity' => $qty,
                    'received_quantity' => 0,
                    'tax_percent' => $item['tax_percent'] ?? 0,
                    'status' => $item['status'] ?? $purchase->status,
                ]);
                $totalAmount += ($qty * $unitPrice);
            }
            // Update total amount
            $purchase->update(['total_amount' => $totalAmount]);
            // -----------------------------------
            // SUPPLIER ACCOUNT / LEDGER SETUP
            // -----------------------------------
            $account = SupplierAccount::firstOrCreate(
                ['supplier_id' => $validated['supplier_id']],
                ['balance' => 0]
            );
            // -----------------------------------
            // 5) PROCESS PAYMENTS
            // -----------------------------------
            $totalPayments = 0;
            if (!empty($validated['payment'])) {
                $paymentData = $validated['payment']; // single object
                $receiptPath = null;
                if (!empty($paymentData['receipt_image'])) {
                    $receiptPath = $paymentData['receipt_image']->store('supplier_payments', 'public');
                }
                // Create SupplierPayment
                $payment = SupplierPayment::create([
                    'supplier_account_id' => $account->id,
                    'amount' => $paymentData['amount'],
                    'payment_method' => $paymentData['payment_method'],
                    'payment_date' => $paymentData['payment_date'],
                    'notes' => $paymentData['notes'] ?? null,
                    'receipt_image' => $receiptPath,
                ]);
                $totalPayments = $payment->amount;
                // Create ledger credit entry
                $this->ledgerService->credit(
                    $account,
                    $paymentData['amount'],
                    $payment,
                    'Purchase time payment',
                    $purchase->id,
                );
            }
            // -----------------------------------
            // 6) HANDLE DUE AMOUNT CALCULATION
            // -----------------------------------
            // if ($totalPayments > 0) {
            //     if ($totalPayments < $totalAmount) {
            //         $due = $totalAmount - $totalPayments;
            //         $purchase->update(['due_amount' => $due, 'payment_status' => 'partial']);
            //     } elseif ($totalPayments == $totalAmount) {
            //         $purchase->update(['due_amount' => 0, 'payment_status' => 'paid']);
            //     } else {
            //         // Overpayment → supplier advance credit already in ledger
            //         $purchase->update(['due_amount' => 0, 'payment_status' => 'paid']);
            //     }
            // } else {
            //     $due = $totalAmount;
            //     $purchase->update(['due_amount' => $due, 'payment_status' => 'due']);
            // }

            DB::commit();

            return response()->json([
                'success' => true,
                'message' => 'Purchase created successfully.',
                'data' => [
                    'purchase' => $purchase->load(['products.itemable', 'products.batch', 'supplier', 'payments']),
                ],
                'errors' => [],
            ], 201);
        } catch (\Throwable $e) {
            DB::rollBack();
            return response()->json([
                'success' => false,
                'message' => 'Failed to create purchase.',
                'data' => null,
                'errors' => [$e->getMessage()],
            ], 500);
        }
    }

    public function show($id)
    {
        $purchase = Purchase::with([
            'supplier:id,name,phone,email',
            'products.batch', // batch relationship
            'payments.payment:id,amount,payment_method,payment_date,notes,receipt_image',
        ])->findOrFail($id);
        // Payment summaries
        $totalPaid = $purchase->payments
            ->where('type', 'debit')
            ->sum('amount');
        $upfrontCredit = $purchase->payments
            ->where('type', 'credit')
            ->sum('amount');
        // Map items using PurchaseItem accessors
        $items = $purchase->products->map(function ($p) {
            $name = match (true) {
                $p->isProduct() => $p->product?->name ?? 'Unknown',
                $p->isVariant() => $p->productVariation?->product->name ?? 'Unknown',
                $p->isCatalogueLot() => sprintf(
                    '%s | %s | %s',
                    $p->catalogueLot?->article?->product?->name ?? 'Unknown Product',
                    $p->catalogueLot?->article?->article_number ?? 'Unknown Article',
                    $p->catalogueLot?->lot_number ?? 'Unknown Lot'
                ),
                default => 'Unknown',
            };
            $variant_id = $p->isVariant() ? $p->itemable->id : null;
            $product_id = match (true) {
                $p->isVariant() => $p->itemable->product->id ?? null,
                $p->isProduct() => $p->itemable->id,
                $p->isCatalogueLot() => $p->itemable->article->product_id ?? null,
                default => null,
            };
            return [
                'purchase_item_id' => $p->id,
                'type' => class_basename($p->itemable_type),
                'product_id' => $product_id,
                'variant_id' => $variant_id,
                'name' => $name,
                'quantity' => $p->quantity,
                'received_quantity' => $p->totalReceivedQuantity(),
                'returns_quantity' => $p->totalReturnsQuantity(),
                'tax_percent' => $p->tax_percent,
                'status' => $p->status,
                'batch' => $p->batch ? [
                    'id' => $p->batch->id,
                    'batch_number' => $p->batch->batch_number,
                    'warehouse_location' => $p->batch->warehouse_location,
                    'rack_number' => $p->batch->rack_number,
                    'base_price' => $p->batch->base_price,
                    'expiry_date' => $p->batch->expiry_date,
                ] : null,
            ];
        });

        return response()->json([
            'success' => true,
            'message' => 'Purchase details retrieved successfully.',
            'data' => [
                'id' => $purchase->id,
                'invoice_number' => $purchase->invoice_no,
                'purchase_date' => Carbon::parse($purchase->invoice_date)->format('Y-m-d'),
                'status' => $purchase->status,
                'payment_status' => $purchase->payment_status,
                'supplier' => [
                    'id' => $purchase->supplier->id ?? null,
                    'name' => $purchase->supplier->name ?? null,
                ],
                'totals' => [
                    'grand_total' => $purchase->total_amount,
                    'paid' => $totalPaid,
                    'upfront_received' => $upfrontCredit,
                    'due' => $purchase->due_amount,
                ],
                'items' => $items,
                'payments' => $purchase->payments
                    ->where('type', 'credit')
                    ->map(fn($p) => [
                        'amount' => $p->payment?->amount,
                        'payment_method' => $p->payment?->payment_method,
                        'payment_date' => $p->payment?->payment_date,
                        'notes' => $p->payment?->notes,
                        'receipt_image' => $p->payment?->receipt_image,
                    ])
                    ->values(),
            ],
            'errors' => [],
        ], 200);
    }

    public function receiveQuantity(Request $request, $id)
    {
        $validated = $request->validate([
            'purchase_item_id' => ['required', 'exists:purchase_items,id'],
            'received_quantity' => ['required', 'integer', 'min:1'],
            'purchase_price' => ['nullable', 'numeric', 'min:0'],
            'sale_prices' => ['nullable', 'array'],
            'sale_prices.*.customer_type_id' => ['required_with:sale_prices', 'exists:customer_types,id'],
            'sale_prices.*.price' => [
                'required_with:sale_prices',
                'numeric',
                'min:0',
                function ($attribute, $value, $fail) use ($request) {
                    $purchasePrice = (float) $request->input('purchase_price', 0);
                    if ((float) $value < $purchasePrice) {
                        $fail("The sale price must be greater than the purchase price ({$purchasePrice}).");
                    }
                },
            ],
            'received_at' => ['nullable', 'date'],
            'remarks' => ['nullable', 'string'],
            'batch_no' => ['nullable', 'string'],
        ]);

        $purchase = Purchase::findOrFail($id);
        $supplier_id = $purchase->supplier_id;
        // Normalize received_at
        $receivedAt = $validated['received_at']
            ?? now();
        DB::transaction(function () use ($validated, $purchase, $receivedAt,$supplier_id) {
            /** @var PurchaseItem $purchaseItem */
            $purchaseItem = PurchaseItem::lockForUpdate()->findOrFail($validated['purchase_item_id']);
            $availableToReceive = $purchaseItem->remainingQuantity();
            if ($validated['received_quantity'] > $availableToReceive) {
                throw ValidationException::withMessages([
                    'received_quantity' => 'Received quantity exceeds ordered quantity.',
                ]);
            }
            $stockQty = min($validated['received_quantity'], $availableToReceive);
            // Create receiving record
            $receiving = PurchaseItemReceiving::create([
                'purchase_item_id' => $purchaseItem->id,
                'received_quantity' => $stockQty,
                'purchase_price' => $validated['purchase_price'] ?? 0,
                'sale_prices' => $validated['sale_prices'] ?? null,
                'received_at' => $receivedAt,
                'batch_no' => $validated['batch_no'] ?? null,
                'remarks' => $validated['remarks'] ?? null,
            ]);
            // Create independent StockLot for calculating profit/FIFO
            if (!empty($validated['purchase_price'])) {
                \App\Models\StockLot::create([
                    'itemable_type' => $purchaseItem->itemable_type,
                    'itemable_id' => $purchaseItem->itemable_id,
                    'quantity' => $stockQty,
                    'remaining_qty' => $stockQty,
                    'cost_price' => $validated['purchase_price'],
                    'source' => 'Purchase Receiving',
                ]);
            }
            // Auto-update Product Sale Prices based on receiving input
            if (!empty($validated['sale_prices'])) {
                $productId = null;
                if ($purchaseItem->isVariant()) {
                    $productId = $purchaseItem->itemable->product_id;
                } elseif ($purchaseItem->isProduct()) {
                    $productId = $purchaseItem->itemable_id;
                } elseif ($purchaseItem->isCatalogueLot()) {
                    $productId = $purchaseItem->itemable->article->product_id;
                }
                if ($productId) {
                    foreach ($validated['sale_prices'] as $sp) {
                        \App\Models\ProductPrice::updateOrCreate(
                            ['product_id' => $productId, 'customer_type_id' => $sp['customer_type_id']],
                            ['price' => $sp['price']]
                        );
                    }
                }
            }
            // Handle stock movement
            if ($purchaseItem->isVariant()) {
                StockMovement::create([
                    'variant_id' => $purchaseItem->itemable_id, // guaranteed to exist
                    'quantity' => $stockQty,
                    'movement_type' => 'in',
                    'reference_id' => $receiving->id,
                    'reference_type' => PurchaseItemReceiving::class,
                ]);
            } else if ($purchaseItem->isProduct()) {
                $productId = $purchaseItem->itemable_id;
                $variantId = $purchaseItem->itemable->defaultVariant->id;
                StockMovement::create([
                    'variant_id' => $variantId, // guaranteed to exist
                    'quantity' => $stockQty,
                    'movement_type' => 'in',
                    'reference_id' => $receiving->id,
                    'reference_type' => PurchaseItemReceiving::class,
                ]);
            }
            // Increment lot quantity if catalogue lot
            if ($purchaseItem->isCatalogueLot()) {
                $lot = $purchaseItem->catalogueLot;
                if ($lot) {
                    $lot->increment('quantity', $stockQty);
                }
            }
            // Update purchase totals
            $purchaseAmount = $stockQty * ($validated['purchase_price'] ?? 0);
            $purchase->increment('total_amount', $purchaseAmount);
            $purchase->increment('due_amount', $purchaseAmount);

            // -----------------------------------
            // SUPPLIER ACCOUNT / LEDGER SETUP
            // -----------------------------------
            $account = SupplierAccount::firstOrCreate(
                ['supplier_id' => $supplier_id],
                ['balance' => 0]
            );

            // Snapshot balance BEFORE debit() mutates it.
            // debit() will add $purchaseAmount to balance, so reading it after
            // would give the wrong (already-reduced) advance figure.
            $balanceBeforeDebit = (float) $account->balance;
            $effectiveCredit = 0;
            if($balanceBeforeDebit < 0){
                $effectiveCredit = min(abs($balanceBeforeDebit) , $purchaseAmount);
                 SupplierAccountTransaction::create([
                        'supplier_account_id' => $account->id,
                        'supplier_payment_id' => null,
                        'purchase_id'         => $purchase->id,
                        'type'                => 'debit', // MUST BE adjustment to avoid double-counting debits
                        'amount'              => $effectiveCredit,
                        'balance_after'       => $account->balance,
                        'remarks'             => 'payment_allocation',
                    ]);
            }
            if ($purchaseAmount > 0) {
                $newBalance = $account->balance + $purchaseAmount;
            $account->balance = $newBalance;
            $account->save();
                // $this->ledgerService->debit(
                //     $account,
                //     $purchaseAmount,
                //     $purchase->id,
                //     null,
                //     'Amount used for purchase'
                // );
            }

            // -----------------------------------
            // RECALCULATE PAYMENT STATUS
            // -----------------------------------
            $purchase->refresh();

            // Credits explicitly linked to this purchase (upfront payment sent in store())
            $purchaseCredited = $purchase->payments()
                ->where('type', 'credit')
                ->sum('amount');

            if ($purchaseCredited > 0) {
                // Upfront payment was tied directly to this purchase — use it as-is
                $effectiveCredit = (float) $purchaseCredited;
            } else {
                // No purchase-specific credit — check for supplier advance using
                // the PRE-DEBIT balance (before this purchase's liability was added).
                // balance < 0  → supplier has advance available
                // balance >= 0 → no advance
                $supplierAdvance = $balanceBeforeDebit < 0 ? abs($balanceBeforeDebit) : 0;
                $effectiveCredit = min($supplierAdvance, $purchase->total_amount);
            }

            if ($effectiveCredit <= 0) {
                $paymentStatus = 'due';
                $dueAmount     = $purchase->total_amount;
            } elseif ($effectiveCredit >= $purchase->total_amount) {
                $paymentStatus = 'paid';
                $dueAmount     = 0;
            } else {
                $paymentStatus = 'partial';
                $dueAmount     = round($purchase->total_amount - $effectiveCredit, 2);
            }

            $purchase->update([
                'due_amount'     => $dueAmount,
                'payment_status' => $paymentStatus,
            ]);
        });
        return response()->json([
            'message' => 'Purchase item receiving recorded successfully',
            'data' => $purchase->load('products')
        ], 201);
    }

    // public function receiveQuantity(Request $request, $id)
    // {
    //     $validated = $request->validate([
    //         'purchase_item_id' => ['required', 'exists:purchase_items,id'],
    //         'received_quantity' => ['required', 'integer', 'min:1'],
    //         'purchase_price' => ['nullable'],
    //         'sale_price' => ['nullable'],
    //         'received_at' => ['nullable'],
    //         'remarks' => ['nullable', 'string'],
    //         'batch_no' => ['nullable', 'string'],
    //     ]);

    //     $purchase = Purchase::findOrFail($id);

    //     // Convert any date format to MySQL datetime
    //     if (!empty($validated['received_at'])) {
    //         try {
    //             $validated['received_at'] = Carbon::parse($validated['received_at'])->format('Y-m-d H:i:s');
    //         } catch (\Exception $e) {
    //             throw ValidationException::withMessages([
    //                 'received_at' => 'Invalid date format provided.',
    //             ]);
    //         }
    //     } else {
    //         $validated['received_at'] = now();
    //     }

    //     DB::transaction(function () use ($validated, $purchase) {
    //         /** @var PurchaseItem $purchaseItem */
    //         $purchaseItem = PurchaseItem::lockForUpdate()->findOrFail($validated['purchase_item_id']);

    //         $availableToReceive = $purchaseItem->remainingQuantity();
    //         if ($validated['received_quantity'] > $availableToReceive) {
    //             throw ValidationException::withMessages([
    //                 'received_quantity' => 'Received quantity exceeds ordered quantity.',
    //             ]);
    //         }

    //         // Record receiving event
    //         $receiving = PurchaseItemReceiving::create([
    //             'purchase_item_id' => $purchaseItem->id,
    //             'received_quantity' => $validated['received_quantity'],
    //             'received_at' => $validated['received_at'] ?? now(),
    //             'batch_no' => $validated['batch_no'] ?? null,
    //             'remarks' => $validated['remarks'] ?? null,
    //         ]);

    //         // Update PurchaseItem prices if not set
    //         $purchaseItem->update([
    //             'purchase_price' => ($purchaseItem->purchase_price <= 0 && isset($validated['purchase_price']))
    //                 ? $validated['purchase_price']
    //                 : $purchaseItem->purchase_price,
    //             'sale_price' => ($purchaseItem->sale_price <= 0 && isset($validated['sale_price']))
    //                 ? $validated['sale_price']
    //                 : $purchaseItem->sale_price,
    //         ]);

    //         // Update stock
    //         $stockQty = min($validated['received_quantity'], $availableToReceive);
    //         StockMovement::create([
    //             'variant_id' => $purchaseItem->variant_id,
    //             'quantity' => $stockQty,
    //             'movement_type' => 'in',
    //             'reference_id' => $receiving->id,
    //             'reference_type' => PurchaseItemReceiving::class,
    //         ]);

    //         // $product = $purchaseItem->product;
    //         // $prefix = 'B'.now()->format('md');
    //         // $countToday = ProductBatch::whereDate('created_at', today())->count() + 1;
    //         // $generatedBatch = strtoupper($prefix.'-'.str_pad($countToday, 3, '0', STR_PAD_LEFT));
    //         // $batchNumber =  $generatedBatch;
    //         // $hasVariants = false;
    //         // $batch = ProductBatch::create([
    //         //     'product_id' => $product->id,
    //         //     'has_variation' => $hasVariants,
    //         //     'batch_number' => $batchNumber,
    //         //     'warehouse_location' => $item['warehouse_location'] ?? null,
    //         //     'rack_number' => $item['rack_number'] ?? null,
    //         //     'base_price' => $item['base_price'] ?? $validated['sale_price'],
    //         //     'lot_number' => $item['lot_number'] ?? null,
    //         //     'manufacture_date' => $item['manufacture_date'] ?? null,
    //         //     'expiry_date' => $item['expiry_date'] ?? null,
    //         //     'quantity' => $hasVariants ? 0 : $validated['received_quantity'],
    //         //     'purchase_price' => $purchaseItem['purchase_price'],
    //         //     'selling_price' => $item['sale_price'] ?? null,
    //         //     'applicable_tax' => $item['tax_percent'] ?? 0,
    //         //     'supplier_id' => $purchaseItem->purchase->supplier_id ?? null,
    //         //     'received_date' => $validated['received_at'],
    //         //     // 'received_by' => $item['received_by'] ?? $user->id,
    //         //     'status' => 'active',
    //         //     'remarks' => $item['remarks'] ?? null,
    //         //     'has_variations' => $hasVariants,
    //         // ]);
    //         // Update Purchase totals
    //         $receivedAmount = $stockQty * $purchaseItem->purchase_price;
    //         $purchase->increment('total_amount', $receivedAmount);
    //         $purchase->increment('due_amount', $receivedAmount);
    //     });

    //     return response()->json([
    //         'message' => 'Purchase item receiving recorded successfully',
    //         'data' => $purchase
    //     ], 201);
    // }

}
