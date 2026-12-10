<?php

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

Route::get('/user', function (Request $request) {
    return $request->user();
})->middleware('auth:sanctum');

// Slot Generation API
Route::get('/v1/slots', [\App\Http\Controllers\Api\SlotApiController::class, 'getSlots'])->name('api.v1.slots');
