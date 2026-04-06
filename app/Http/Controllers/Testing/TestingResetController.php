<?php

namespace App\Http\Controllers\Testing;

use App\Http\Controllers\Controller;
use App\Models\CustomerLedger;
use App\Models\CustomerLedgerTransaction;
use App\Models\Invoice;
use App\Models\PosReturn;
use App\Models\PosReturnItem;
use App\Models\Purchase;
use App\Models\PurchaseItem;
use App\Models\PurchaseItemReceiving;
use App\Models\PurchaseItemReturn;
use App\Models\Sale;
use App\Models\SaleItem;
use App\Models\SalePayment;
use App\Models\SaleTax;
use App\Models\StockLot;
use App\Models\StockMovement;
use App\Models\SupplierAccount;
use App\Models\SupplierAccountTransaction;
use App\Models\SupplierPayment;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;

/**
 * TESTING ONLY — Remove or disable this controller before going to production.
 *
 * Provides two hard-reset endpoints:
 *   DELETE /testing/reset-sales     — wipes all sale data + customer ledgers
 *   DELETE /testing/reset-purchases — wipes all purchase data + supplier ledgers
 */
class TestingResetController extends Controller
{
    /**
     * Reset all Sales data.
     *
     * Deletes (in FK-safe order):
     *   pos_return_items → pos_returns
     *   sale_taxes
     *   sale_payments
     *   sale_items
     *   customer_ledger_transactions → customer_ledgers (balance reset to 0)
     *   invoices
     *   stock_movements linked to PosReturn / SaleItem receivings
     *   sales
     */
    public function resetSales(): JsonResponse
    {
        $this->ensureNotProduction();

        DB::transaction(function () {

            // 1. Return items & returns
            PosReturnItem::query()->delete();
            PosReturn::query()->delete();

            // 2. Sale taxes
            SaleTax::query()->delete();

            // 3. Sale payments
            SalePayment::query()->delete();

            // 4. Sale items
            SaleItem::query()->delete();

            // 5. Customer ledger transactions (linked to sales/payments)
            CustomerLedgerTransaction::query()->delete();

            // 6. Reset all customer ledger balances to 0
            CustomerLedger::query()->update(['balance' => 0]);

            // 7. Invoices attached to sales
            Invoice::query()->delete();

            // 8. Stock movements that originated from sales
            StockMovement::where('movement_type', 'out')->delete();

            // 9. Stock lots consumed by sales (remaining_qty adjustments)
            //    Only reset remaining_qty back to cost_price qty — or delete if created by sale
            //    Safe approach: delete StockLots with remaining_qty < quantity (partially consumed)
            //    and restore fully-consumed ones (remaining_qty = 0)
            // NOTE: If stock lots are only created during purchase receiving, we just reset
            // remaining_qty = quantity (undo any sale consumption)
            StockLot::query()->update(['remaining_qty' => DB::raw('quantity')]);

            // 10. Finally delete all sales
            Sale::query()->delete();
        });

        return response()->json([
            'success' => true,
            'message' => '⚠️ All sales data has been reset. Customer ledgers zeroed.',
            'deleted' => [
                'sales', 'sale_items', 'sale_payments', 'sale_taxes',
                'invoices', 'pos_returns', 'pos_return_items',
                'customer_ledger_transactions',
                'stock_movements (out)',
            ],
            'reset' => ['customer_ledger balances → 0', 'stock_lot remaining_qty → quantity'],
        ]);
    }

    /**
     * Reset all Purchases data.
     *
     * Deletes (in FK-safe order):
     *   purchase_item_returns
     *   purchase_item_receivings
     *   purchase_items
     *   supplier_account_transactions → supplier_accounts (balance reset to 0)
     *   supplier_payments
     *   stock_movements linked to purchase receivings
     *   stock_lots created from purchases
     *   purchases
     */
    public function resetPurchases(): JsonResponse
    {
        $this->ensureNotProduction();

        DB::transaction(function () {

            // 1. Purchase item returns
            PurchaseItemReturn::query()->delete();

            // 2. Purchase item receivings (the actual receiving records)
            PurchaseItemReceiving::query()->delete();

            // 3. Purchase items
            PurchaseItem::query()->delete();

            // 4. Supplier account transactions
            SupplierAccountTransaction::query()->delete();

            // 5. Reset supplier account balances to 0
            SupplierAccount::query()->update(['balance' => 0]);

            // 6. Supplier payments
            SupplierPayment::query()->delete();

            // 7. Stock movements that originated from purchase receivings (in movements)
            StockMovement::where('movement_type', 'in')->delete();

            // 8. Stock lots created during purchase receiving
            StockLot::query()->delete();

            // 9. Finally delete all purchases
            Purchase::query()->delete();
        });

        return response()->json([
            'success' => true,
            'message' => '⚠️ All purchases data has been reset. Supplier accounts zeroed.',
            'deleted' => [
                'purchases', 'purchase_items', 'purchase_item_receivings',
                'purchase_item_returns', 'supplier_payments',
                'supplier_account_transactions',
                'stock_movements (in)', 'stock_lots',
            ],
            'reset' => ['supplier_account balances → 0'],
        ]);
    }

    /**
     * Abort with 403 if APP_ENV=production.
     * Guards both reset endpoints even if the routes are accidentally left registered.
     */
    private function ensureNotProduction(): void
    {
        if (app()->environment('production')) {
            abort(403, 'This endpoint is disabled in production.');
        }
    }
}
