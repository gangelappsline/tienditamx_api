<?php

use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\BenefitController;
use App\Http\Controllers\Api\CategoryController;
use App\Http\Controllers\Api\CustomerController;
use App\Http\Controllers\Api\OrderController;
use App\Http\Controllers\Api\ProductPhotoController;
use App\Http\Controllers\Api\ProductController;
use App\Http\Controllers\Api\ReportController;
use App\Http\Controllers\Api\SupplierController;
use Illuminate\Support\Facades\Route;

Route::post('/auth/login', [AuthController::class, 'login'])
    ->middleware('throttle:auth.login')
    ->name('api.auth.login');

Route::apiResource('categories', CategoryController::class);

Route::get('products', [ProductController::class, 'search'])->name('api.products.search');
Route::apiResource('products', ProductController::class)->except(['index']);
Route::apiResource('products/{id}/photo', ProductPhotoController::class)->only(['store','update']);

Route::apiResource('suppliers', SupplierController::class);

// Clientes: se buscan por número de teléfono (o nombre).
Route::get('customers/search', [CustomerController::class, 'search'])
    ->name('api.customers.search');
Route::apiResource('customers', CustomerController::class);

// Beneficios de un cliente: saldo acumulado e historial.
Route::get('customers/{customer}/benefits', [BenefitController::class, 'customerSummary'])
    ->name('api.customers.benefits');

// Órdenes de venta; el cliente es opcional.
Route::apiResource('orders', OrderController::class)->only(['index', 'store', 'show', 'destroy']);

// Beneficios de clientes (cashback, canjes y ajustes).
Route::apiResource('benefits', BenefitController::class)->only(['index', 'store', 'destroy']);

Route::middleware('auth:api')->group(function (): void {
    Route::get('/user', [AuthController::class, 'user'])->name('api.user');
    Route::post('/auth/logout', [AuthController::class, 'logout'])->name('api.auth.logout');
});

// Reportes: requieren sesión de administrador o caja.
Route::middleware(['auth:api', 'role:administrador,caja'])->group(function (): void {
    Route::get('reports/sales', [ReportController::class, 'sales'])->name('api.reports.sales');
    Route::get('reports/benefits', [ReportController::class, 'benefits'])->name('api.reports.benefits');
});
