<?php

use App\Http\Controllers\Auth\LoginController;
use App\Http\Controllers\Inventory\DashboardController;
use App\Http\Controllers\Master\BomController;
use App\Http\Controllers\Master\DepartmentController;
use App\Http\Controllers\Master\EmployeeController;
use App\Http\Controllers\Master\ItemCategoryController;
use App\Http\Controllers\Master\ItemController;
use App\Http\Controllers\Master\QcParameterController;
use App\Http\Controllers\Master\RoleAccessController;
use App\Http\Controllers\Master\UnitController;
use App\Http\Controllers\Master\WorkCenterController;
use App\Http\Controllers\Master\CurrencyController;
use Illuminate\Support\Facades\Route;

// Guest / Login
Route::middleware('guest')->group(function () {
    Route::get('/login', [LoginController::class, 'show'])->name('login');
    Route::post('/login', [LoginController::class, 'store'])->name('login.store');
});

Route::middleware(['auth', 'no.back.cache'])->group(function () {
    Route::post('/logout', [LoginController::class, 'destroy'])->name('logout');

    Route::get('/', fn () => redirect()->route('inventory.dashboard'));

    Route::prefix('inventory')->name('inventory.')->group(function () {
        Route::get('/dashboard', [DashboardController::class, 'index'])->name('dashboard');
    });

    Route::prefix('master')->name('master.')->group(function () {
        Route::prefix('departments')->name('departments.')->middleware('permission:menu.departments.view')->group(function () {
            Route::get('/', [DepartmentController::class, 'index'])->name('index');
            Route::post('/', [DepartmentController::class, 'storeDepartment'])->name('store');
            Route::put('/{department}', [DepartmentController::class, 'updateDepartment'])->name('update');
            Route::delete('/{department}', [DepartmentController::class, 'destroyDepartment'])->name('destroy');
            Route::post('/levels', [DepartmentController::class, 'storeJobLevel'])->name('levels.store');
            Route::put('/levels/{jobLevel}', [DepartmentController::class, 'updateJobLevel'])->name('levels.update');
            Route::delete('/levels/{jobLevel}', [DepartmentController::class, 'destroyJobLevel'])->name('levels.destroy');
            Route::post('/levels/{level}/employees/sync', [DepartmentController::class, 'syncLevelEmployees'])->name('levels.employees.sync');
        });

        Route::prefix('roles')->name('roles.')->middleware('permission:menu.roles.view')->group(function () {
            Route::get('/', [RoleAccessController::class, 'index'])->name('index');
            Route::post('/', [RoleAccessController::class, 'store'])->name('store');
            Route::put('/{role}', [RoleAccessController::class, 'update'])->name('update');
            Route::delete('/{role}', [RoleAccessController::class, 'destroy'])->name('destroy');
            Route::post('/{role}/permissions/sync', [RoleAccessController::class, 'syncPermissions'])->name('permissions.sync');
            Route::post('/{role}/levels/sync', [RoleAccessController::class, 'syncJobLevels'])->name('levels.sync');
        });

        Route::middleware('permission:menu.employees.view')->group(function () {
            Route::resource('employees', EmployeeController::class)->except(['create', 'show', 'edit']);
            Route::post('employees/{employee}/reset-password', [EmployeeController::class, 'resetPassword'])->name('employees.reset-password');
        });

        // Master Item, BOM & Produksi
        Route::middleware('permission:menu.master.view|menu.ppic.view')->group(function () {
            Route::resource('units', UnitController::class)->except(['create', 'show', 'edit']);
            Route::resource('item-categories', ItemCategoryController::class)->except(['create', 'show', 'edit'])->parameters(['item-categories' => 'itemCategory']);
            Route::resource('items', ItemController::class)->except(['create', 'show', 'edit']);
            Route::resource('boms', BomController::class)->only(['index', 'store', 'destroy']);
            Route::resource('work-centers', WorkCenterController::class)->except(['create', 'show', 'edit'])->parameters(['work-centers' => 'workCenter']);
            Route::resource('qc-parameters', QcParameterController::class)->except(['create', 'show', 'edit'])->parameters(['qc-parameters' => 'qcParameter']);
            Route::resource('currencies', CurrencyController::class)->except(['create', 'show', 'edit']);
        });
    });
});