<?php

use App\Http\Controllers\Api\AuthController;
use Illuminate\Support\Facades\Route;

Route::post('/auth/login', [AuthController::class, 'login'])
    ->middleware('throttle:auth.login')
    ->name('api.auth.login');

Route::middleware('auth:api')->group(function (): void {
    Route::get('/user', [AuthController::class, 'user'])->name('api.user');
    Route::post('/auth/logout', [AuthController::class, 'logout'])->name('api.auth.logout');
});
