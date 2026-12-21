<?php

use App\Http\Controllers\Api\ChatController;
use App\Http\Controllers\Api\FinancialController;
use Illuminate\Support\Facades\Route;

Route::middleware('throttle:120,1')->group(function () {
    Route::get('/dashboard', [FinancialController::class, 'dashboard']);
    Route::get('/banks', [FinancialController::class, 'banks']);
    Route::get('/reports', [FinancialController::class, 'reports']);
    Route::get('/reports/{report}/pdf', [FinancialController::class, 'pdf']);
    Route::get('/metrics', [FinancialController::class, 'metrics']);
});

// The chatbot calls a paid/limited AI API, so it gets a tighter limit.
Route::post('/chat', ChatController::class)->middleware('throttle:15,1');
