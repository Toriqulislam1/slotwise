<?php

use App\Http\Controllers\Auth\AuthController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Web Routes
|--------------------------------------------------------------------------
*/

// Public landing redirect
Route::get('/', function () {
    return redirect()->route('login');
});

// Authentication Routes
Route::middleware('guest')->group(function () {
    Route::get('/login', [AuthController::class, 'showLoginForm'])->name('login');
    Route::post('/login', [AuthController::class, 'login']);
    Route::get('/register', [AuthController::class, 'showRegisterForm'])->name('register');
    Route::post('/register', [AuthController::class, 'register']);
});

Route::middleware(['auth', 'active.user'])->group(function () {
    Route::post('/logout', [AuthController::class, 'logout'])->name('logout');

    // Super Admin / Admin / Branch Manager Routes
    Route::prefix('admin')->name('admin.')->middleware(['role_or_permission:Super Admin|Admin|Branch Manager|branches.view-assigned'])->group(function () {
        Route::get('/dashboard', function () {
            return view('admin.dashboard');
        })->name('dashboard');
    });

    // Receptionist Console
    Route::prefix('reception')->name('reception.')->middleware(['role_or_permission:Receptionist|Super Admin|Admin'])->group(function () {
        Route::get('/desk', function () {
            return view('reception.desk');
        })->name('desk');
    });

    // Provider Roster & Queue Console
    Route::prefix('provider')->name('provider.')->middleware(['role_or_permission:Service Provider|Super Admin'])->group(function () {
        Route::get('/queue', function () {
            return view('provider.queue');
        })->name('queue');
    });

    // Customer Portal
    Route::prefix('customer')->name('customer.')->middleware(['role_or_permission:Customer|Super Admin'])->group(function () {
        Route::get('/appointments', function () {
            return view('customer.appointments');
        })->name('appointments');
    });
});
