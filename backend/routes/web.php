<?php

use App\Http\Controllers\Admin\AdminDashboardController;
use App\Http\Controllers\Admin\ReportController;
use App\Http\Controllers\Auth\AuthController;
use App\Http\Controllers\Customer\CustomerPortalController;
use App\Http\Controllers\Display\QueueDisplayController;
use App\Http\Controllers\Provider\ProviderConsoleController;
use App\Http\Controllers\Reception\ReceptionController;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Web Routes
|--------------------------------------------------------------------------
*/

// Public landing redirect
Route::get('/', function () {
    if (Auth::check()) {
        return redirect(app(AuthController::class)->redirectPathForUser(Auth::user()));
    }

    return redirect()->route('login');
});

// Authentication Routes
Route::middleware('guest')->group(function () {
    Route::get('/login', [AuthController::class, 'showLoginForm'])->name('login');
    Route::post('/login', [AuthController::class, 'login']);
    Route::get('/register', [AuthController::class, 'showRegisterForm'])->name('register');
    Route::post('/register', [AuthController::class, 'register']);
});

// Public Live Display Board (Accessible in lobby without credentials)
Route::prefix('display')->name('display.')->group(function () {
    Route::get('/{branch}', [QueueDisplayController::class, 'show'])->name('board');
    Route::get('/{branch}/data', [QueueDisplayController::class, 'data'])->name('data');
});

Route::middleware(['auth', 'active.user'])->group(function () {
    Route::post('/logout', [AuthController::class, 'logout'])->name('logout');

    // Customer Portal
    Route::prefix('customer')->name('customer.')->group(function () {
        Route::get('/appointments', [CustomerPortalController::class, 'index'])->name('appointments');
        Route::get('/book', [CustomerPortalController::class, 'bookingWizard'])->name('wizard');
        Route::post('/book', [CustomerPortalController::class, 'storeBooking'])->name('wizard.store');
        Route::post('/appointments/{appointment}/cancel', [CustomerPortalController::class, 'cancelBooking'])->name('appointments.cancel');
        Route::get('/queue/{token}/track', [CustomerPortalController::class, 'liveQueueTracker'])->name('queue.track');
    });

    // Receptionist Speed-Desk Console
    Route::prefix('reception')->name('reception.')->middleware(['role_or_permission:Receptionist|Super Admin|Admin|Branch Manager'])->group(function () {
        Route::get('/desk', [ReceptionController::class, 'desk'])->name('desk');
        Route::post('/walkin', [ReceptionController::class, 'storeWalkIn'])->name('walkin');
        Route::post('/checkin/{appointment}', [ReceptionController::class, 'checkIn'])->name('checkin');
        Route::post('/call-next', [ReceptionController::class, 'callNext'])->name('callNext');
        Route::post('/skip/{token}', [ReceptionController::class, 'skip'])->name('skip');
        Route::post('/recall/{token}', [ReceptionController::class, 'recall'])->name('recall');
        Route::post('/complete/{token}', [ReceptionController::class, 'complete'])->name('complete');
        Route::post('/transfer/{token}', [ReceptionController::class, 'transfer'])->name('transfer');
    });

    // Provider Consultation Console
    Route::prefix('provider')->name('provider.')->middleware(['role_or_permission:Service Provider|Super Admin|Admin'])->group(function () {
        Route::get('/queue', [ProviderConsoleController::class, 'index'])->name('queue');
        Route::post('/call-next', [ProviderConsoleController::class, 'callNext'])->name('callNext');
        Route::post('/complete/{token}', [ProviderConsoleController::class, 'complete'])->name('complete');
    });

    // Admin & Executive Reporting Portal
    Route::prefix('admin')->name('admin.')->middleware(['role_or_permission:Super Admin|Admin|Branch Manager'])->group(function () {
        Route::get('/dashboard', [AdminDashboardController::class, 'index'])->name('dashboard');
        Route::get('/reports', [ReportController::class, 'index'])->name('reports.index');
        Route::get('/reports/export', [ReportController::class, 'exportCsv'])->name('reports.export');
    });
});
