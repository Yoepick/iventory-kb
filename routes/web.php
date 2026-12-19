<?php

use App\Http\Controllers\Inventory\DashboardController;
use Illuminate\Support\Facades\Route;

Route::get('/', fn () => redirect()->route('inventory.dashboard'));

Route::prefix('inventory')->name('inventory.')->group(function () {
    Route::get('/dashboard', [DashboardController::class, 'index'])->name('dashboard');
});