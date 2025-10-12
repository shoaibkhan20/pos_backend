<?php

use App\Http\Controllers\AuthController;
use App\Http\Controllers\RolePermissionController;
use App\Http\Controllers\UserController;
use Illuminate\Support\Facades\Route;

Route::post('/login', [AuthController::class, 'login']);
Route::post('/verify-otp', [AuthController::class, 'verifyOtp']);

Route::middleware(['auth:sanctum'])->group(function () {
    Route::get('/me', [AuthController::class, 'me']);
    Route::post('/users', [UserController::class, 'register']);
    Route::get('/users', [UserController::class, 'index']);
    Route::post('/pin/set', [AuthController::class, 'setPin']);
    Route::post('/pin/login', [AuthController::class, 'loginWithPin']);
    Route::post('/roles', [RolePermissionController::class, 'createRole']);
    Route::get('/roles', [RolePermissionController::class, 'getRolesWithPermissions']);
    Route::post('/permissions', [RolePermissionController::class, 'createAndAssignPermissions']);
});
