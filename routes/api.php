<?php

use App\Http\Controllers\AuthController;
use App\Http\Controllers\BrandController;
use App\Http\Controllers\CategoryController;
use App\Http\Controllers\CustomerController;
use App\Http\Controllers\CustomerTypeController;
use App\Http\Controllers\ExpenseController;
use App\Http\Controllers\ExpenseTypeController;
use App\Http\Controllers\PaymentOptionController;
use App\Http\Controllers\PosController;
use App\Http\Controllers\ProductBatchController;
use App\Http\Controllers\ProductController;
use App\Http\Controllers\ProductTypeController;
use App\Http\Controllers\RolePermissionController;
use App\Http\Controllers\SettingController;
use App\Http\Controllers\SupplierController;
use App\Http\Controllers\TaxTypeController;
use App\Http\Controllers\UnitController;
use App\Http\Controllers\UserController;
use App\Http\Controllers\VariantAttributeController;
use Illuminate\Support\Facades\Route;

Route::post('/login', [AuthController::class, 'login']);
Route::post('/verify-otp', [AuthController::class, 'verifyOtp']);

Route::middleware(['auth:sanctum'])->group(function () {
    Route::get('/me', [AuthController::class, 'me']);
    Route::post('/logout', [AuthController::class, 'logout']);
    Route::post('/users', [UserController::class, 'register']);
    Route::get('/users', [UserController::class, 'index']);
    Route::get('/users/{id}', [UserController::class, 'show']);
    Route::patch('/users/{id}', [UserController::class, 'update']);
    Route::post('/pin/set', [AuthController::class, 'setPin']);
    Route::post('/pin/login', [AuthController::class, 'loginWithPin']);
    Route::post('/roles', [RolePermissionController::class, 'createRoleWithPermissions']);
    Route::get('/roles', [RolePermissionController::class, 'getRolesWithPermissions']);
    Route::patch('/roles/{id}', [RolePermissionController::class, 'update']);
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

    // Resource route (standard CRUD: index, store, show, update, destroy)
    Route::apiResource('categories', CategoryController::class);
    Route::apiResource('brands', BrandController::class);
    Route::apiResource('product-types', ProductTypeController::class);
    Route::apiResource('units', UnitController::class);
    Route::apiResource('tax-types', TaxTypeController::class);
    // variations
    Route::apiResource('variations', VariantAttributeController::class);
    Route::delete('/variations/value/{id}', [VariantAttributeController::class, 'destroyValue']);
    // products
    Route::post('/products', [ProductController::class, 'store']);
    Route::get('/products', [ProductController::class, 'index']);
    Route::get('/products/{id}', [ProductController::class, 'show']);
    Route::patch('/products/{id}', [ProductController::class, 'update']);
    Route::post('/products/images/{id}', [ProductController::class, 'addImage']); // for testing only
    // Batches
    Route::apiResource('batches', ProductBatchController::class);
    // POS
    Route::get('/pos/products', [PosController::class, 'posProducts']);
    Route::post('/pos/sell', [PosController::class, 'sell']);
    Route::get('/pos/sales', [PosController::class, 'sales']);
    // Expenses
    Route::apiResource('expense-types', ExpenseTypeController::class);
    Route::apiResource('expenses', ExpenseController::class);

    // Customerledger
    Route::get('/ledger', [CustomerController::class, 'getLedger']);

    // Settings
    Route::get('/settings', [SettingController::class, 'index']);
    Route::post('/settings/save', [SettingController::class, 'save']);
    Route::apiResource('/settings/payment-options', PaymentOptionController::class);

    // Suppliers
    Route::apiResource('/suppliers', SupplierController::class);

});
