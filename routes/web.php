<?php

use App\Http\Controllers\Auth\LoginController;
use App\Http\Controllers\Inventory\DashboardController;
use App\Http\Controllers\Marketing\SalesOrderController;
use App\Http\Controllers\Marketing\SalesOrderRevisionController;
use App\Http\Controllers\Master\BomController;
use App\Http\Controllers\Master\CurrencyController;
use App\Http\Controllers\Master\DepartmentController;
use App\Http\Controllers\Master\EmployeeController;
use App\Http\Controllers\Master\ItemCategoryController;
use App\Http\Controllers\Master\ItemController;
use App\Http\Controllers\Master\QcParameterController;
use App\Http\Controllers\Master\RoleAccessController;
use App\Http\Controllers\Master\UnitController;
use App\Http\Controllers\Master\WarehouseController;
use App\Http\Controllers\Master\WorkCenterController;
use App\Http\Controllers\Ppic\StockCheckController;
use App\Http\Controllers\Warehouse\WarehouseStockController;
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
         Route::prefix('customers')->name('customers.')->group(function () {
            Route::get('/', [\App\Http\Controllers\Master\CustomerController::class, 'index'])->name('index');
            Route::post('/', [\App\Http\Controllers\Master\CustomerController::class, 'store'])->name('store');
            Route::get('/{customer}', [\App\Http\Controllers\Master\CustomerController::class, 'show'])->name('show');
            Route::put('/{customer}', [\App\Http\Controllers\Master\CustomerController::class, 'update'])->name('update');
            Route::patch('/{customer}/toggle-status', [\App\Http\Controllers\Master\CustomerController::class, 'toggleStatus'])->name('toggle-status');
            Route::delete('/{customer}', [\App\Http\Controllers\Master\CustomerController::class, 'destroy'])->name('destroy');
        });

        Route::prefix('suppliers')->name('suppliers.')->group(function () {
            Route::get('/', [\App\Http\Controllers\Master\SupplierController::class, 'index'])->name('index');
            Route::get('/export/csv', [\App\Http\Controllers\Master\SupplierController::class, 'exportCsv'])->name('export.csv');
            Route::post('/', [\App\Http\Controllers\Master\SupplierController::class, 'store'])->name('store');
            Route::post('/bulk', [\App\Http\Controllers\Master\SupplierController::class, 'bulkAction'])->name('bulk');
            Route::get('/{supplier}', [\App\Http\Controllers\Master\SupplierController::class, 'show'])->name('show');
            Route::put('/{supplier}', [\App\Http\Controllers\Master\SupplierController::class, 'update'])->name('update');
            Route::patch('/{supplier}/toggle-status', [\App\Http\Controllers\Master\SupplierController::class, 'toggleStatus'])->name('toggle-status');
            Route::post('/{supplier}/clone', [\App\Http\Controllers\Master\SupplierController::class, 'cloneSupplier'])->name('clone');
            Route::delete('/{supplier}', [\App\Http\Controllers\Master\SupplierController::class, 'destroy'])->name('destroy');
        });
        // Departemen & Level Jabatan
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

        // Hak Akses Role
        // Hak Akses Role
        Route::prefix('roles')->name('roles.')->middleware('permission:menu.roles.view')->group(function () {
            Route::get('/', [RoleAccessController::class, 'index'])->name('index');
            Route::post('/', [RoleAccessController::class, 'store'])->name('store');
            Route::put('/{role}', [RoleAccessController::class, 'update'])->name('update');
            Route::delete('/{role}', [RoleAccessController::class, 'destroy'])->name('destroy');
            Route::post('/{role}/permissions/sync', [RoleAccessController::class, 'syncPermissions'])->name('permissions.sync');
            Route::post('/{role}/levels/sync', [RoleAccessController::class, 'syncJobLevels'])->name('levels.sync');
            Route::post('/{role}/warehouses', [RoleAccessController::class, 'syncWarehouses'])->name('warehouses.sync');
        });

        // Karyawan
        Route::middleware('permission:menu.employees.view')->group(function () {
            Route::resource('employees', EmployeeController::class)->except(['create', 'show', 'edit']);
            Route::post('employees/{employee}/reset-password', [EmployeeController::class, 'resetPassword'])->name('employees.reset-password');
        });

        // Master Item, BOM & Produksi
        Route::resource('units', UnitController::class)
            ->except(['create', 'show', 'edit'])
            ->middleware('permission:menu.units.view|menu.master.view|menu.ppic.view');

        Route::resource('item-categories', ItemCategoryController::class)
            ->except(['create', 'show', 'edit'])
            ->parameters(['item-categories' => 'itemCategory'])
            ->middleware('permission:menu.item_categories.view|menu.master.view|menu.ppic.view');

        Route::resource('items', ItemController::class)
            ->except(['create', 'show', 'edit'])
            ->middleware('permission:menu.items.view|menu.master.view|menu.ppic.view');

        Route::resource('boms', BomController::class)
            ->only(['index', 'store', 'destroy'])
            ->middleware('permission:menu.boms.view|menu.master.view|menu.ppic.view');

        Route::resource('work-centers', WorkCenterController::class)
            ->except(['create', 'show', 'edit'])
            ->parameters(['work-centers' => 'workCenter'])
            ->middleware('permission:menu.work_centers.view|menu.master.view|menu.ppic.view');

        Route::resource('qc-parameters', QcParameterController::class)
            ->except(['create', 'show', 'edit'])->parameters(['qc-parameters' => 'qcParameter'])->middleware('permission:menu.qc_parameters.view|menu.master.view|menu.qc.view');

        Route::resource('currencies', CurrencyController::class)->except(['create', 'show', 'edit'])->middleware('permission:menu.currencies.view|menu.master.view|menu.ppic.view');
    });

   Route::middleware(['auth'])->prefix('marketing')->name('marketing.')->group(function () {
        Route::prefix('sales-orders')->name('sales-orders.')->group(function () {
            Route::get('/', [\App\Http\Controllers\Marketing\SalesOrderController::class, 'index'])->name('index');
            Route::post('/', [\App\Http\Controllers\Marketing\SalesOrderController::class, 'store'])->name('store');
            Route::put('/{salesOrder}', [\App\Http\Controllers\Marketing\SalesOrderController::class, 'update'])->name('update');
            Route::post('/{salesOrder}/submit', [\App\Http\Controllers\Marketing\SalesOrderController::class, 'submit'])->name('submit');
            Route::post('/{salesOrder}/approve', [\App\Http\Controllers\Marketing\SalesOrderController::class, 'approve'])->name('approve');
            Route::post('/{salesOrder}/reject', [\App\Http\Controllers\Marketing\SalesOrderController::class, 'reject'])->name('reject');
            Route::post('/{salesOrder}/revise', [\App\Http\Controllers\Marketing\SalesOrderController::class, 'revise'])->name('revise');
            Route::post('/{salesOrder}/cancel', [\App\Http\Controllers\Marketing\SalesOrderController::class, 'cancel'])->name('cancel');
            Route::delete('/{salesOrder}', [\App\Http\Controllers\Marketing\SalesOrderController::class, 'destroy'])->name('destroy');
            Route::get('/{salesOrder}/pdf', [SalesOrderController::class, 'pdf'])->name('pdf');
        });
    });

    Route::middleware(['auth'])->prefix('alerts')->name('alerts.')->group(function () {
        Route::get('/feed', [\App\Http\Controllers\AlertController::class, 'feed'])->name('feed');
        Route::post('/{alert}/read', [\App\Http\Controllers\AlertController::class, 'markRead'])->name('read');
        Route::post('/read-all', [\App\Http\Controllers\AlertController::class, 'markAllRead'])->name('read-all');
    });

    Route::prefix('master')->name('master.')->group(function () {
    // ... route master lainnya
        Route::resource('warehouses', WarehouseController::class)->except(['create', 'edit', 'show']);
    });

        Route::prefix('warehouse')->name('warehouse.')->group(function () {
        Route::get('stocks', [WarehouseStockController::class, 'index'])->name('stocks.index');
        Route::post('stocks/adjust', [WarehouseStockController::class, 'adjust'])->name('stocks.adjust');
    });
        Route::prefix('ppic')->name('ppic.')->group(function () {
            Route::get('stock-check', [StockCheckController::class, 'index'])->name('stock-check.index');
            Route::post('stock-check/{salesOrder}/handoff', [StockCheckController::class, 'handoff'])->name('stock-check.handoff');
            Route::post('stock-check/{salesOrder}/reserve', [StockCheckController::class, 'reserve'])->name('stock-check.reserve');
            Route::post('stock-check/{salesOrder}/notes', [StockCheckController::class, 'updateNotes'])->name('stock-check.notes');
            Route::post('stock-check/{salesOrder}/revision', [StockCheckController::class, 'revision'])->name('stock-check.revision');
        });

        Route::prefix('marketing/sales-orders/{salesOrder}/revision')->name('marketing.sales-orders.revision.')
        ->group(function () {
            Route::post('submit', [SalesOrderRevisionController::class, 'submit'])->name('submit');
            Route::post('approve', [SalesOrderRevisionController::class, 'approve'])->name('approve');
            Route::post('reject', [SalesOrderRevisionController::class, 'reject'])->name('reject');
        });

        Route::middleware(['auth'])->prefix('ppic/work-orders')->name('ppic.work-orders.')->group(function () {
            Route::get('/', [\App\Http\Controllers\Ppic\WorkOrderController::class, 'index'])->name('index');
            Route::post('/schedule', [\App\Http\Controllers\Ppic\WorkOrderController::class, 'schedule'])->name('schedule');
            Route::post('/{workOrderId}/issue-material', [\App\Http\Controllers\Ppic\WorkOrderController::class, 'issueMaterial'])->name('issue-material');
            Route::post('/{workOrderId}/wip', [\App\Http\Controllers\Ppic\WorkOrderController::class, 'recordWip'])->name('wip');
        });

        Route::middleware(['auth'])->prefix('alerts')->name('alerts.')->group(function () {
            Route::get('/', [\App\Http\Controllers\AlertCenterController::class, 'index'])->name('index');
            Route::post('/{id}/read', [\App\Http\Controllers\AlertCenterController::class, 'markRead'])->name('read');
            Route::post('/read-all', [\App\Http\Controllers\AlertCenterController::class, 'markAllRead'])->name('read-all');
        });

        Route::middleware(['auth'])->prefix('warehouse/material-issue')->name('warehouse.material-issue.')->group(function () {
            Route::get('/', [\App\Http\Controllers\Warehouse\MaterialIssueController::class, 'index'])->name('index');
            Route::post('/{workOrderId}/issue', [\App\Http\Controllers\Warehouse\MaterialIssueController::class, 'store'])->name('store');
            Route::post('/requests/{requestId}/approve', [\App\Http\Controllers\Warehouse\MaterialIssueController::class, 'approve'])->name('approve');
            Route::post('/requests/{requestId}/reject', [\App\Http\Controllers\Warehouse\MaterialIssueController::class, 'reject'])->name('reject');
            Route::get('/{workOrderId}/pdf', [\App\Http\Controllers\Warehouse\MaterialIssueController::class, 'printPdf'])->name('pdf');
            });

        Route::prefix('production')->name('production.')->group(function () {
    Route::prefix('wip')->name('wip.')->group(function () {
        Route::get('/', [\App\Http\Controllers\Production\LineWipController::class, 'index'])
            ->name('index');
        Route::get('/feed', [\App\Http\Controllers\Production\LineWipController::class, 'feed'])
            ->name('feed');
        Route::post('/{workOrderId}/record', [\App\Http\Controllers\Production\LineWipController::class, 'store'])
            ->name('store');
    });
});
});