<?php

use App\Http\Controllers\ActivityLogController;
use App\Http\Controllers\Customers\CustomerController;
use App\Http\Controllers\Customers\CustomerPaymentsConroller;
use App\Http\Controllers\Customers\CustomerTypeController;
use App\Http\Controllers\Dashboard\DashboardController;
use App\Http\Controllers\Expenses\ExpenseController;
use App\Http\Controllers\Expenses\ExpenseTypeController;
use App\Http\Controllers\Ledger\CustomerLedgerController;
use App\Http\Controllers\Ledger\SupplierLedgerController;
use App\Http\Controllers\Pos\InvoiceController;
use App\Http\Controllers\Pos\PosController;
use App\Http\Controllers\Pos\ReturnsController;
use App\Http\Controllers\Products\BrandController;
use App\Http\Controllers\Products\CategoryController;
use App\Http\Controllers\Products\InventoryController;
use App\Http\Controllers\Products\ProductBatchController;
use App\Http\Controllers\Products\ProductController;
use App\Http\Controllers\Products\ProductTypeController;
use App\Http\Controllers\Products\StockCheckController;
use App\Http\Controllers\Products\TaxTypeController;
use App\Http\Controllers\Products\UnitController;
use App\Http\Controllers\Products\VariantAttributeController;
use App\Http\Controllers\Purchases\PurchaseController;
use App\Http\Controllers\Purchases\ReturnPurchaseController;
use App\Http\Controllers\Settings\PaymentOptionController;
use App\Http\Controllers\Settings\SettingController;
use App\Http\Controllers\Suppliers\SupplierController;
use App\Http\Controllers\Suppliers\SupplierPaymentsController;
use App\Http\Controllers\Users\AuthController;
use App\Http\Controllers\Users\RolePermissionController;
use App\Http\Controllers\Users\UserController;
use App\Http\Controllers\Products\TagController;
use App\Http\Controllers\Reports\ReportsController;
use App\Http\Controllers\Books\CatalogueBooksController;
use App\Http\Controllers\Books\CatalogueBookCategoryController;
use App\Http\Controllers\Books\BookIssuesController;
use App\Http\Controllers\Testing\TestingResetController;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Cache;
use App\Http\Controllers\CurrencyController;


Route::get('/', function () {
    // DB check
    try {
        DB::connection()->getPdo();
        $dbStatus = 'connected';
    } catch (\Exception $e) {
        $dbStatus = 'failed';
    }
    // Cache check (optional but valuable)
    try {
        Cache::put('health_check', 'ok', 10);
        $cacheStatus = Cache::get('health_check') === 'ok' ? 'working' : 'failed';
    } catch (\Exception $e) {
        $cacheStatus = 'failed';
    }

    return response()->json([
        'status' => 'running',
        'app' => [
            'name' => config('app.name'),
            'env' => config('app.env'),
            'debug' => config('app.debug'),
            'url' => config('app.url'),
        ],
        'server' => [
            'php_version' => phpversion(),
            'laravel_version' => app()->version(),
            'timezone' => config('app.timezone'),
        ],
        'services' => [
            'database' => $dbStatus,
            'cache' => $cacheStatus,
        ],
        'timestamp' => now(),
    ]);
});


Route::post('/login', [AuthController::class, 'login']);
Route::post('/verify-otp', [AuthController::class, 'verifyOtp']);
Route::post('/forgot-password', [AuthController::class, 'forgotPassword']);
Route::post('/forgot-password/verify-otp', [AuthController::class, 'verifyForgotPasswordOtp']);

Route::middleware(['auth:sanctum'])->group(function () {
    Route::get('/activity-logs', [ActivityLogController::class, 'index']);
    Route::get('/activity-logs/{activityLog}', [ActivityLogController::class, 'show']);
    Route::get('/me', [AuthController::class, 'me']);
    Route::get('/auth/validate', function () {
        return response()->json(['success' => true]);
    })->middleware('throttle:60,1');
    Route::post('/reset-password', [AuthController::class, 'resetPassword']);
    // TESTING ONLY — Remove before production
    Route::delete('/testing/reset-sales', [TestingResetController::class, 'resetSales']);
    Route::delete('/testing/reset-purchases', [TestingResetController::class, 'resetPurchases']);
    // Dashboard Statistics
    Route::get('/dashboard/statistics', [DashboardController::class, 'statistics']);
    Route::post('/logout', [AuthController::class, 'logout']);
    Route::post('/users', [UserController::class, 'register']);
    Route::get('/users', [UserController::class, 'index']);
    // Static routes must precede /users/{id}.
    Route::get('users/trashed', [UserController::class, 'trashedUsers']);
    Route::get('/users/{id}', [UserController::class, 'show']);
    Route::patch('/users/{id}', [UserController::class, 'update']);
    Route::delete('/users/{id}', [UserController::class, 'destroy']);
    Route::post('users/{id}/restore', [UserController::class, 'restore']);
    Route::delete('users/{id}/force', [UserController::class, 'forceDelete']);
    Route::post('/pin/set', [AuthController::class, 'setPin']);
    Route::post('/pin/login', [AuthController::class, 'loginWithPin']);
    Route::post('/roles', [RolePermissionController::class, 'createRoleWithPermissions']);
    Route::get('/roles', [RolePermissionController::class, 'getRolesWithPermissions']);
    Route::patch('/roles/{id}', [RolePermissionController::class, 'update']);
    Route::put('/roles/{id}', [RolePermissionController::class, 'update']);
    Route::delete('/roles/{id}', [RolePermissionController::class, 'destroy']);
    Route::post('/permissions', [RolePermissionController::class, 'createAndAssignPermissions']);
    // customer types
    Route::post('/customers/types', [CustomerTypeController::class, 'store']);
    Route::get('/customers/types', [CustomerTypeController::class, 'index']);
    Route::patch('/customers/types/{id}', [CustomerTypeController::class, 'update']);
    Route::delete('/customers/types/{id}', [CustomerTypeController::class, 'destroy']);
    Route::get('/customers/types/dropdown', [CustomerTypeController::class, 'dropdown']);
    // customers
    Route::post('/customers', [CustomerController::class, 'store']);
    Route::get('/customers', [CustomerController::class, 'index']);
    Route::get('/customers/{id}', [CustomerController::class, 'show']);
    Route::patch('/customers/{id}', [CustomerController::class, 'update']);
    Route::delete('/customers/{id}', [CustomerController::class, 'destroy']);
    // customer paymetns
    Route::post('/customer/{customerId}/pay-dues', [CustomerPaymentsConroller::class, 'payAllDues']);
    // Resource route (standard CRUD: index, store, show, update, destroy)
    Route::apiResource('categories', CategoryController::class);
    Route::apiResource('brands', BrandController::class);
    Route::apiResource('product-types', ProductTypeController::class);
    Route::apiResource('units', UnitController::class);
    Route::apiResource('tax-types', TaxTypeController::class);
    // variations
    Route::apiResource('variations', VariantAttributeController::class);
    Route::delete('/variations/value/{id}', [VariantAttributeController::class, 'destroyValue']);
    // Generic polymorphic tag attributes
    Route::apiResource('tags', TagController::class);
    // Legacy support endpoints
    Route::get('catalogue-colors', [TagController::class, 'indexColors']);
    Route::post('catalogue-colors', [TagController::class, 'storeColor']);
    Route::get('catalogue-colors/{id}', [TagController::class, 'show']);
    Route::patch('catalogue-colors/{id}', [TagController::class, 'update']);
    Route::delete('catalogue-colors/{id}', [TagController::class, 'destroy']);

    Route::get('catalogue-shapes', [TagController::class, 'indexShapes']);
    Route::post('catalogue-shapes', [TagController::class, 'storeShape']);
    Route::get('catalogue-shapes/{id}', [TagController::class, 'show']);
    Route::patch('catalogue-shapes/{id}', [TagController::class, 'update']);
    Route::delete('catalogue-shapes/{id}', [TagController::class, 'destroy']);
    // products
    Route::post('/products', [ProductController::class, 'store']);
    Route::get('/products', [ProductController::class, 'index']);
    Route::get('/products/trashed', [ProductController::class, 'trashedProducts']);
    Route::get('/products/{id}', [ProductController::class, 'show']);
    Route::patch('/products/{id}', [ProductController::class, 'update']);
    Route::delete('/products/{id}', [ProductController::class, 'destroy']);
    Route::post('/products/{id}/restore', [ProductController::class, 'restore']);
    Route::post('/products/{id}/images', [ProductController::class, 'addImage']);
    Route::delete('/products/{id}/images', [ProductController::class, 'removeImage']);
    // catalogue articles
    Route::post('catalogue-articles', [ProductController::class, 'addCatalogueArticle']);
    // catalogue lots
    Route::post('catalogue-lots', [ProductController::class, 'addCatalogueLot']);
    Route::patch('catalogue-lots/{lot}', [ProductController::class, 'updateCatalogLot']);
    // Stock Check 
    Route::post('stock-check/flag', [StockCheckController::class, 'flag']);
    Route::post('stock-check/status', [StockCheckController::class, 'status']);
    Route::post('stock-check/{stockCheck}/resolve', [StockCheckController::class, 'resolve']);
    Route::post('stock-check/{stockCheck}/inspect', [StockCheckController::class, 'startInspection']);
    Route::post('stock-check/{stockCheck}/damaged', [StockCheckController::class, 'markDamaged']);
    // Batches
    Route::apiResource('batches', ProductBatchController::class);
    // POS
    Route::get('/pos/products', [PosController::class, 'posProducts']);
    Route::post('/pos/sell', [PosController::class, 'sell']);
    Route::get('/pos/sales', [PosController::class, 'sales']);
    Route::get('/pos/invoice/{invoiceNumber}', [ReturnsController::class, 'locateSaleByInvoiceNumber']);
    Route::post('/pos/returns', [ReturnsController::class, 'processReturn']);
    // invoices
    Route::apiResource('invoices', InvoiceController::class);
    // Expenses
    Route::apiResource('expense-types', ExpenseTypeController::class);
    Route::apiResource('expenses', ExpenseController::class);
    // Settings
    Route::get('/settings', [SettingController::class, 'index']);
    Route::post('/settings', [SettingController::class, 'save']);
    Route::post('/settings/upload', [SettingController::class, 'upload']);
    // Route::post('/settings/save', [SettingController::class, 'save']);
    Route::apiResource('/settings/payment-options', PaymentOptionController::class);
    Route::delete('/settings/delete', [SettingController::class, 'destroy']);
    // Suppliers
    Route::apiResource('/suppliers', SupplierController::class);
    Route::patch('/suppliers/{id}/status', [SupplierController::class, 'updateStatus']);
    // Supplier Payments
    // List all payments (optionally filtered by supplier_id via query)
    Route::get('supplier-payments', [SupplierPaymentsController::class, 'index']);
    // Create a new payment
    Route::post('supplier-payments', [SupplierPaymentsController::class, 'store']);
    // Show a specific payment and ensure it belongs to a supplier
    Route::get('supplier-payments/{supplierId}', [SupplierPaymentsController::class, 'show']);
    // PURCHASES    
    Route::post('/purchases', [PurchaseController::class, 'store']);
    Route::get('/purchases', [PurchaseController::class, 'index']);
    Route::get('/purchases/{id}', [PurchaseController::class, 'show']);
    Route::post('/purchases/{id}/receive', [PurchaseController::class, 'receiveQuantity']);
    Route::post('/purchases/{id}/return', [ReturnPurchaseController::class, 'store']);
    //LEDGER
    Route::get('/suppliers/{supplier}/invoice-ledger', [SupplierLedgerController::class, 'supplierInvoiceLedger']);
    Route::get('/suppliers/{supplier}/payments-ledger', [SupplierLedgerController::class, 'supplierPaymentsLedger']);
    Route::get('/customers/{customerId}/invoice-ledger', [CustomerLedgerController::class, 'customerInvoiceLedger']);
    Route::get('/ledger', [CustomerController::class, 'getLedger']);
    // INVENTORY
    Route::get('/inventory-report', [InventoryController::class, 'inventoryReport']);
    // REPORTS
    Route::get('/reports/stock', [ReportsController::class, 'stockReport']);
    Route::get('/reports/purchases', [ReportsController::class, 'purchaseReport']);
    Route::get('/reports/sales', [ReportsController::class, 'salesReport']);
    Route::get('/reports/expenses', [ReportsController::class, 'expensesReport']);
    Route::get('/reports/pos-returns', [ReportsController::class, 'posReturnsReport']);
    Route::get('/reports/purchase-returns', [ReportsController::class, 'purchaseReturnsReport']);
    Route::get('/reports/salesman/{id}', [ReportsController::class, 'salesmanReport']);

    // Catalogue Books (library lending)
    Route::apiResource('catalogue-book-categories', CatalogueBookCategoryController::class);
    Route::apiResource('catalogue-books', CatalogueBooksController::class);
    // Book Issues (issue / return / lost)
    Route::get('book-issues', [BookIssuesController::class, 'index']);
    Route::post('book-issues', [BookIssuesController::class, 'store']);
    Route::post('book-issues/search', [BookIssuesController::class, 'findByTracking']);
    Route::get('book-issues/{id}', [BookIssuesController::class, 'show']);
    // Item-level return / lost (operates on individual books within an issue)
    Route::patch('book-issue-items/{itemId}/return', [BookIssuesController::class, 'returnItem']);
    Route::patch('book-issue-items/{itemId}/lost', [BookIssuesController::class, 'markItemLost']);
    // currency managements
    Route::apiResource('currencies', CurrencyController::class);
    Route::get('active/currencies', [CurrencyController::class, 'activeCurrency']);
    Route::patch('currencies/{currency}/activate', [CurrencyController::class, 'activate']);
});
