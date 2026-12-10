<?php

use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\SlotApiController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

Route::get('/user', function (Request $request) {
    return $request->user();
})->middleware('auth:sanctum');

Route::prefix('v1')->name('api.v1.')->group(function (): void {
    Route::prefix('auth')->name('auth.')->group(function (): void {
        Route::post('/login', [AuthController::class, 'login'])
            ->middleware('throttle:api-login')
            ->name('login');
        Route::post('/register', [AuthController::class, 'register'])->name('register');

        Route::middleware(['auth:sanctum', 'active.user'])->group(function (): void {
            Route::post('/logout', [AuthController::class, 'logout'])->name('logout');
            Route::get('/me', [AuthController::class, 'me'])->name('me');
        });
    });

    // Slot Generation API
    Route::get('/slots', [SlotApiController::class, 'getSlots'])->name('slots');
});
