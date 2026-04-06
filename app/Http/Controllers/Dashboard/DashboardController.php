<?php

namespace App\Http\Controllers\Dashboard;

use App\Http\Controllers\Controller;
use App\Models\CatalogProductArticleLot;
use Carbon\Carbon;
use App\Models\Customer;
use App\Models\CustomerType;
use App\Models\Expense;
use App\Models\Inventory;
use App\Models\Purchase;
use App\Models\Sale;
use App\Models\SaleItem;
use App\Models\Setting;
use Illuminate\Support\Facades\DB;

class DashboardController extends Controller
{
    public function statistics()
    {
        $currency = Setting::where('key', 'currency')->value('value') ?? 'PKR';
        $currentYear = now()->year;
        $last30Days = now()->subDays(29)->startOfDay();

        return response()->json([
            'success' => true,
            'message' => 'Statistics fetched successfully',
            'data' => [
                'dashboard_summary' => $this->getDashboardSummary($currency),
                'sales_this_year' => $this->getYearlySales($currentYear),
                'sales_last_30_days' => $this->getLast30DaysSales($last30Days),
                'top_products' => $this->getTopSellingProducts($last30Days),
                'expenses_last_30_days' => $this->getTotalExpenses($last30Days),
                'new_customers_last_30_days' => $this->getNewCustomersCount($last30Days),
            ],
        ]);
    }

    /**
     * Get dashboard summary statistics
     */
    private function getDashboardSummary(string $currency): array
    {
        // Total purchase and sales
        $totalPurchase = Purchase::sum('total_amount');
        $totalSales = Sale::sum('grand_total');

        // Purchase due amount
        $purchaseDue = Purchase::whereIn('payment_status', ['unpaid', 'partial'])
            ->sum('due_amount');

        // Invoice due calculation
        $invoiceDue = $this->calculateInvoiceDue();

        // Inventory value - sum of (stock * price) for each variant
        $inventoryValue = Inventory::with(['variant.product.prices'])
            ->get()
            ->sum(function ($inventory) {
                $price = optional($inventory->variant->product->prices->first())->price ?? 0;
                return $inventory->current_stock * $price;
            });

        // Total stock count
        $numberOfStock = Inventory::sum('current_stock');
        $catalogueStock = CatalogProductArticleLot::where('is_active',true)->sum('quantity');

        return [
            'total_purchase' => round($totalPurchase, 2),
            'total_sales' => round($totalSales, 2),
            'purchase_due' => round($purchaseDue, 2),
            'invoice_due' => round($invoiceDue, 2),
            'inventory_value' => round($inventoryValue, 2),
            'number_of_stock' => (int) $numberOfStock + $catalogueStock,
            'currency' => $currency,
        ];
    }

    /**
     * Calculate invoice due amount
     */
    private function calculateInvoiceDue(): float
    {
        $pendingSales = Sale::whereIn('status', ['pending', 'partial'])
            ->withSum('payments', 'amount')
            ->get();

        $totalPendingSales = $pendingSales->sum('grand_total');
        $totalCollected = $pendingSales->sum('payments_sum_amount');

        return max(0, $totalPendingSales - $totalCollected);
    }

    /**
     * Get yearly sales grouped by month
     */
    private function getYearlySales(int $year): array
    {
        $monthlySales = Sale::whereYear('sale_date', $year)
            ->get()
            ->groupBy(fn($sale) => Carbon::parse($sale->sale_date)->format('n'))
            ->map(fn($sales) => round($sales->sum('grand_total'), 2));

        $monthNames = [
            1 => 'Jan',
            2 => 'Feb',
            3 => 'Mar',
            4 => 'Apr',
            5 => 'May',
            6 => 'Jun',
            7 => 'Jul',
            8 => 'Aug',
            9 => 'Sep',
            10 => 'Oct',
            11 => 'Nov',
            12 => 'Dec'
        ];

        $yearlySales = collect($monthNames)->map(function ($name, $monthNum) use ($monthlySales) {
            return [
                'month' => $name,
                'sales' => $monthlySales->get($monthNum, 0),
            ];
        })->values();

        return ['yearly_sales' => $yearlySales];
    }

    /**
     * Get last 30 days sales grouped by customer type
     */
    private function getLast30DaysSales($fromDate): \Illuminate\Support\Collection
    {
        // Get all customer types
        $customerTypes = CustomerType::pluck('name', 'id');

        // Get sales with customer relationship
        $sales = Sale::with('customer.type')
            ->where('sale_date', '>=', $fromDate)
            ->get()
            ->groupBy(fn($sale) => Carbon::parse($sale->sale_date)->format('Y-m-d'));

        // Generate data for each of the last 30 days
        return collect(range(0, 29))->map(function ($daysAgo) use ($sales, $customerTypes) {
            $date = now()->subDays(29 - $daysAgo)->format('Y-m-d');

            // Initialize with zeros for all customer types
            $dayData = ['date' => $date];
            foreach ($customerTypes as $typeName) {
                $dayData[$typeName] = 0;
            }

            // Add actual sales data if available
            if (isset($sales[$date])) {
                foreach ($sales[$date] as $sale) {
                    $typeName = $sale->customer->type->name ?? 'Other';
                    $dayData[$typeName] = ($dayData[$typeName] ?? 0) + round($sale->grand_total, 2);
                }
            }

            return $dayData;
        });
    }

    /**
     * Get top 5 selling products in last 30 days
     */
    private function getTopSellingProducts($fromDate): \Illuminate\Support\Collection
    {
        return SaleItem::with(['itemable', 'sale'])
            ->whereHas('sale', fn($query) => $query->where('sale_date', '>=', $fromDate))
            ->get()
            ->groupBy(fn($item) => $item->itemable_type . ':' . $item->itemable_id)
            ->map(function ($items) {
                $firstItem = $items->first();
                return [
                    'name' => $firstItem->displayName() ?? 'Unknown',
                    'qty_sold' => $items->sum('quantity'),
                    'revenue' => round($items->sum('total_price'), 2),
                ];
            })
            ->sortByDesc('qty_sold')
            ->take(5)
            ->values();
    }

    /**
     * Get total expenses for last 30 days
     */
    private function getTotalExpenses($fromDate): float
    {
        return round(
            Expense::where('date', '>=', $fromDate)->sum('total_amount'),
            2
        );
    }

    /**
     * Get count of new customers in last 30 days
     */
    private function getNewCustomersCount($fromDate): int
    {
        return Customer::where('created_at', '>=', $fromDate)->count();
    }

}
