<?php

use App\Http\Controllers\AlertCenterController;
use App\Http\Controllers\AlertController;
use App\Http\Controllers\Auth\LoginController;
use App\Http\Controllers\Inventory\DashboardController;
use App\Http\Controllers\Marketing\SalesOrderController;
use App\Http\Controllers\Marketing\SalesOrderRevisionController;
use App\Http\Controllers\Marketing\ShipmentTrackingController;
use App\Http\Controllers\Master\AlertRoutingController;
use App\Http\Controllers\Master\BomController;
use App\Http\Controllers\Master\CurrencyController;
use App\Http\Controllers\Master\CustomerController;
use App\Http\Controllers\Master\DepartmentController;
use App\Http\Controllers\Master\EmployeeController;
use App\Http\Controllers\Master\ItemCategoryController;
use App\Http\Controllers\Master\ItemController;
use App\Http\Controllers\Master\QcParameterController;
use App\Http\Controllers\Master\RoleAccessController;
use App\Http\Controllers\Master\SupplierController;
use App\Http\Controllers\Master\UnitController;
use App\Http\Controllers\Master\WarehouseController;
use App\Http\Controllers\Master\WorkCenterController;
use App\Http\Controllers\Ppic\StockCheckController;
use App\Http\Controllers\Ppic\WorkOrderController;
use App\Http\Controllers\Production\LineWipController;
use App\Http\Controllers\Purchasing\PurchasingPrController;
use App\Http\Controllers\purchasing\PurchaseRequisitionController;
use App\Http\Controllers\Qc\QcInspectionController;
use App\Http\Controllers\Warehouse\FgPutawayController;
use App\Http\Controllers\Warehouse\MaterialIssueController;
use App\Http\Controllers\Warehouse\PackingController;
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
            Route::get('/', [CustomerController::class, 'index'])->name('index');
            Route::post('/', [CustomerController::class, 'store'])->name('store');
            Route::get('/{customer}', [CustomerController::class, 'show'])->name('show');
            Route::put('/{customer}', [CustomerController::class, 'update'])->name('update');
            Route::patch('/{customer}/toggle-status', [CustomerController::class, 'toggleStatus'])->name('toggle-status');
            Route::delete('/{customer}', [CustomerController::class, 'destroy'])->name('destroy');
        });

        Route::prefix('suppliers')->name('suppliers.')->group(function () {
            Route::get('/', [SupplierController::class, 'index'])->name('index');
            Route::get('/export/csv', [SupplierController::class, 'exportCsv'])->name('export.csv');
            Route::post('/', [SupplierController::class, 'store'])->name('store');
            Route::post('/bulk', [SupplierController::class, 'bulkAction'])->name('bulk');
            Route::get('/{supplier}', [SupplierController::class, 'show'])->name('show');
            Route::put('/{supplier}', [SupplierController::class, 'update'])->name('update');
            Route::patch('/{supplier}/toggle-status', [SupplierController::class, 'toggleStatus'])->name('toggle-status');
            Route::post('/{supplier}/clone', [SupplierController::class, 'cloneSupplier'])->name('clone');
            Route::delete('/{supplier}', [SupplierController::class, 'destroy'])->name('destroy');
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
        Route::prefix('roles')->name('roles.')->middleware('permission:menu.roles.view')->group(function () {
            Route::get('/', [RoleAccessController::class, 'index'])->name('index');
            Route::post('/', [RoleAccessController::class, 'store'])->name('store');
            Route::put('/{role}', [RoleAccessController::class, 'update'])->name('update');
            Route::delete('/{role}', [RoleAccessController::class, 'destroy'])->name('destroy');
            Route::post('/{role}/permissions/sync', [RoleAccessController::class, 'syncPermissions'])->name('permissions.sync');
            Route::post('/{role}/levels/sync', [RoleAccessController::class, 'syncJobLevels'])->name('levels.sync');
            Route::post('/{role}/warehouses', [RoleAccessController::class, 'syncWarehouses'])->name('warehouses.sync');
            Route::post('/{role}/work-centers/sync', [RoleAccessController::class, 'syncWorkCenters'])->name('work-centers.sync');
            Route::post('/{role}/item-categories/sync', [RoleAccessController::class, 'syncItemCategories'])->name('item-categories.sync');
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
            ->except(['create', 'show', 'edit'])
            ->parameters(['qc-parameters' => 'qcParameter'])
            ->middleware('permission:menu.qc_parameters.view|menu.master.view|menu.qc.view');

        Route::resource('currencies', CurrencyController::class)
            ->except(['create', 'show', 'edit'])
            ->middleware('permission:menu.currencies.view|menu.master.view|menu.ppic.view');

        Route::resource('warehouses', WarehouseController::class)->except(['create', 'edit', 'show']);
    });

    Route::prefix('marketing')->name('marketing.')->group(function () {
        Route::prefix('sales-orders')->name('sales-orders.')->group(function () {
            Route::get('/', [SalesOrderController::class, 'index'])->name('index');
            Route::post('/', [SalesOrderController::class, 'store'])->name('store');
            Route::put('/{salesOrder}', [SalesOrderController::class, 'update'])->name('update');
            Route::post('/{salesOrder}/submit', [SalesOrderController::class, 'submit'])->name('submit');
            Route::post('/{salesOrder}/approve', [SalesOrderController::class, 'approve'])->name('approve');
            Route::post('/{salesOrder}/reject', [SalesOrderController::class, 'reject'])->name('reject');
            Route::post('/{salesOrder}/revise', [SalesOrderController::class, 'revise'])->name('revise');
            Route::post('/{salesOrder}/cancel', [SalesOrderController::class, 'cancel'])->name('cancel');
            Route::delete('/{salesOrder}', [SalesOrderController::class, 'destroy'])->name('destroy');
            Route::get('/{salesOrder}/pdf', [SalesOrderController::class, 'pdf'])->name('pdf');
        });

        Route::prefix('sales-orders/{salesOrder}/revision')->name('sales-orders.revision.')->group(function () {
            Route::post('submit', [SalesOrderRevisionController::class, 'submit'])->name('submit');
            Route::post('approve', [SalesOrderRevisionController::class, 'approve'])->name('approve');
            Route::post('reject', [SalesOrderRevisionController::class, 'reject'])->name('reject');
        });

        Route::prefix('shipment-tracking')->name('shipment-tracking.')->group(function () {
            Route::get('/', [ShipmentTrackingController::class, 'index'])->name('index');
            Route::get('/{salesOrder}/detail', [ShipmentTrackingController::class, 'detail'])->name('detail');
        });
    });

    Route::prefix('alerts')->name('alerts.')->group(function () {
        Route::get('/', [AlertCenterController::class, 'index'])->name('index');
        Route::get('/feed', [AlertController::class, 'feed'])->name('feed');
        Route::post('/{alert}/read', [AlertController::class, 'markRead'])->name('read');
        Route::post('/read-all', [AlertController::class, 'markAllRead'])->name('read-all');
    });

    Route::prefix('warehouse')->name('warehouse.')->group(function () {
        Route::get('stocks', [WarehouseStockController::class, 'index'])->name('stocks.index');
        Route::post('stocks/adjust', [WarehouseStockController::class, 'adjust'])->name('stocks.adjust');

        Route::prefix('material-issue')->name('material-issue.')->group(function () {
            Route::get('/', [MaterialIssueController::class, 'index'])->name('index');
            Route::post('/{workOrderId}/issue', [MaterialIssueController::class, 'store'])->name('store');
            Route::post('/requests/{requestId}/approve', [MaterialIssueController::class, 'approve'])->name('approve');
            Route::post('/requests/{requestId}/reject', [MaterialIssueController::class, 'reject'])->name('reject');
            Route::get('/{workOrderId}/pdf', [MaterialIssueController::class, 'printPdf'])->name('pdf');
        });

        Route::prefix('fg-putaway')->name('fg-putaway.')->group(function () {
            Route::get('/', [FgPutawayController::class, 'index'])->name('index');
            Route::get('/feed', [FgPutawayController::class, 'feed'])->name('feed');
            Route::post('/{inspection}', [FgPutawayController::class, 'store'])->name('store');
            Route::get('/{putaway}/pdf', [FgPutawayController::class, 'pdf'])->name('pdf');
        });
    });

    Route::prefix('ppic')->name('ppic.')->group(function () {
        Route::get('stock-check', [StockCheckController::class, 'index'])->name('stock-check.index');
        Route::post('stock-check/{salesOrder}/handoff', [StockCheckController::class, 'handoff'])->name('stock-check.handoff');
        Route::post('stock-check/{salesOrder}/reserve', [StockCheckController::class, 'reserve'])->name('stock-check.reserve');
        Route::post('stock-check/{salesOrder}/notes', [StockCheckController::class, 'updateNotes'])->name('stock-check.notes');
        Route::post('stock-check/{salesOrder}/revision', [StockCheckController::class, 'revision'])->name('stock-check.revision');
        Route::get('/stock-check/preview-bom', [StockCheckController::class, 'previewBom'])->name('stock-check.preview-bom');

        Route::prefix('purchase-requisitions')->name('purchase-requisitions.')->group(function () {
            Route::get('/', [PurchaseRequisitionController::class, 'index'])->name('index');
            Route::post('/manual', [PurchaseRequisitionController::class, 'storeManual'])->name('manual');
            Route::post('/from-stock-check/{salesOrder}', [PurchaseRequisitionController::class, 'generateFromStockCheck'])->name('from-stock-check');
            Route::post('/{purchaseRequisition}/submit', [PurchaseRequisitionController::class, 'submit'])->name('submit');
            Route::post('/{purchaseRequisition}/approve', [PurchaseRequisitionController::class, 'approve'])->name('approve');
        });

        Route::prefix('work-orders')->name('work-orders.')->group(function () {
            Route::get('/', [WorkOrderController::class, 'index'])->name('index');
            Route::post('/schedule', [WorkOrderController::class, 'schedule'])->name('schedule');
            Route::post('/{workOrderId}/issue-material', [WorkOrderController::class, 'issueMaterial'])->name('issue-material');
            Route::post('/{workOrderId}/wip', [WorkOrderController::class, 'recordWip'])->name('wip');
        });
    });

    Route::prefix('production')->name('production.')->group(function () {
        Route::prefix('wip')->name('wip.')->group(function () {
            Route::get('/', [LineWipController::class, 'index'])->name('index');
            Route::get('/feed', [LineWipController::class, 'feed'])->name('feed');
            Route::post('/{workOrderId}/record', [LineWipController::class, 'store'])->name('store');
        });
    });

    Route::prefix('qc')->name('qc.')->group(function () {
        Route::get('/inspections', [QcInspectionController::class, 'index'])->name('inspections.index');
        Route::get('/inspections/feed', [QcInspectionController::class, 'feed'])->name('inspections.feed');
        Route::post('/inspections/{inspection}/inspect', [QcInspectionController::class, 'inspect'])->name('inspections.inspect');
        Route::get('/inspections/{inspection}/pdf', [QcInspectionController::class, 'pdf'])->name('inspections.pdf');
    });

    Route::prefix('master/alert-routing')->name('master.alert-routing.')->group(function () {
        Route::get('/', [AlertRoutingController::class, 'index'])->name('index');
        Route::post('/', [AlertRoutingController::class, 'store'])->name('store');
        Route::put('/{alertRouting}', [AlertRoutingController::class, 'update'])->name('update');
        Route::patch('/{alertRouting}/toggle', [AlertRoutingController::class, 'toggle'])->name('toggle');
        Route::delete('/{alertRouting}', [AlertRoutingController::class, 'destroy'])->name('destroy');
    });

    Route::prefix('warehouse/packing')->name('warehouse.packing.')->group(function () {
        Route::get('/', [PackingController::class, 'index'])->name('index');
        Route::get('/feed', [PackingController::class, 'feed'])->name('feed');
        Route::post('/from-putaway/{putaway}', [PackingController::class, 'store'])->name('store');
        Route::post('/{packing}/seal', [PackingController::class, 'seal'])->name('seal');
        Route::get('/{packing}/pdf', [PackingController::class, 'pdf'])->name('pdf');
    });

    Route::prefix('warehouse/delivery')->name('warehouse.delivery.')->group(function () {
        Route::get('/', [\App\Http\Controllers\Warehouse\DeliveryController::class, 'index'])->name('index');
        Route::get('/feed', [\App\Http\Controllers\Warehouse\DeliveryController::class, 'feed'])->name('feed');
        Route::post('/from-packing/{packing}', [\App\Http\Controllers\Warehouse\DeliveryController::class, 'store'])->name('store');
        Route::post('/{delivery}/ship', [\App\Http\Controllers\Warehouse\DeliveryController::class, 'ship'])->name('ship');
        Route::get('/{delivery}/pdf', [\App\Http\Controllers\Warehouse\DeliveryController::class, 'pdf'])->name('pdf');
    });

    Route::prefix('customs/outbound')->name('customs.outbound.')->group(function () {
        Route::get('/', [\App\Http\Controllers\Customs\BcOutboundController::class, 'index'])->name('index');
        Route::get('/feed', [\App\Http\Controllers\Customs\BcOutboundController::class, 'feed'])->name('feed');
        Route::post('/', [\App\Http\Controllers\Customs\BcOutboundController::class, 'store'])->name('store');
        Route::post('/{bcOutbound}/approve', [\App\Http\Controllers\Customs\BcOutboundController::class, 'approve'])->name('approve');
        Route::post('/{bcOutbound}/release', [\App\Http\Controllers\Customs\BcOutboundController::class, 'release'])->name('release');
        Route::get('/{bcOutbound}/pdf', [\App\Http\Controllers\Customs\BcOutboundController::class, 'pdf'])->name('pdf');
    });

   Route::prefix('purchasing/pr')->name('purchasing.pr.')->group(function () {
        Route::get('/', [PurchasingPrController::class, 'index'])->name('index');
        Route::post('/{purchaseRequisition}/review', [PurchasingPrController::class, 'startReview'])->name('review');
        Route::post('/{purchaseRequisition}/select-supplier', [PurchasingPrController::class, 'selectSupplier'])->name('select-supplier');
        Route::post('/{purchaseRequisition}/submit-manager', [PurchasingPrController::class, 'submitToManager'])->name('submit-manager');
        Route::post('/{purchaseRequisition}/approve', [PurchasingPrController::class, 'approve'])->name('approve');
        Route::post('/{purchaseRequisition}/reject', [PurchasingPrController::class, 'reject'])->name('reject');
        Route::get('/{purchaseRequisition}/pdf', [PurchasingPrController::class, 'downloadPdf'])->name('pdf');
    });

    Route::prefix('purchasing/purchase-requisitions')->name('purchasing.purchase-requisitions.')->group(function () {
        Route::get('/', [PurchaseRequisitionController::class, 'index'])->name('index');
        Route::post('/{purchaseRequisition}/approve', [PurchaseRequisitionController::class, 'approve'])->name('approve');
        Route::put('/{purchaseRequisition}', [PurchaseRequisitionController::class, 'update'])->name('update');
        Route::delete('/{purchaseRequisition}', [PurchaseRequisitionController::class, 'destroy'])->name('destroy');
        Route::post('/{purchaseRequisition}/submit', [PurchaseRequisitionController::class, 'submit'])->name('submit');
        Route::post('/manual', [PurchaseRequisitionController::class, 'storeManual'])->name('manual');
    });
});