<?php

namespace App\Http\Controllers\Dashboard;

use App\Http\Controllers\Controller;
use App\Models\CustomerType;
use App\Models\SaleItem;
use App\Models\Setting;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

class DashboardController extends Controller
{
    /**
     * Dashboard statistics endpoint.
     * Cached for 15 minutes to avoid repeated heavy aggregations.
     */
    public function statistics()
    {
        $data = Cache::remember('dashboard_statistics', 60 * 15, function () {
            $currency = Setting::where('key', 'currency')->value('value') ?? 'PKR';
            $currentYear = now()->year;
            $last30Days = now()->subDays(29)->startOfDay();

            return [
                'dashboard_summary'          => $this->getDashboardSummary($currency),
                'sales_this_year'            => $this->getYearlySales($currentYear),
                'sales_last_30_days'         => $this->getLast30DaysSales($last30Days),
                'top_products'               => $this->getTopSellingProducts($last30Days),
                'expenses_last_30_days'      => $this->getTotalExpenses($last30Days),
                'new_customers_last_30_days' => $this->getNewCustomersCount($last30Days),
            ];
        });

        return response()->json([
            'success' => true,
            'message' => 'Statistics fetched successfully',
            'data'    => $data,
        ]);
    }

    /**
     * Get dashboard summary statistics.
     *
     * OPTIMIZED: All calculations performed in SQL.
     * BEFORE: Loaded every Inventory row + Variant + Product + Prices into RAM (~hundreds of MB).
     * AFTER:  6 lightweight SQL queries returning single scalar values (~few KB).
     */
    private function getDashboardSummary(string $currency): array
    {
        // ── Purchase totals (single query for both metrics) ──
        $purchaseStats = DB::table('purchases')
            ->selectRaw('COALESCE(SUM(total_amount), 0) as total_purchase')
            ->selectRaw("COALESCE(SUM(CASE WHEN payment_status IN ('unpaid', 'partial') THEN due_amount ELSE 0 END), 0) as purchase_due")
            ->first();

        // ── Total sales ──
        $totalSales = DB::table('sales')->sum('grand_total');

        // ── Invoice due (SQL JOIN instead of loading all pending Sale models) ──
        $invoiceDue = DB::table('sales as s')
            ->leftJoin(
                DB::raw('(SELECT sale_id, SUM(amount) as total_paid FROM sale_payments GROUP BY sale_id) sp'),
                'sp.sale_id', '=', 's.id'
            )
            ->whereIn('s.status', ['pending', 'partial'])
            ->selectRaw('GREATEST(0, COALESCE(SUM(s.grand_total), 0) - COALESCE(SUM(sp.total_paid), 0)) as due')
            ->value('due');

        // ── Inventory value (SQL JOIN instead of loading ALL Inventory + Variant + Product + Prices) ──
        // This was the WORST memory offender — previously loaded entire inventory graph into PHP.
        $inventoryValue = DB::table('inventories as i')
            ->join('product_variants as pv', 'pv.id', '=', 'i.variant_id')
            ->leftJoin(
                DB::raw('(
                    SELECT pp1.product_id, pp1.price
                    FROM product_prices pp1
                    INNER JOIN (
                        SELECT product_id, MIN(id) as min_id
                        FROM product_prices
                        GROUP BY product_id
                    ) pp2 ON pp1.id = pp2.min_id
                ) pp'),
                'pp.product_id', '=', 'pv.product_id'
            )
            ->selectRaw('COALESCE(SUM(i.current_stock * COALESCE(pp.price, 0)), 0) as total_value')
            ->value('total_value');

        // ── Stock counts (already lightweight, switched to query builder) ──
        $numberOfStock  = DB::table('inventories')->sum('current_stock');
        $catalogueStock = DB::table('catalog_product_article_lots')
            ->where('is_active', true)
            ->sum('quantity');

        return [
            'total_purchase'  => round((float) $purchaseStats->total_purchase, 2),
            'total_sales'     => round((float) $totalSales, 2),
            'purchase_due'    => round((float) $purchaseStats->purchase_due, 2),
            'invoice_due'     => round((float) ($invoiceDue ?? 0), 2),
            'inventory_value' => round((float) $inventoryValue, 2),
            'number_of_stock' => (int) $numberOfStock + (int) $catalogueStock,
            'currency'        => $currency,
        ];
    }

    /**
     * Get yearly sales grouped by month.
     *
     * OPTIMIZED: Single GROUP BY query.
     * BEFORE: Loaded ALL sales for the year into PHP, then grouped in-memory.
     * AFTER:  One query returning max 12 rows.
     */
    private function getYearlySales(int $year): array
    {
        $monthlySales = DB::table('sales')
            ->whereYear('sale_date', $year)
            ->selectRaw('MONTH(sale_date) as month_num, ROUND(SUM(grand_total), 2) as total')
            ->groupBy(DB::raw('MONTH(sale_date)'))
            ->pluck('total', 'month_num');

        $monthNames = [
            1 => 'Jan',  2 => 'Feb',  3 => 'Mar',  4 => 'Apr',
            5 => 'May',  6 => 'Jun',  7 => 'Jul',  8 => 'Aug',
            9 => 'Sep', 10 => 'Oct', 11 => 'Nov', 12 => 'Dec',
        ];

        $yearlySales = collect($monthNames)->map(fn($name, $monthNum) => [
            'month' => $name,
            'sales' => (float) ($monthlySales[$monthNum] ?? 0),
        ])->values();

        return ['yearly_sales' => $yearlySales];
    }

    /**
     * Get last 30 days sales grouped by customer type.
     *
     * OPTIMIZED: Single JOIN + GROUP BY query.
     * BEFORE: Loaded all 30-day sales with customer.type eager load, grouped in PHP.
     * AFTER:  One query, then a simple loop to fill the 30-day date grid.
     */
    private function getLast30DaysSales($fromDate): array
    {
        $customerTypes = CustomerType::pluck('name', 'id');

        // Single query: aggregate sales by date + customer type
        $salesData = DB::table('sales as s')
            ->leftJoin('customers as c', 'c.id', '=', 's.customer_id')
            ->leftJoin('customer_types as ct', 'ct.id', '=', 'c.customer_type_id')
            ->where('s.sale_date', '>=', $fromDate)
            ->selectRaw("DATE(s.sale_date) as sale_date, COALESCE(ct.name, 'Other') as type_name, ROUND(SUM(s.grand_total), 2) as total")
            ->groupBy(DB::raw("DATE(s.sale_date)"), DB::raw("COALESCE(ct.name, 'Other')"))
            ->get();

        // Index results for O(1) lookup
        $salesIndex = [];
        foreach ($salesData as $row) {
            $salesIndex[$row->sale_date][$row->type_name] = (float) $row->total;
        }

        // Build the 30-day array
        return collect(range(0, 29))->map(function ($daysAgo) use ($salesIndex, $customerTypes) {
            $date = now()->subDays(29 - $daysAgo)->format('Y-m-d');

            $dayData = ['date' => $date];
            foreach ($customerTypes as $typeName) {
                $dayData[$typeName] = 0;
            }

            if (isset($salesIndex[$date])) {
                foreach ($salesIndex[$date] as $typeName => $total) {
                    $dayData[$typeName] = $total;
                }
            }

            return $dayData;
        })->values()->all();
    }

    /**
     * Get top 5 selling products in last 30 days.
     *
     * OPTIMIZED: SQL aggregation for ranking, only load 5 models for display names.
     * BEFORE: Loaded ALL sale items (potentially thousands) with itemable + sale into PHP.
     * AFTER:  One aggregation query + 5 tiny model lookups for names.
     */
    private function getTopSellingProducts($fromDate): array
    {
        // Step 1: SQL aggregation — find top 5 itemable groups
        $topItems = DB::table('sale_items as si')
            ->join('sales as s', 's.id', '=', 'si.sale_id')
            ->where('s.sale_date', '>=', $fromDate)
            ->selectRaw('si.itemable_type, si.itemable_id, SUM(si.quantity) as qty_sold, ROUND(SUM(si.total_price), 2) as revenue')
            ->groupBy('si.itemable_type', 'si.itemable_id')
            ->orderByDesc('qty_sold')
            ->limit(5)
            ->get();

        // Eager load names for the bounded set of ranked polymorphic items.
        $items = new \Illuminate\Database\Eloquent\Collection($topItems->map(fn ($row) =>
            new SaleItem(['itemable_type' => $row->itemable_type, 'itemable_id' => $row->itemable_id])
        )->all());
        $items->load(['itemable' => fn ($morph) => $morph->morphWith($this->itemNameRelations())]);
        return $topItems->map(function ($row, $index) use ($items) {
            $saleItem = $items[$index];

            return [
                'name'     => $saleItem?->displayName() ?? 'Unknown',
                'qty_sold' => (float) $row->qty_sold,
                'revenue'  => (float) $row->revenue,
            ];
        })->values()->all();
    }

    /**
     * Get total expenses for last 30 days.
     */
    private function getTotalExpenses($fromDate): float
    {
        return round(
            (float) DB::table('expenses')->where('date', '>=', $fromDate)->sum('total_amount'),
            2
        );
    }

    /**
     * Get count of new customers in last 30 days.
     */
    private function getNewCustomersCount($fromDate): int
    {
        return DB::table('customers')->where('created_at', '>=', $fromDate)->count();
    }
}
