<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\DashboardController;
use App\Http\Controllers\Api\ReportsController;
use App\Http\Controllers\Api\ResourceController;
use App\Http\Controllers\Api\UserController;

// ============================================
// PUBLIC ROUTES
// ============================================

Route::post('/login', [AuthController::class, 'login']);

// ============================================
// AUTHENTICATED ROUTES
// ============================================

Route::middleware('auth:sanctum')->group(function () {

    // Authentication
    Route::post('/logout', [AuthController::class, 'logout']);
    Route::get('/me', [AuthController::class, 'me']);

    // Dashboard
    Route::get('/dashboard', [DashboardController::class, 'index']);

    // Reports
    Route::get('/reports/{tab}', [ReportsController::class, 'show'])
        ->whereIn('tab', ['sales', 'inventory', 'production', 'finance']);

    // ========================================
    // ADMIN - USERS & ROLES
    // ========================================

Route::middleware('role:admin')->group(function () {
    Route::get('/users', [UserController::class, 'index']);
    Route::post('/users', [UserController::class, 'store']);
    Route::put('/users/{user}', [UserController::class, 'update']);
    Route::patch('/users/{user}', [UserController::class, 'update']);
    Route::delete('/users/{user}', [UserController::class, 'destroy']);
});

    // ========================================
    // CRM MODULES
    // ========================================

    $modules = 'leads|contacts|accounts|opportunities|quotations|orders|projects|products|suppliers|purchase-orders|stock|work-orders|inspections|ncr|assets|shipments|invoices|tickets';

    Route::get('/{module}', [ResourceController::class, 'index'])
        ->where('module', $modules);

    Route::post('/{module}', [ResourceController::class, 'store'])
        ->where('module', $modules);

    Route::get('/{module}/{id}', [ResourceController::class, 'show'])
        ->where('module', $modules)
        ->whereNumber('id');

    Route::put('/{module}/{id}', [ResourceController::class, 'update'])
        ->where('module', $modules)
        ->whereNumber('id');

    Route::patch('/{module}/{id}', [ResourceController::class, 'update'])
        ->where('module', $modules)
        ->whereNumber('id');

    Route::delete('/{module}/{id}', [ResourceController::class, 'destroy'])
        ->where('module', $modules)
        ->whereNumber('id');
});
