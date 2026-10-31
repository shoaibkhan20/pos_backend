<?php

namespace Tests\Feature;

use App\Http\Controllers\Ledger\SupplierLedgerController;
use App\Http\Controllers\Pos\InvoiceController;
use App\Http\Controllers\Products\CategoryController;
use App\Http\Controllers\Products\InventoryController;
use App\Http\Controllers\Products\ProductController;
use App\Http\Controllers\Reports\ReportsController;
use App\Models\CatalogProductArticle;
use App\Models\CatalogProductArticleLot;
use App\Models\Category;
use App\Models\Inventory;
use App\Models\Invoice;
use App\Models\Product;
use App\Models\ProductType;
use App\Models\ProductVariant;
use App\Models\Purchase;
use App\Models\Sale;
use App\Models\SaleItem;
use App\Models\SalePayment;
use App\Models\Supplier;
use App\Models\SupplierAccount;
use App\Models\SupplierAccountTransaction;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class ListingPerformanceTest extends TestCase
{
    use RefreshDatabase;

    private function requestFor(array $query = []): Request
    {
        $request = Request::create('/test', 'GET', $query);
        $this->app->instance('request', $request);

        return $request;
    }

    private function product(): Product
    {
        return Product::create([
            'name' => 'Test product',
            'product_type_id' => ProductType::firstOrCreate(['name' => 'Simple'])->id,
            'category_id' => Category::firstOrCreate(['name' => 'Test category'])->id,
        ]);
    }

    public function test_stock_report_returns_all_filtered_rows_including_empty_stock(): void
    {
        for ($i = 0; $i < 4; $i++) {
            $this->product();
        }
        $request = $this->requestFor(['per_page' => 2, 'min_stock' => 0, 'max_stock' => 0]);
        $data = app(ReportsController::class)->stockReport($request)->getData(true);
        $this->assertCount(4, $data['data']);
        $this->assertArrayNotHasKey('pagination', $data);
    }

    public function test_sales_summary_is_for_all_rows_and_invoice_query_count_does_not_grow(): void
    {
        $user = User::create(['name' => 'Tester', 'email' => 'tester@example.com', 'mobile' => '123456', 'cnic' => '123456', 'password' => bcrypt('password')]);
        $product = $this->product();
        for ($i = 0; $i < 6; $i++) {
            $variant = ProductVariant::create(['product_id' => $product->id, 'sku' => 'SKU-'.$i]);
            $sale = Sale::create(['user_id' => $user->id, 'total_amount' => 100, 'grand_total' => 100, 'sale_date' => now(), 'status' => 'partial', 'payment_method' => 'cash']);
            Invoice::create(['sale_id' => $sale->id, 'invoice_number' => 'TEST-'.$i]);
            SaleItem::create(['sale_id' => $sale->id, 'itemable_type' => ProductVariant::class, 'itemable_id' => $variant->id, 'quantity' => 2, 'unit_price' => 50, 'cost_price' => 10, 'total_price' => 100]);
            SalePayment::create(['sale_id' => $sale->id, 'amount' => 40, 'payment_method' => 'cash', 'payment_date' => now(), 'received_by' => $user->id]);
        }
        $request = $this->requestFor(['per_page' => 2]);
        $data = app(ReportsController::class)->salesReport($request)->getData(true);
        $this->assertCount(6, $data['data']);
        $this->assertArrayNotHasKey('pagination', $data);
        $this->assertEquals(600, $data['summary']['total_amount']);
        $this->assertEquals(120, $data['summary']['total_cost']);
        $this->assertEquals(240, $data['summary']['total_received']);
        $this->assertEquals(360, $data['summary']['total_due']);
        $counts = [];
        foreach ([2, 6] as $size) {
            $this->requestFor(['per_page' => $size]);
            DB::enableQueryLog();
            DB::flushQueryLog();
            $invoices = app(InvoiceController::class)->index()->getData(true);
            $counts[] = count(DB::getQueryLog());
            DB::disableQueryLog();
            $this->assertCount($size, $invoices['data']);
            $this->assertSame('Test product', $invoices['data'][0]['products'][0]);
        }
        $this->assertSame($counts[0], $counts[1]);
        $request = $this->requestFor(['per_page' => 2]);
        $data = app(ReportsController::class)->salesmanReport($request, $user->id)->getData(true);
        $this->assertCount(6, $data['data']['sales']);
        $this->assertArrayNotHasKey('pagination', $data['data']);
        $this->assertEquals(600, $data['data']['total_amount']);
    }

    public function test_product_listing_query_count_is_constant_for_more_products(): void
    {
        for ($i = 0; $i < 6; $i++) {
            $product = $this->product();
            ProductVariant::create(['product_id' => $product->id, 'sku' => 'PRODUCT-'.$i]);
        }
        $counts = [];
        foreach ([2, 6] as $size) {
            $request = $this->requestFor(['limit' => $size]);
            DB::enableQueryLog();
            DB::flushQueryLog();
            $response = app(ProductController::class)->index($request);
            $counts[] = count(DB::getQueryLog());
            DB::disableQueryLog();
            $this->assertSame(200, $response->getStatusCode());
        }
        $this->assertSame($counts[0], $counts[1]);
    }

    public function test_stock_report_returns_all_matching_catalogue_lots_and_variants(): void
    {
        $product = $this->product();
        $product->update(['product_type_id' => ProductType::create(['name' => 'Catalogue'])->id]);
        $article = CatalogProductArticle::create(['product_id' => $product->id, 'article_number' => 'A']);
        foreach ([0, 4, 8] as $quantity) {
            CatalogProductArticleLot::create(['article_id' => $article->id, 'lot_number' => 'L'.$quantity, 'quantity' => $quantity, 'is_active' => true]);
        }
        $variantProduct = $this->product();
        $variantProduct->update(['is_variant_product' => true]);
        $variant = ProductVariant::create(['product_id' => $variantProduct->id, 'sku' => 'V']);
        Inventory::create(['variant_id' => $variant->id, 'current_stock' => 5]);
        $request = $this->requestFor(['per_page' => 1, 'min_stock' => 3, 'max_stock' => 6]);
        $data = app(ReportsController::class)->stockReport($request)->getData(true);
        $this->assertArrayNotHasKey('pagination', $data);
        $this->assertCount(2, $data['data']);
        $this->assertSame('Test product.A.L4', $data['data'][0]['name']);
    }

    public function test_supplier_ledger_totals_are_independent_of_both_pages(): void
    {
        $supplier = Supplier::create(['name' => 'Supplier']);
        $account = SupplierAccount::create(['supplier_id' => $supplier->id, 'balance' => 75]);
        for ($i = 0; $i < 3; $i++) {
            Purchase::create(['supplier_id' => $supplier->id, 'invoice_no' => 'P'.$i, 'invoice_date' => now(), 'total_amount' => 100, 'due_amount' => 25]);
            SupplierAccountTransaction::create(['supplier_account_id' => $account->id, 'type' => 'credit', 'amount' => 75, 'balance_after' => 75]);
        }
        $this->requestFor(['per_page' => 1]);
        $controller = app(SupplierLedgerController::class);
        $data = $controller->supplierInvoiceLedger($supplier->id)->getData(true)['data'];
        $this->assertCount(1, $data['ledger']);
        $this->assertCount(1, $data['payments']);
        $this->assertEquals(3, $data['summary']['total_invoices']);
        $this->assertEquals(225, $data['summary']['total_received']);
        $this->assertEquals(75, $data['summary']['total_due']);
        $data = $controller->supplierPaymentsLedger($supplier)->getData(true)['data'];
        $this->assertCount(1, $data['ledger']);
        $this->assertEquals(225, $data['summary']['total_credit']);
    }

    public function test_reports_ignore_page_parameters_and_empty_reports_work(): void
    {
        $request = $this->requestFor(['page' => 999, 'per_page' => 1, 'limit' => 1]);
        $controller = app(ReportsController::class);
        foreach (['salesReport', 'purchaseReport', 'expensesReport', 'posReturnsReport', 'purchaseReturnsReport', 'stockReport'] as $method) {
            $data = $controller->$method($request)->getData(true);
            $this->assertArrayNotHasKey('pagination', $data);
            $this->assertSame([], $data['data']);
        }
    }

    public function test_catalogue_product_queries_do_not_grow_per_article(): void
    {
        $type = ProductType::create(['name' => 'Catalogue']);
        for ($i = 0; $i < 5; $i++) {
            $product = $this->product();
            $product->update(['product_type_id' => $type->id]);
            $article = CatalogProductArticle::create(['product_id' => $product->id, 'article_number' => 'ARTICLE-'.$i]);
            CatalogProductArticleLot::create(['article_id' => $article->id, 'lot_number' => 'LOT-'.$i, 'quantity' => 5, 'is_active' => true]);
        }
        $counts = [];
        foreach ([2, 5] as $size) {
            $request = $this->requestFor(['limit' => $size]);
            DB::enableQueryLog();
            DB::flushQueryLog();
            $data = app(ProductController::class)->index($request)->getData(true);
            $counts[] = count(DB::getQueryLog());
            DB::disableQueryLog();
            $this->assertCount($size, $data['data']);
            $this->assertEquals(5, $data['data'][0]['articles'][0]['current_stock']);
        }
        $this->assertSame($counts[0], $counts[1]);
    }

    public function test_inventory_and_category_detail_keep_array_rows(): void
    {
        $product = $this->product();
        ProductVariant::create(['product_id' => $product->id, 'sku' => 'inventory']);
        $this->requestFor(['per_page' => 1]);
        $data = app(InventoryController::class)->inventoryReport()->getData(true);
        $this->assertCount(1, $data['data']);
        $this->assertArrayNotHasKey('pagination', $data);
        $data = app(CategoryController::class)->show($product->category)->getData(true);
        $this->assertCount(1, $data['data']['products']);
        $this->assertSame(1, $data['data']['pagination']['total']);
    }
}
