<?php

namespace App\Http\Controllers\Reports;

use App\Http\Controllers\Controller;
use App\Models\Expense;
use App\Models\PosReturn;
use App\Models\Product;
use App\Models\Purchase;
use App\Models\PurchaseItemReturn;
use App\Models\Sale;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Http\Request;

class ReportsController extends Controller
{
    /**
     * Apply date, month, and year filters on a query.
     *
     * @param  \Illuminate\Database\Eloquent\Builder  $query
     * @param  Request  $request
     * @param  string   $dateColumn  The column to filter on
     * @return void
     *
     * Query params:
     *   date  = exact date   (e.g. 2026-02-24)
     *   month = year-month   (e.g. 2026-02)
     *   year  = year         (e.g. 2026)
     *   from_date / to_date  = date range
     */
    private function applyDateFilters($query, Request $request, string $dateColumn, bool $defaultToLast90Days = false): void
    {
        // Exact date filter
        if ($request->filled('date')) {
            $query->whereDate($dateColumn, $request->date);
            return; // exact date takes priority
        }
        // Month filter (expects YYYY-MM format)
        if ($request->filled('month')) {
            $parts = explode('-', $request->month);
            $query->whereYear($dateColumn, $parts[0])
                ->whereMonth($dateColumn, $parts[1]);
            return; // month filter takes priority over year
        }
        // Year filter
        if ($request->filled('year')) {
            $query->whereYear($dateColumn, $request->year);
            return;
        }
        // Date range filter (from_date / to_date)
        if ($request->filled('from_date')) {
            $query->whereDate($dateColumn, '>=', $request->from_date);
        }
        if ($request->filled('to_date')) {
            $query->whereDate($dateColumn, '<=', $request->to_date);
        }

        // Prevent unbounded full-table scans on transactional reports.
        if ($defaultToLast90Days && !$request->filled('from_date') && !$request->filled('to_date')) {
            $query->where($dateColumn, '>=', now()->subDays(90)->startOfDay());
        }
    }
    /**
     * Stock Report
     * Shows current stock levels per product with variant breakdown.
     *
     * Filters: date, month, year, from_date, to_date, category_id, brand_id, search,
     *          color_id, shape_id, min_stock, max_stock
     */
    public function stockReport(Request $request)
    {
        $query = Product::query()
            ->select(['id', 'name', 'sku_prefix', 'category_id', 'brand_id', 'product_type_id', 'is_variant_product'])
            ->with([
                'category:id,name',
                'brand:id,name',
                'type:id,name',
                'variants:id,product_id,variant_value_id,sku',
                'variants.inventory:id,variant_id,current_stock,last_restocked',
                'variants.value:id,value',
                'articles.activeLots'
            ]);

        // Date filters on product created_at
        $this->applyDateFilters($query, $request, 'created_at', true);

        // Other filters
        if ($request->filled('category_id')) {
            $query->where('category_id', $request->category_id);
        }
        if ($request->filled('brand_id')) {
            $query->where('brand_id', $request->brand_id);
        }
        // Catalogue attribute filters (color / shape)
        if ($request->filled('color_id')) {
            $query->whereHas('articles.catalogueAttribute', function ($q) use ($request) {
                $q->where('attributable_type', \App\Models\CatalogueColor::class)
                    ->where('attributable_id', $request->color_id);
            });
        }
        if ($request->filled('shape_id')) {
            $query->whereHas('articles.catalogueAttribute', function ($q) use ($request) {
                $q->where('attributable_type', \App\Models\CatalogueShape::class)
                    ->where('attributable_id', $request->shape_id);
            });
        }
        if ($request->filled('search')) {
            $query->where('name', 'like', '%' . $request->search . '%');
        }
        $flatProducts = [];

        $query->chunk(200, function ($products) use (&$flatProducts) {
            foreach ($products as $product) {
                $productType = $product->type->name ?? null;
                $baseData = [
                    'product_id' => $product->id,
                    'category' => $product->category->name ?? null,
                    'brand' => $product->brand->name ?? null,
                    'product_type' => $productType,
                ];
                if ($productType === 'Catalogue' && $product->articles->isNotEmpty()) {
                    // For catalogue products, decompose by active lots
                    foreach ($product->articles as $article) {
                        foreach ($article->activeLots as $lot) {
                            $flatProducts[] = array_merge($baseData, [
                                'name' => "{$product->name}.{$article->article_number}.{$lot->lot_number}",
                                'sku' => $product->sku_prefix ?? 'N/A',
                                'current_stock' => $lot->quantity,
                                'last_restocked' => $lot->updated_at?->format('Y-m-d'),
                            ]);
                        }
                    }
                } elseif ($product->is_variant_product && $product->variants->isNotEmpty()) {
                    // For variant products, decompose by variant
                    foreach ($product->variants as $variant) {
                        $variantInfo = $variant->value->value ?? 'Default';
                        $flatProducts[] = array_merge($baseData, [
                            'name' => "{$product->name} - {$variantInfo}",
                            'sku' => $variant->sku,
                            'current_stock' => $variant->inventory->current_stock ?? 0,
                            'last_restocked' => $variant->inventory->last_restocked?->format('Y-m-d') ?? null,
                        ]);
                    }
                } else {
                    $defaultVariant = $product->variants->first();
                    $flatProducts[] = array_merge($baseData, [
                        'name' => $product->name,
                        'sku' => $defaultVariant?->sku ?? $product->sku_prefix,
                        'current_stock' => $defaultVariant?->inventory?->current_stock ?? 0,
                        'last_restocked' => $defaultVariant?->inventory?->last_restocked?->format('Y-m-d'),
                    ]);
                }
            }
        });

        // Stock quantity filters (applied on flattened results)
        $minStock = $request->input('min_stock');
        $maxStock = $request->input('max_stock');
        if ($minStock !== null || $maxStock !== null) {
            $flatProducts = array_values(array_filter($flatProducts, function ($item) use ($minStock, $maxStock) {
                $stock = $item['current_stock'] ?? 0;
                if ($minStock !== null && $stock < (float) $minStock) {
                    return false;
                }
                if ($maxStock !== null && $stock > (float) $maxStock) {
                    return false;
                }
                return true;
            }));
        }

        return response()->json([
            'success' => true,
            'message' => 'Stock report generated successfully.',
            'data' => $flatProducts,
            'errors' => null,
        ]);
    }

    /**
     * Purchase Report
     * Lists purchases with supplier info, and received data.
     *
     * Filters: date, month, year, from_date, to_date, supplier_id
     */
    public function purchaseReport(Request $request)
    {
        $query = Purchase::query()
            ->with(['supplier:id,name'])
            ->orderByDesc('invoice_date');

        $this->applyDateFilters($query, $request, 'invoice_date', true);
        if ($request->filled('supplier_id')) {
            $query->where('supplier_id', $request->supplier_id);
        }

        $purchases = $query->get()->map(function ($purchase) {
            return [
                'id' => $purchase->id,
                'invoice_no' => $purchase->invoice_no,
                'date' => $purchase->invoice_date?->format('Y-m-d'),
                'supplier' => $purchase->supplier->name ?? null,
                'status' => $purchase->status,
                'payment_status' => $purchase->payment_status,
                'total_amount' => $purchase->total_amount,
                'due_amount' => $purchase->due_amount,
            ];
        });

        return response()->json([
            'success' => true,
            'message' => 'Purchase report generated successfully.',
            'data' => $purchases,
            'errors' => null,
        ]);
    }

    /**
     * Sales Report
     * Lists sales with customer, invoice, cost and profit info.
     *
     * Filters: date, month, year, from_date, to_date, customer_id, status
     */
    public function salesReport(Request $request)
    {
        $query = Sale::query()
            ->with(['customer', 'invoice', 'items', 'payments'])
            ->orderByDesc('sale_date');

        $this->applyDateFilters($query, $request, 'sale_date', true);
        if ($request->filled('customer_id')) {
            $query->where('customer_id', $request->customer_id);
        }
        if ($request->filled('status')) {
            $query->where('status', $request->status);
        }

        $sales = $query->get()->map(function ($sale) {
            $totalPaid = (float) $sale->payments->sum('amount');
            $saleCost = (float) $sale->items->sum(fn($item) => ($item->cost_price ?? 0) * $item->quantity);
            $totalAmount = (float) $sale->grand_total;
            $profit = $totalAmount - $saleCost;

            return [
                'id' => $sale->id,
                'invoice_number' => $sale->invoice->invoice_number ?? null,
                'sale_date' => Carbon::parse($sale->sale_date)->format('Y-m-d'),
                'customer' => $sale->customer->name ?? 'Walk-in',
                'status' => $sale->status,
                'payment_method' => $sale->payment_method,
                'total_amount' => $totalAmount,
                'sale_cost' => $saleCost,
                'total_paid' => $totalPaid,
                'due' => $totalAmount - $totalPaid,
            ];
        });

        $summary = [
            'total_sales' => $sales->count(),
            'total_amount' => $sales->sum('total_amount'),
            'total_cost' => $sales->sum('sale_cost'),
            'total_profit' => $sales->sum('total_amount') - $sales->sum('sale_cost'), // ✅ inline it
            'total_received' => $sales->sum('total_paid'),
            'total_due' => $sales->sum('due'),
        ];

        return response()->json([
            'success' => true,
            'message' => 'Sales report generated successfully.',
            'data' => $sales,
            'summary' => $summary,
            'errors' => null,
        ]);
    }

    /**
     * Expenses Report
     * Lists all expenses with type, amount, and status.
     *
     * Filters: date, month, year, from_date, to_date, expense_type_id, status
     */
    public function expensesReport(Request $request)
    {
        $query = Expense::query()
            ->with('type:id,name')
            ->orderByDesc('date');

        $this->applyDateFilters($query, $request, 'date', true);
        if ($request->filled('expense_type_id')) {
            $query->where('expense_type_id', $request->expense_type_id);
        }
        if ($request->filled('status')) {
            $query->where('status', $request->status);
        }

        $expenses = $query->get()->map(fn($expense) => [
            'id' => $expense->id,
            'name' => $expense->name,
            'type' => $expense->type->name ?? null,
            'description' => $expense->description,
            'total_amount' => $expense->total_amount,
            'date' => $expense->date,
            'status' => $expense->status,
        ]);

        $summary = [
            'total_expenses' => $expenses->sum('total_amount'),
            'count' => $expenses->count(),
        ];

        return response()->json([
            'success' => true,
            'message' => 'Expenses report generated successfully.',
            'data' => $expenses,
            'summary' => $summary,
            'errors' => null,
        ]);
    }

    /**
     * Returns Report
     * Lists POS returns with sale invoice, customer and refund info.
     *
     * Filters: date, month, year, from_date, to_date, refund_status
     */
    public function posReturnsReport(Request $request)
    {
        $query = PosReturn::query()
            ->with(['sale.invoice', 'customer', 'creator:id,name'])
            ->orderByDesc('created_at');

        $this->applyDateFilters($query, $request, 'created_at', true);
        if ($request->filled('refund_status')) {
            $query->where('refund_status', $request->refund_status);
        }

        $returns = $query->get()->map(function ($return) {
            return [
                'id' => $return->id,
                'invoice_number' => $return->sale->invoice->invoice_number ?? null,
                'customer' => $return->customer->name ?? 'Walk-in',
                'total_amount' => $return->total_amount,
                'refund_status' => $return->refund_status,
                'reason' => $return->reason,
                'created_by' => $return->creator->name ?? null,
                'date' => $return->created_at?->format('Y-m-d'),
            ];
        });

        return response()->json([
            'success' => true,
            'message' => 'Returns report generated successfully.',
            'data' => $returns,
            'errors' => null,
        ]);
    }

    /**
     * Purchase Returns Report
     * Lists purchase item returns with supplier, invoice, and quantity info.
     *
     * Filters: date, month, year, from_date, to_date, supplier_id
     */
    public function purchaseReturnsReport(Request $request)
    {
        $query = PurchaseItemReturn::query()
            ->with([
                'purchaseItem.purchase.supplier',
                'purchaseItem.itemable'
            ])
            ->orderByDesc('created_at');

        $this->applyDateFilters($query, $request, 'created_at', true);

        if ($request->filled('supplier_id')) {
            $query->whereHas('purchaseItem.purchase', function ($q) use ($request) {
                $q->where('supplier_id', $request->supplier_id);
            });
        }

        $purchaseReturns = $query->get()->map(function ($return) {
            $purchase = $return->purchaseItem->purchase ?? null;
            return [
                'id' => $return->id,
                'invoice_no' => $purchase->invoice_no ?? null,
                'date' => $return->created_at?->format('Y-m-d'),
                'supplier' => $purchase->supplier->name ?? null,
                'product_name' => $return->purchaseItem ? $return->purchaseItem->displayName() : 'Unknown',
                'quantity' => $return->quantity,
                'reason' => $return->reason,
                'remarks' => $return->remarks,
            ];
        });

        return response()->json([
            'success' => true,
            'message' => 'Purchase Returns report generated successfully.',
            'data' => $purchaseReturns,
            'errors' => null,
        ]);
    }

    /**
     * Salesman Report
     * Generates sales report for a specific salesman by ID.
     *
     * Filters: date, month, year, from_date, to_date
     */
    public function salesmanReport(Request $request, $id)
    {
        $salesman = User::findOrFail($id);
        $query = Sale::query()
            ->with(['customer', 'invoice'])
            ->where('user_id', $id)
            ->orderByDesc('sale_date');
        $this->applyDateFilters($query, $request, 'sale_date', true);
        $salesList = $query->get()->map(function ($sale) {
            $paid = $sale->paidAmount();
            return [
                'id' => $sale->id,
                'invoice_number' => $sale->invoice->invoice_number ?? null,
                'sale_date' => $sale->sale_date?->format('Y-m-d'),
                'customer' => $sale->customer->name ?? 'Walk-in',
                'status' => $sale->status,
                'payment_method' => $sale->payment_method,
                'total_amount' => (int) $sale->grand_total,
                'total_paid' => $paid,
                'due' => $sale->grand_total - $paid,
            ];
        });
        $data = [
            'user_id' => $salesman->id,
            'salesman_name' => $salesman->name,
            'total_sales' => $salesList->count(),
            'total_amount' => $salesList->sum('total_amount'),
            'total_paid' => $salesList->sum('total_paid'),
            'total_due' => $salesList->sum('due'),
            'sales' => $salesList->values(),
        ];

        return response()->json([
            'success' => true,
            'message' => 'Salesman report generated successfully.',
            'data' => $data,
            'errors' => null,
        ]);
    }
}
