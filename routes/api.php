<?php

use App\Http\Controllers\AuthController;
use App\Http\Controllers\RolePermissionController;
use App\Http\Controllers\UserController;
use Illuminate\Support\Facades\Route;

Route::post('/login', [AuthController::class, 'login']);
Route::post('/verify-otp', [AuthController::class, 'verifyOtp']);

Route::middleware(['auth:sanctum'])->group(function () {
    Route::post('/set-pin', [AuthController::class, 'setPin']);
    Route::post('/login-pin', [AuthController::class, 'loginWithPin']);
    Route::get('/me', [AuthController::class, 'me']);
    Route::post('/users', [UserController::class, 'register']);
    Route::get('/users', [UserController::class, 'index']);
    Route::post('/roles', [RolePermissionController::class, 'createRole']);
    Route::get('/roles', [RolePermissionController::class, 'getRolesWithPermissions']);
    Route::post('/permissions', [RolePermissionController::class, 'createAndAssignPermissions']);
});
