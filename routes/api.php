<?php

use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\CategoryController;
use App\Http\Controllers\Api\ProductController;
use App\Http\Controllers\Api\SupplierController;
use Illuminate\Support\Facades\Route;

Route::post('/auth/login', [AuthController::class, 'login'])
    ->middleware('throttle:auth.login')
    ->name('api.auth.login');

Route::apiResource('categories', CategoryController::class);

Route::get('products', [ProductController::class, 'search'])->name('api.products.search');
Route::apiResource('products', ProductController::class)->except(['index']);

Route::apiResource('suppliers', SupplierController::class);

Route::middleware('auth:api')->group(function (): void {
    Route::get('/user', [AuthController::class, 'user'])->name('api.user');
    Route::post('/auth/logout', [AuthController::class, 'logout'])->name('api.auth.logout');
});
