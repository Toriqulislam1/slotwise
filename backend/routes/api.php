<?php

use App\Http\Controllers\Api\AdminController;
use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\CustomerController;
use App\Http\Controllers\Api\DisplayController;
use App\Http\Controllers\Api\ProviderController;
use App\Http\Controllers\Api\ReceptionController;
use App\Http\Controllers\Api\SlotApiController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

Route::get('/user', function (Request $request) {
    return $request->user();
})->middleware('auth:sanctum');

Route::prefix('v1')->name('api.v1.')->group(function (): void {
    // Public Auth Endpoints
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

    // Public Branches & Live Display Board
    Route::get('/branches', [DisplayController::class, 'branches'])->name('branches');
    Route::get('/display/{branch}', [DisplayController::class, 'show'])->name('display.show');

    // Dynamic Slot Generation API
    Route::get('/slots', [SlotApiController::class, 'getSlots'])->name('slots');

    // Authenticated Customer Portal API
    Route::prefix('customer')
        ->name('customer.')
        ->middleware(['auth:sanctum', 'active.user'])
        ->group(function (): void {
            Route::get('/appointments', [CustomerController::class, 'appointments'])->name('appointments.index');
            Route::get('/booking-options', [CustomerController::class, 'bookingOptions'])->name('booking-options');
            Route::post('/appointments', [CustomerController::class, 'storeAppointment'])->name('appointments.store');
            Route::post('/appointments/{appointment}/cancel', [CustomerController::class, 'cancelAppointment'])->name('appointments.cancel');
            Route::get('/queue/{token}', [CustomerController::class, 'queueTracker'])->name('queue.show');
        });

    // Reception Speed-Desk API
    Route::prefix('reception')
        ->name('reception.')
        ->middleware([
            'auth:sanctum',
            'active.user',
            'role_or_permission:Receptionist|Super Admin|Admin|Branch Manager',
        ])
        ->group(function (): void {
            Route::get('/desk', [ReceptionController::class, 'desk'])->name('desk');
            Route::post('/walkin', [ReceptionController::class, 'storeWalkIn'])->name('walkin');
            Route::post('/checkin/{appointment}', [ReceptionController::class, 'checkIn'])->name('checkin');
            Route::post('/call-next', [ReceptionController::class, 'callNext'])->name('call-next');
            Route::post('/skip/{token}', [ReceptionController::class, 'skip'])->name('skip');
            Route::post('/recall/{token}', [ReceptionController::class, 'recall'])->name('recall');
            Route::post('/complete/{token}', [ReceptionController::class, 'complete'])->name('complete');
            Route::post('/transfer/{token}', [ReceptionController::class, 'transfer'])->name('transfer');
        });

    // Service Provider Consultation Queue API
    Route::prefix('provider')
        ->name('provider.')
        ->middleware([
            'auth:sanctum',
            'active.user',
            'role_or_permission:Service Provider|Super Admin|Admin',
        ])
        ->group(function (): void {
            Route::get('/queue', [ProviderController::class, 'queue'])->name('queue');
            Route::post('/call-next', [ProviderController::class, 'callNext'])->name('call-next');
            Route::post('/complete/{token}', [ProviderController::class, 'complete'])->name('complete');
        });

    // Admin Dashboard & Executive Reports API
    Route::prefix('admin')
        ->name('admin.')
        ->middleware([
            'auth:sanctum',
            'active.user',
            'role_or_permission:Super Admin|Admin|Branch Manager',
        ])
        ->group(function (): void {
            Route::get('/dashboard', [AdminController::class, 'dashboard'])->name('dashboard');
            Route::get('/reports', [AdminController::class, 'reports'])->name('reports.index');
            Route::get('/reports/export', [AdminController::class, 'exportCsv'])->name('reports.export');
        });
});
