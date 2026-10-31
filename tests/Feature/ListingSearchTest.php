<?php

namespace Tests\Feature;

use App\Http\Controllers\Books\CatalogueBooksController;
use App\Http\Controllers\Customers\CustomerController;
use App\Http\Controllers\Ledger\CustomerLedgerController;
use App\Http\Controllers\Ledger\SupplierLedgerController;
use App\Http\Controllers\Pos\InvoiceController;
use App\Http\Controllers\Products\ProductController;
use App\Http\Controllers\Reports\ReportsController;
use App\Models;
use App\Support\ListingSearch;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Tests\TestCase;

class ListingSearchTest extends TestCase
{
    use RefreshDatabase;

    private function requestFor(array $params = []): Request
    {
        $request = Request::create('/test', 'GET', $params);
        $this->app->instance('request', $request);

        return $request;
    }

    private function user(): Models\User
    {
        return Models\User::create(['name' => 'Tester', 'email' => 'search@example.com', 'mobile' => '123456', 'cnic' => '123456', 'password' => bcrypt('password')]);
    }

    private function customer(string $name): Models\Customer
    {
        return Models\Customer::create(['name' => $name, 'phone' => '999999'.(Models\Customer::count() + 1), 'customer_type_id' => Models\CustomerType::firstOrCreate(['name' => 'Retail'])->id]);
    }

    private function product(string $name): Models\Product
    {
        return Models\Product::create(['name' => $name, 'product_type_id' => Models\ProductType::firstOrCreate(['name' => 'Simple'])->id, 'category_id' => Models\Category::firstOrCreate(['name' => 'General'])->id]);
    }

    private function sale(Models\User $user, string $invoice, ?Models\Customer $customer = null): Models\Sale
    {
        $sale = Models\Sale::create(['user_id' => $user->id, 'customer_id' => $customer?->id, 'total_amount' => 100, 'grand_total' => 100, 'sale_date' => now(), 'status' => 'partial', 'payment_method' => 'cash']);
        Models\Invoice::create(['sale_id' => $sale->id, 'invoice_number' => $invoice]);
        Models\SalePayment::create(['sale_id' => $sale->id, 'amount' => 40, 'payment_method' => 'cash', 'payment_date' => now(), 'received_by' => $user->id]);

        return $sale;
    }

    public function test_all_search_profiles_execute_against_the_actual_schema(): void
    {
        $this->requestFor(['search' => 'needle']);
        foreach ([Models\Customer::class, Models\Supplier::class, Models\User::class, Models\SupplierAccount::class, Models\Expense::class, Models\BookIssue::class, Models\BookIssueItem::class, Models\ProductBatch::class, Models\Invoice::class, Models\Sale::class, Models\Purchase::class, Models\PurchaseItem::class, Models\PosReturn::class, Models\PurchaseItemReturn::class, Models\CustomerLedgerTransaction::class, Models\SupplierAccountTransaction::class, Models\Product::class, Models\CatalogueBook::class] as $model) {
            $query = $model::query();
            ListingSearch::apply($query);
            $this->assertSame(0, $query->count(), $model);
        }
    }

    public function test_customer_search_finds_rows_outside_first_page_and_counts_matches(): void
    {
        for ($i = 0; $i < 18; $i++) {
            $this->customer('Unrelated '.$i);
        }
        $target = $this->customer('Rare Customer');
        $this->requestFor(['per_page' => 10]);
        $this->assertNotContains($target->id, array_column(app(CustomerController::class)->index()->getData(true)['data'], 'id'));
        $this->requestFor(['search' => '  rArE  ', 'per_page' => 10]);
        $data = app(CustomerController::class)->index()->getData(true);
        $this->assertSame([$target->id], array_column($data['data'], 'id'));
        $this->assertSame(1, $data['pagination']['total']);
        $this->requestFor(['search' => 'Unrelated', 'page' => 2, 'per_page' => 10]);
        $data = app(CustomerController::class)->index()->getData(true);
        $this->assertCount(8, $data['data']);
        $this->assertSame(18, $data['pagination']['total']);
    }

    public function test_search_zero_wildcards_and_blank_are_handled_as_text(): void
    {
        $literal = $this->customer('Offer 100%_!');
        $this->customer('Other');
        foreach (['%', '_', '!'] as $term) {
            $this->requestFor(['search' => $term]);
            $data = app(CustomerController::class)->index()->getData(true);
            $this->assertSame([$literal->id], array_column($data['data'], 'id'));
        }
        $this->requestFor(['search' => '0']);
        $this->assertSame(1, app(CustomerController::class)->index()->getData(true)['pagination']['total']);
        $this->requestFor(['search' => '   ']);
        $this->assertSame(2, app(CustomerController::class)->index()->getData(true)['pagination']['total']);
        $this->requestFor(['search' => "' OR 1=1 --"]);
        $this->assertSame(0, app(CustomerController::class)->index()->getData(true)['pagination']['total']);
    }

    public function test_invalid_search_returns_validation_error_over_http(): void
    {
        $user = $this->user();
        foreach (['/api/customers', '/api/supplier-payments', '/api/products', '/api/reports/sales'] as $url) {
            $this->actingAs($user, 'sanctum')->getJson($url.'?search[]=bad')->assertUnprocessable()->assertJsonValidationErrors('search');
            $this->getJson($url.'?search='.str_repeat('a', 101))->assertUnprocessable();
        }
    }

    public function test_invoice_product_name_search_and_report_summary_use_full_filtered_query(): void
    {
        $user = $this->user();
        $target = $this->sale($user, 'RARE-001');
        $other = $this->sale($user, 'OTHER-001');
        $product = $this->product('Unique velvet');
        $variant = Models\ProductVariant::create(['product_id' => $product->id, 'sku' => 'UV']);
        Models\SaleItem::create(['sale_id' => $target->id, 'itemable_type' => Models\ProductVariant::class, 'itemable_id' => $variant->id, 'quantity' => 2, 'unit_price' => 50, 'cost_price' => 10, 'total_price' => 100]);
        $request = $this->requestFor(['search' => 'velvet', 'per_page' => 1]);
        $data = app(InvoiceController::class)->index()->getData(true);
        $this->assertSame('RARE-001', $data['data'][0]['invoice_number']);
        $this->assertSame(1, $data['pagination']['total']);
        $data = app(ReportsController::class)->salesReport($request)->getData(true);
        $this->assertEquals(100, $data['summary']['total_amount']);
        $this->assertEquals(40, $data['summary']['total_received']);
        $this->assertEquals(20, $data['summary']['total_cost']);
        $request = $this->requestFor(['search' => 'velvet', 'status' => 'paid']);
        $this->assertSame([], app(ReportsController::class)->salesReport($request)->getData(true)['data']);
    }

    public function test_nested_customer_history_cannot_escape_customer_scope_and_keeps_account_summary(): void
    {
        $user = $this->user();
        $customer = $this->customer('One');
        $other = $this->customer('Two');
        $this->sale($user, 'MATCH-1', $customer);
        $this->sale($user, 'OTHER-1', $customer);
        $this->sale($user, 'MATCH-2', $other);
        foreach ([$customer, $other] as $owner) {
            Models\CustomerLedgerTransaction::create(['customer_id' => $owner->id, 'type' => 'credit', 'remarks' => 'MATCH payment', 'amount' => 40, 'balance_after' => 60]);
        }
        $request = $this->requestFor(['search' => 'MATCH', 'limit' => 1]);
        $data = app(CustomerLedgerController::class)->customerInvoiceLedger($request, $customer->id)->getData(true)['data'];
        $this->assertSame(1, $data['pagination']['total']);
        $this->assertSame(1, $data['transactions_pagination']['total']);
        $this->assertEquals(2, $data['summary']['total_invoices']);
        $this->assertEquals(200, $data['summary']['total_amount']);
    }

    public function test_stock_search_matches_only_matching_flattened_lot_rows(): void
    {
        $product = $this->product('Velvet');
        $product->update(['product_type_id' => Models\ProductType::create(['name' => 'Catalogue'])->id]);
        $article = Models\CatalogProductArticle::create(['product_id' => $product->id, 'article_number' => 'A']);
        foreach (['hidden-needle', 'other'] as $name) {
            Models\CatalogProductArticleLot::create(['article_id' => $article->id, 'lot_number' => $name, 'quantity' => 5, 'is_active' => true]);
        }
        $request = $this->requestFor(['search' => 'needle', 'per_page' => 1]);
        $data = app(ReportsController::class)->stockReport($request)->getData(true);
        $this->assertCount(1, $data['data']);
        $this->assertArrayNotHasKey('pagination', $data);
        $this->assertSame('Velvet.A.hidden-needle', $data['data'][0]['name']);
    }

    public function test_supplier_history_search_preserves_scope_and_account_totals(): void
    {
        $suppliers = [];
        foreach (['One', 'Two'] as $name) {
            $supplier = Models\Supplier::create(['name' => $name]);
            $account = Models\SupplierAccount::create(['supplier_id' => $supplier->id, 'balance' => 50]);
            foreach (['MATCH', 'Other'] as $label) {
                Models\Purchase::create(['supplier_id' => $supplier->id, 'invoice_no' => $label.'-'.$name, 'invoice_date' => now(), 'total_amount' => 100, 'due_amount' => 25]);
                Models\SupplierAccountTransaction::create(['supplier_account_id' => $account->id, 'type' => 'credit', 'remarks' => $label, 'amount' => 75, 'balance_after' => 50]);
            }
            $suppliers[] = $supplier;
        }
        $this->requestFor(['search' => 'MATCH', 'per_page' => 1]);
        $data = app(SupplierLedgerController::class)->supplierInvoiceLedger($suppliers[0]->id)->getData(true)['data'];
        $this->assertSame(1, $data['pagination']['total']);
        $this->assertSame(1, $data['payments_pagination']['total']);
        $this->assertSame('MATCH-One', $data['ledger'][0]['invoice_number']);
        $this->assertEquals(2, $data['summary']['payments_count']);
        $this->assertEquals(150, $data['summary']['total_received']);
        $this->assertEquals(50, $data['summary']['total_due']);
    }

    public function test_book_issue_history_search_preserves_book_quantity_and_scopes(): void
    {
        $books = [];
        foreach (['One', 'Two'] as $name) {
            $book = Models\CatalogueBook::create(['name' => $name, 'date' => now(), 'quantity' => 10]);
            foreach (['MATCH', 'Other'] as $label) {
                $issue = Models\BookIssue::create(['tracking_number' => $label.'-'.$name, 'customer_name' => $label, 'issue_date' => now(), 'status' => 'issued']);
                Models\BookIssueItem::create(['book_issue_id' => $issue->id, 'catalogue_book_id' => $book->id, 'quantity' => 1, 'status' => 'issued']);
            }
            $books[] = $book;
        }
        $this->requestFor(['search' => 'MATCH', 'per_page' => 1]);
        $data = app(CatalogueBooksController::class)->show($books[0]->id)->getData(true)['data'];
        $this->assertSame(1, $data['issues_pagination']['total']);
        $this->assertCount(1, $data['active_issues']);
        $this->assertSame(2, $data['issued_quantity']);
        $this->assertSame(8, $data['available_quantity']);
    }

    public function test_product_purchase_history_search_filters_before_pagination(): void
    {
        $product = $this->product('One');
        $other = $this->product('Two');
        foreach ([$product, $other] as $item) {
            $variant = Models\ProductVariant::create(['product_id' => $item->id, 'sku' => 'SKU-'.$item->id]);
            Models\Inventory::create(['variant_id' => $variant->id, 'current_stock' => 5]);
            foreach (['MATCH', 'Other'] as $label) {
                $purchase = Models\Purchase::create(['invoice_no' => $label.'-'.$item->id, 'invoice_date' => now(), 'total_amount' => 100]);
                Models\PurchaseItem::create(['purchase_id' => $purchase->id, 'itemable_type' => Models\ProductVariant::class, 'itemable_id' => $variant->id, 'quantity' => 1]);
            }
        }
        $this->requestFor(['search' => 'MATCH', 'per_page' => 1]);
        $data = app(ProductController::class)->show($product->id)->getData(true)['data'];
        $this->assertSame(1, $data['purchase_history_pagination']['total']);
        $this->assertCount(1, $data['purchase_history']);
        $this->assertSame('One', $data['name']);
    }

    public function test_trashed_user_search_reaches_listing_and_excludes_active_users(): void
    {
        $user = $this->user();
        $deleted = Models\User::create(['name' => 'Hidden Needle', 'email' => 'deleted@example.com', 'mobile' => '888', 'cnic' => '888', 'password' => bcrypt('password')]);
        $deleted->delete();
        $response = $this->actingAs($user, 'sanctum')->getJson('/api/users/trashed?search=needle&per_page=1');
        $response->assertOk()->assertJsonPath('pagination.total', 1)->assertJsonPath('data.0.id', $deleted->id);
        $this->getJson('/api/users?search=needle')->assertOk()->assertJsonPath('pagination.total', 0);
    }
}
