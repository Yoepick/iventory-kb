<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" class="h-full bg-slate-50">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>@yield('title', 'IT Inventory') — {{ config('app.name', 'Kawasan Berikat ERP') }}</title>

    @php
        $hasViteManifest = file_exists(public_path('build/manifest.json')) || file_exists(public_path('hot'));
        $unreadUrl = \Illuminate\Support\Facades\Route::has('alerts.feed')
            ? route('alerts.feed', [], false)
            : (\Illuminate\Support\Facades\Route::has('notifications.unread')
                ? route('notifications.unread', [], false)
                : '');
        $markReadBaseUrl = \Illuminate\Support\Facades\Route::has('alerts.read')
            ? url('/alerts')
            : (\Illuminate\Support\Facades\Route::has('notifications.read')
                ? url('/notifications')
                : '');
        $markAllReadUrl = \Illuminate\Support\Facades\Route::has('alerts.read-all')
            ? route('alerts.read-all', [], false)
            : (\Illuminate\Support\Facades\Route::has('notifications.read-all')
                ? route('notifications.read-all', [], false)
                : '');
        $lineWipFeedUrl = \Illuminate\Support\Facades\Route::has('production.wip.feed')
            ? route('production.wip.feed', [], false)
            : '';
        $qcFeedUrl = \Illuminate\Support\Facades\Route::has('qc.inspections.feed')
            ? route('qc.inspections.feed', [], false)
            : '';
        $fgPutawayFeedUrl = \Illuminate\Support\Facades\Route::has('warehouse.fg-putaway.feed')
            ? route('warehouse.fg-putaway.feed', [], false)
            : '';
        $packingFeedUrl = \Illuminate\Support\Facades\Route::has('warehouse.packing.feed')
            ? route('warehouse.packing.feed', [], false)
            : '';
        $deliveryFeedUrl = \Illuminate\Support\Facades\Route::has('warehouse.delivery.feed')
            ? route('warehouse.delivery.feed', [], false)
            : '';
        $bcOutboundFeedUrl = \Illuminate\Support\Facades\Route::has('customs.outbound.feed')
            ? route('customs.outbound.feed', [], false)
            : '';
        $logoutUrl = \Illuminate\Support\Facades\Route::has('logout')
            ? route('logout')
            : '#';
        $loginUrl = \Illuminate\Support\Facades\Route::has('login')
            ? route('login')
            : '#';
        $globalSearchUrl = \Illuminate\Support\Facades\Route::has('marketing.sales-orders.index')
            ? route('marketing.sales-orders.index')
            : '#';
    @endphp

    @if ($hasViteManifest)
        @vite(['resources/css/app.css', 'resources/js/app.js'])
    @else
        <script src="https://cdn.tailwindcss.com"></script>
        <script defer src="https://cdn.jsdelivr.net/npm/@alpinejs/collapse@3.x.x/dist/cdn.min.js"></script>
        <script defer src="https://cdn.jsdelivr.net/npm/alpinejs@3.x.x/dist/cdn.min.js"></script>
    @endif

    <style>
        [x-cloak] { display: none !important; }
        .inv-modal-backdrop {
            position: fixed;
            inset: 0;
            width: 100vw;
            height: 100dvh;
            z-index: 9999;
            background-color: rgba(2, 6, 23, 0.62);
            backdrop-filter: blur(10px);
            -webkit-backdrop-filter: blur(10px);
        }
        .inv-nav-scroll::-webkit-scrollbar {
            width: 6px;
        }
        .inv-nav-scroll::-webkit-scrollbar-track {
            background: transparent;
        }
        .inv-nav-scroll::-webkit-scrollbar-thumb {
            background: rgba(148, 163, 184, 0.25);
            border-radius: 9999px;
        }
        .inv-nav-scroll::-webkit-scrollbar-thumb:hover {
            background: rgba(148, 163, 184, 0.45);
        }
    </style>
    @stack('styles')
</head>
<body
    class="h-dvh overflow-hidden text-slate-800 antialiased selection:bg-indigo-600 selection:text-white"
    x-data="inventoryShell({
        unreadUrl: @js($unreadUrl),
        markReadBaseUrl: @js($markReadBaseUrl),
        markAllReadUrl: @js($markAllReadUrl),
        lineWipFeedUrl: @js($lineWipFeedUrl),
        qcFeedUrl: @js($qcFeedUrl),
        fgPutawayFeedUrl: @js($fgPutawayFeedUrl),
        packingFeedUrl: @js($packingFeedUrl),
        deliveryFeedUrl: @js($deliveryFeedUrl),
        bcOutboundFeedUrl: @js($bcOutboundFeedUrl),
        initialUnread: {{ (int) ($unreadNotificationsCount ?? 0) }},
        initialItems: @js($headerNotifications ?? []),
        initialApprovalCount: {{ (int) ($pendingApprovalCount ?? (($pendingSoCount ?? 0) + ($pendingPrCount ?? 0))) }},
        initialActiveWoCount: {{ (int) ($activeWoCount ?? 0) }},
        initialPendingQcCount: {{ (int) ($pendingQcCount ?? 0) }},
        initialFgPutawayCount: {{ (int) ($pendingFgPutawayCount ?? 0) }},
        initialPackingCount: {{ (int) ($pendingPackingCount ?? 0) }},
        initialDeliveryCount: {{ (int) ($pendingDeliveryCount ?? 0) }},
        initialBcOutboundCount: {{ (int) ($pendingBcOutboundCount ?? 0) }},
        flashToast: @js(session('toast')),
        pollIntervalMs: 5000,
    })"
    x-init="init()"
>
    @php
        $pendingSoCount = $pendingSoCount ?? 0;
        $pendingWarehouseIssueCount = $pendingWarehouseIssueCount ?? 0;
        $activeTransferCount = $activeTransferCount ?? 0;
        $activeWoCount = $activeWoCount ?? 0;
        $dashboardUrl = \Illuminate\Support\Facades\Route::has('inventory.dashboard')
            ? route('inventory.dashboard')
            : '#';
        $isDashboardActive = \Illuminate\Support\Facades\Route::has('inventory.dashboard')
            && request()->routeIs('inventory.dashboard');

        $authUser = auth()->user();
        $authEmployee = $authUser instanceof \App\Models\Employee
            ? $authUser
            : ($authUser?->employee ?? $authUser);

        if ($authEmployee && method_exists($authEmployee, 'loadMissing')) {
            $authEmployee->loadMissing('department', 'jobLevel.roles.permissions');
        }

        $hasAuthUser = auth()->check();
        $isSuperAdminUser = (bool) (
            ($authEmployee && method_exists($authEmployee, 'hasRole') && (
                $authEmployee->hasRole('SUPER_ADMIN')
                || $authEmployee->hasRole('super_admin')
                || $authEmployee->hasRole('ROOT')
            ))
            || ($authUser && method_exists($authUser, 'hasRole') && (
                $authUser->hasRole('SUPER_ADMIN')
                || $authUser->hasRole('super_admin')
                || $authUser->hasRole('ROOT')
            ))
        );

        $moduleAliases = [
            'customer'              => 'customers',
            'customers'             => 'customer',
            'supplier'              => 'suppliers',
            'suppliers'             => 'supplier',
            'sales_order'           => 'sales_orders',
            'sales_orders'          => 'sales_order',
            'shipment_tracking'     => 'shipment_trackings',
            'shipment_trackings'    => 'shipment_tracking',
            'currency'              => 'currencies',
            'currencies'            => 'currency',
            'department'            => 'departments',
            'departments'           => 'department',
            'employee'              => 'employees',
            'employees'             => 'employee',
            'role'                  => 'roles',
            'roles'                 => 'role',
            'item'                  => 'items',
            'items'                 => 'item',
            'unit'                  => 'units',
            'units'                 => 'unit',
            'bom'                   => 'boms',
            'boms'                  => 'bom',
            'work_center'           => 'work_centers',
            'work_centers'          => 'work_center',
            'qc_parameter'          => 'qc_parameters',
            'qc_parameters'         => 'qc_parameter',
            'qc'                    => 'qc',
            'warehouse'             => 'warehouses',
            'warehouses'            => 'warehouse',
            'warehouse_stock'       => 'warehouse_stocks',
            'warehouse_stocks'      => 'warehouse_stock',
            'fg_putaway'            => 'fg_putaway',
            'packing'               => 'packing',
            'delivery'              => 'delivery',
            'bc_outbound'           => 'bc_outbound_documents',
            'bc_outbound_documents' => 'bc_outbound',
            'production_wip'        => 'production_wip',
            'alert_routing'         => 'alert_routing',
            'purchase_requisition'  => 'purchase_requisitions',
            'purchase_requisitions' => 'purchase_requisition',
        ];

        $rolePermCodes = collect($authEmployee?->jobLevel?->roles ?? [])
            ->flatMap(fn ($r) => $r->permissions ?? collect())
            ->map(fn ($p) => strtolower((string) ($p->code ?? '')))
            ->filter();

        $permCache = [];
        $canPerm = function (string $code) use ($authEmployee, $isSuperAdminUser, $moduleAliases, $rolePermCodes, &$permCache): bool {
            if (array_key_exists($code, $permCache)) {
                return $permCache[$code];
            }
            if (! $authEmployee) {
                return $permCache[$code] = false;
            }
            if ($isSuperAdminUser) {
                return $permCache[$code] = true;
            }

            $candidates = [$code];
            if (str_contains($code, '.')) {
                [$prefix, $rest] = explode('.', $code, 2);
                if ($prefix === 'menu' && str_contains($rest, '.')) {
                    [$mod, $act] = explode('.', $rest, 2);
                    if (isset($moduleAliases[$mod])) {
                        $candidates[] = "menu.{$moduleAliases[$mod]}.{$act}";
                    }
                    $candidates[] = "{$mod}.{$act}";
                    $candidates[] = "{$mod}.all";
                    if (isset($moduleAliases[$mod])) {
                        $candidates[] = "{$moduleAliases[$mod]}.all";
                    }
                } else {
                    if (isset($moduleAliases[$prefix])) {
                        $candidates[] = "{$moduleAliases[$prefix]}.{$rest}";
                        $candidates[] = "{$moduleAliases[$prefix]}.all";
                    }
                    $candidates[] = "{$prefix}.all";
                }
            }

            $candidates = array_unique($candidates);

            if (method_exists($authEmployee, 'hasPermission')) {
                foreach ($candidates as $candidate) {
                    if ($authEmployee->hasPermission($candidate)) {
                        return $permCache[$code] = true;
                    }
                }
            }

            return $permCache[$code] = $rolePermCodes->intersect(array_map('strtolower', $candidates))->isNotEmpty();
        };

        $canMenuDashboard      = $canPerm('menu.dashboard.view') || $canPerm('dashboard.view');
        $canMenuSo             = $canPerm('menu.sales_order.view') || $canPerm('sales_order.view');
        $canMenuShipmentTrack  = $canPerm('menu.shipment_tracking.view') || $canPerm('shipment_tracking.view');
        $canMenuPr             = $canPerm('menu.pr.view') || $canPerm('pr.view') || $canPerm('purchase_requisitions.create');
        $canMenuPo             = $canPerm('menu.po.view') || $canPerm('po.view');
        $canMenuPurchasing     = $canPerm('menu.purchasing.view') || $canPerm('purchase_requisitions.view') || $canPerm('purchase_requisitions.approve');
        $canMenuPpic           = $canPerm('menu.ppic.view') || $canPerm('ppic.view');
        $canMenuPpicCheck      = $canMenuPpic || $canPerm('ppic.stock_check.view');
        $canMenuWorkOrders     = $canMenuPpic
            || $canPerm('ppic.work_orders.view')
            || $canPerm('ppic.work_orders.manage')
            || $canPerm('ppic.stock_check.run');
        $canMenuLineWip        = $canPerm('menu.production_wip.view')
            || $canPerm('production.wip.view')
            || $canPerm('production.wip.record');
        $canMenuQc             = $canPerm('menu.qc.view') || $canPerm('qc.view') || $canPerm('qc.inspect');
        $canMenuWarehouseStock = $canPerm('menu.warehouse_stocks.view') || $canPerm('warehouse_stocks.view');
        $canMenuMaterialIssue  = $canPerm('menu.warehouse.view')
            || $canPerm('warehouse.material_issue.view')
            || $canPerm('warehouse.material_issue.issue')
            || $canPerm('warehouse.material_issue.approve');
        $canMenuFgPutaway      = $canPerm('menu.fg_putaway.view')
            || $canPerm('fg_putaway.view')
            || $canPerm('fg_putaway.post');
        $canMenuPacking        = $canPerm('menu.packing.view')
            || $canPerm('packing.view')
            || $canPerm('packing.create')
            || $canPerm('packing.seal');
        $canMenuDelivery       = $canPerm('menu.delivery.view')
            || $canPerm('delivery.view')
            || $canPerm('delivery.create')
            || $canPerm('delivery.ship');
        $canMenuBcOutbound     = $canPerm('menu.bc_outbound.view')
            || $canPerm('bc_outbound.view')
            || $canPerm('bc_outbound.create')
            || $canPerm('bc_outbound.approve')
            || $canPerm('bc_outbound.release');
        $canApproveMaterialIssue = $canPerm('warehouse.material_issue.approve');

        $canMenuDept         = $canPerm('menu.departments.view') || $canPerm('departments.view');
        $canMenuEmp          = $canPerm('menu.employees.view') || $canPerm('employees.view');
        $canMenuRoles        = $canPerm('menu.roles.view') || $canPerm('roles.view');
        $canMenuAlertRouting = $isSuperAdminUser || $canPerm('menu.alert_routing.view') || $canPerm('alert_routing.view');
        $canMenuUnits        = $canPerm('menu.units.view') || $canPerm('units.view');
        $canMenuCategories   = $canPerm('menu.item_categories.view') || $canPerm('item_categories.view');
        $canMenuItems        = $canPerm('menu.items.view') || $canPerm('items.view');
        $canMenuBoms         = $canPerm('menu.boms.view') || $canPerm('boms.view');
        $canMenuWorkCenter   = $canPerm('menu.work_centers.view') || $canPerm('work_centers.view');
        $canMenuCurrencies   = $canPerm('menu.currencies.view') || $canPerm('currencies.view');
        $canMenuQcParams     = $canPerm('menu.qc_parameters.view') || $canPerm('qc_parameters.view');
        $canMenuSuppliers    = $canPerm('menu.suppliers.view') || $canPerm('suppliers.view');
        $canMenuWarehouses   = $canPerm('menu.warehouses.view') || $canPerm('warehouses.view');

        $canCustomerMenu = \App\Support\PermissionGate::allows('customer', 'view')
            || \App\Support\PermissionGate::allows('customers', 'view')
            || $canPerm('menu.customers.view')
            || $canPerm('customers.view');

        $canShowItemBomGroup = $canMenuUnits
            || $canMenuCategories
            || $canMenuItems
            || $canMenuBoms
            || $canMenuWorkCenter
            || $canMenuCurrencies
            || $canMenuQcParams;

        $canShowMasterGroup = $canCustomerMenu
            || $canMenuSuppliers
            || $canMenuWarehouses
            || $canMenuDept
            || $canMenuEmp
            || $canMenuRoles
            || $canMenuAlertRouting
            || $canShowItemBomGroup;

        $canApproveSoCreate = $canPerm('sales_order.create.approve');

        $isItemBomProdOpen = request()->is(
            'master/units*',
            'master/item-categories*',
            'master/items*',
            'master/boms*',
            'master/work-centers*',
            'master/qc-parameters*',
            'master/currencies*',
            'master/customers*',
            'master/suppliers*',
            'master/warehouses*'
        );

        $hasPrTable = \Illuminate\Support\Facades\Schema::hasTable('purchase_requisitions');
        $pendingPrCount = $pendingPrCount ?? (
            $hasPrTable
                ? \App\Models\PurchaseRequisition::whereIn('status', ['DRAFT', 'SUBMITTED'])->count()
                : 0
        );
        $incomingPrCount = $hasPrTable
            ? \App\Models\PurchaseRequisition::whereIn('status', ['SUBMITTED', 'IN_REVIEW', 'PENDING_APPROVAL'])->count()
            : 0;
        $pendingApprovalCount = $pendingApprovalCount ?? ($pendingSoCount + $pendingPrCount);

        $pendingQcCount = $pendingQcCount ?? (
            ($canMenuQc && \Illuminate\Support\Facades\Schema::hasTable('qc_inspections'))
                ? \App\Models\QcInspection::whereIn('status', ['PENDING', 'HOLD'])->count()
                : 0
        );

        $pendingFgPutawayCount = $pendingFgPutawayCount ?? (
            ($canMenuFgPutaway && \Illuminate\Support\Facades\Schema::hasTable('qc_inspections'))
                ? \App\Models\QcInspection::whereIn('status', ['PASSED', 'PARTIAL'])
                    ->whereRaw('(CAST(qty_pass AS SIGNED) - CAST(COALESCE(qty_putaway, 0) AS SIGNED)) > 0')
                    ->count()
                : 0
        );

        $pendingPackingCount = $pendingPackingCount ?? (
            ($canMenuPacking && \Illuminate\Support\Facades\Schema::hasTable('fg_putaways') && \Illuminate\Support\Facades\Schema::hasColumn('fg_putaways', 'qty_packed'))
                ? \App\Models\FgPutaway::where('status', 'POSTED')
                    ->whereRaw('(CAST(qty_putaway AS DECIMAL(18,4)) - CAST(COALESCE(qty_packed, 0) AS DECIMAL(18,4))) > 0')
                    ->count()
                : 0
        );

        $pendingDeliveryCount = $pendingDeliveryCount ?? (
            ($canMenuDelivery && \Illuminate\Support\Facades\Schema::hasTable('packing_lists'))
                ? \App\Models\PackingList::where('status', 'SEALED')
                    ->whereRaw('(CAST(total_qty AS DECIMAL(18,4)) - CAST(COALESCE(qty_shipped, 0) AS DECIMAL(18,4))) > 0')
                    ->count()
                : 0
        );

        $pendingBcOutboundCount = $pendingBcOutboundCount ?? (
            ($canMenuBcOutbound && \Illuminate\Support\Facades\Schema::hasTable('bc_outbound_documents'))
                ? \App\Models\BcOutboundDocument::whereIn('status', ['DRAFT', 'SUBMITTED', 'APPROVED'])->count()
                : 0
        );

        $shipmentTrackingRouteName = \Illuminate\Support\Facades\Route::has('marketing.shipment-tracking.index')
            ? 'marketing.shipment-tracking.index'
            : (\Illuminate\Support\Facades\Route::has('shipment-tracking.index')
                ? 'shipment-tracking.index'
                : null);
        $shipmentTrackingRouteActive = request()->routeIs('marketing.shipment-tracking.*', 'shipment-tracking.*');

        $ppicPrRouteName = \Illuminate\Support\Facades\Route::has('ppic.purchase-requisitions.index')
            ? 'ppic.purchase-requisitions.index'
            : null;

        $hasPurchasingPrGroup = \Illuminate\Support\Facades\Route::has('purchasing.pr.index');
        $purchasingPrRouteName = $hasPurchasingPrGroup
            ? 'purchasing.pr.index'
            : (\Illuminate\Support\Facades\Route::has('purchasing.purchase-requisitions.index')
                ? 'purchasing.purchase-requisitions.index'
                : null);
        $purchasingPrRouteActive = request()->routeIs('purchasing.pr.*', 'purchasing.purchase-requisitions.*');

        $purchasingPrActionRoutes = [
            'review'         => \Illuminate\Support\Facades\Route::has('purchasing.pr.review') ? 'purchasing.pr.review' : null,
            'selectSupplier' => \Illuminate\Support\Facades\Route::has('purchasing.pr.select-supplier') ? 'purchasing.pr.select-supplier' : null,
            'submitManager'  => \Illuminate\Support\Facades\Route::has('purchasing.pr.submit-manager') ? 'purchasing.pr.submit-manager' : null,
            'approve'        => \Illuminate\Support\Facades\Route::has('purchasing.pr.approve') ? 'purchasing.pr.approve' : null,
            'reject'         => \Illuminate\Support\Facades\Route::has('purchasing.pr.reject') ? 'purchasing.pr.reject' : null,
        ];
    @endphp

    {{-- Toast Notification --}}
    <div
        x-cloak
        x-show="toast.show"
        x-transition:enter="transform ease-out duration-300 transition"
        x-transition:enter-start="translate-y-3 opacity-0 scale-95"
        x-transition:enter-end="translate-y-0 opacity-100 scale-100"
        x-transition:leave="transition ease-in duration-200"
        x-transition:leave-start="opacity-100 scale-100"
        x-transition:leave-end="opacity-0 scale-95"
        class="fixed bottom-5 right-5 z-[10000] max-w-sm w-full rounded-2xl bg-slate-900 text-white shadow-2xl border border-slate-700/70 p-4 flex items-start gap-3"
    >
        <span
            class="mt-0.5 h-2.5 w-2.5 rounded-full shrink-0"
            :class="{
                'bg-emerald-400': toast.severity === 'success',
                'bg-amber-400': toast.severity === 'warning',
                'bg-rose-500': toast.severity === 'danger',
                'bg-cyan-400': !toast.severity || toast.severity === 'info'
            }"
        ></span>
        <div class="flex-1 text-sm">
            <p class="font-semibold" x-text="toast.title"></p>
            <p class="text-slate-300 text-xs mt-0.5" x-text="toast.message"></p>
        </div>
        <button type="button" @click="toast.show = false" class="text-slate-400 hover:text-white text-xs">✕</button>
    </div>

    <div class="h-full flex overflow-hidden">
        {{-- Mobile Backdrop --}}
        <div
            x-cloak
            x-show="mobileOpen"
            x-transition.opacity.duration.200ms
            @click="mobileOpen = false"
            class="fixed inset-0 z-40 bg-slate-950/60 backdrop-blur-sm lg:hidden"
        ></div>

        {{-- Sidebar --}}
        <aside
            :class="[
                mobileOpen ? 'translate-x-0' : '-translate-x-full lg:translate-x-0',
                sidebarCollapsed ? 'lg:w-20' : 'lg:w-72',
                modalLocked && 'blur-[2px]'
            ]"
            class="fixed inset-y-0 left-0 z-50 h-dvh lg:h-full min-h-0 w-72 bg-slate-950 text-slate-200 flex flex-col border-r border-slate-800/80 transition-all duration-300 ease-out lg:static lg:shrink-0"
        >
            {{-- Brand Header --}}
            <div class="h-16 px-4 flex items-center justify-between border-b border-slate-800/80 shrink-0">
                <a href="{{ $dashboardUrl }}" class="flex items-center gap-3 overflow-hidden">
                    <div class="h-9 w-9 rounded-xl bg-gradient-to-br from-indigo-500 to-cyan-400 flex items-center justify-center font-bold text-slate-950 shrink-0 shadow-lg shadow-indigo-500/20">
                        KB
                    </div>
                    <div x-show="!sidebarCollapsed" x-transition.opacity.duration.150ms class="leading-tight">
                        <span class="block text-sm font-bold tracking-wide text-white">IT Inventory</span>
                        <span class="block text-[11px] text-slate-400">Kawasan Berikat</span>
                    </div>
                </a>
                <button
                    type="button"
                    @click="toggleCollapse()"
                    class="hidden lg:inline-flex h-8 w-8 items-center justify-center rounded-lg text-slate-400 hover:text-white hover:bg-slate-800/80 transition"
                    title="Toggle Sidebar"
                >
                    <svg class="w-4 h-4 transition-transform duration-300" :class="sidebarCollapsed && 'rotate-180'" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 19l-7-7 7-7"/>
                    </svg>
                </button>
                <button
                    type="button"
                    @click="mobileOpen = false"
                    class="lg:hidden h-8 w-8 inline-flex items-center justify-center rounded-lg text-slate-400 hover:text-white"
                >✕</button>
            </div>

            {{-- Scrollable Navigation --}}
            <nav
                x-ref="sidebarNav"
                @scroll.passive="updateNavScrollState()"
                class="inv-nav-scroll relative flex-1 min-h-0 overflow-y-auto overscroll-contain scroll-smooth px-3 py-4 pb-6 space-y-1.5 text-sm"
            >
                @if ($canMenuDashboard)
                <a
                    href="{{ $dashboardUrl }}"
                    title="Dashboard"
                    class="flex items-center gap-3 px-3 py-2.5 rounded-xl transition-all duration-150 {{ $isDashboardActive ? 'bg-indigo-600 text-white shadow-md shadow-indigo-600/30 font-medium' : 'text-slate-300 hover:bg-slate-800/70 hover:text-white' }}"
                >
                    <span class="w-5 text-center shrink-0">◈</span>
                    <span x-show="!sidebarCollapsed" class="truncate">Dashboard</span>
                </a>
                @endif

                {{-- Group 1: Marketing & SO --}}
                @if ($canMenuSo || $canMenuShipmentTrack || $isSuperAdminUser)
                <div class="pt-2" x-data="{ open: {{ request()->is('marketing*', 'sales-orders*', 'shipment-tracking*') ? 'true' : 'false' }} }">
                    <button
                        type="button"
                        @click="sidebarCollapsed ? toggleCollapse() : (open = !open)"
                        title="Marketing &amp; SO"
                        class="w-full flex items-center justify-between px-3 py-2 rounded-xl text-slate-300 hover:bg-slate-800/60 hover:text-white transition"
                    >
                        <span class="flex items-center gap-3">
                            <span class="w-5 text-center text-cyan-400 shrink-0">◎</span>
                            <span x-show="!sidebarCollapsed" class="font-medium truncate">Marketing &amp; SO</span>
                        </span>
                        <span x-show="!sidebarCollapsed" class="flex items-center gap-2">
                            @if($pendingSoCount > 0)
                                <span class="px-1.5 py-0.5 text-[10px] font-semibold rounded-full bg-amber-500/20 text-amber-300">{{ $pendingSoCount }}</span>
                            @endif
                            <svg class="w-4 h-4 transition-transform duration-200" :class="open && 'rotate-90'" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5l7 7-7 7"/>
                            </svg>
                        </span>
                    </button>
                    <div x-show="open && !sidebarCollapsed" x-collapse class="mt-1 ml-8 space-y-1">
                        @if ($canMenuSo)
                        <a
                            href="{{ \Illuminate\Support\Facades\Route::has('marketing.sales-orders.index') ? route('marketing.sales-orders.index') : '#' }}"
                            title="Sales Order (SO)"
                            class="flex items-center justify-between gap-2 px-3 py-1.5 rounded-lg transition {{ request()->routeIs('marketing.sales-orders.*') ? 'text-white bg-slate-800/80 font-medium' : 'text-slate-400 hover:text-white hover:bg-slate-800/50' }}"
                        >
                            <span class="flex items-center gap-2 min-w-0">
                                <svg class="w-4 h-4 shrink-0 {{ request()->routeIs('marketing.sales-orders.*') ? 'text-indigo-400' : 'text-cyan-400' }}" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24" aria-hidden="true">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z" />
                                </svg>
                                <span class="truncate">Sales Order (SO)</span>
                            </span>
                            @if($canApproveSoCreate)
                                <span class="px-1.5 py-0.5 text-[9px] font-semibold rounded bg-emerald-500/20 text-emerald-300 shrink-0">APV SO</span>
                            @endif
                        </a>
                        @endif

                        @if ($canMenuShipmentTrack && $shipmentTrackingRouteName)
                            <a
                                href="{{ route($shipmentTrackingRouteName) }}"
                                title="Monitoring Kirim SO"
                                class="flex items-center gap-2 px-3 py-1.5 rounded-lg transition {{ $shipmentTrackingRouteActive ? 'text-white bg-slate-800/80 font-medium' : 'text-slate-400 hover:text-white hover:bg-slate-800/50' }}"
                            >
                                <span class="text-emerald-400 text-xs">⇄</span>
                                <span class="truncate">Monitoring Kirim SO</span>
                            </a>
                        @elseif ($isSuperAdminUser && $shipmentTrackingRouteName)
                            <a
                                href="{{ route($shipmentTrackingRouteName) }}"
                                title="Monitoring Kirim SO"
                                class="flex items-center gap-2 px-3 py-1.5 rounded-lg transition {{ $shipmentTrackingRouteActive ? 'text-white bg-slate-800/80 font-medium' : 'text-slate-400 hover:text-white hover:bg-slate-800/50' }}"
                            >
                                <span class="text-emerald-400 text-xs">⇄</span>
                                <span class="truncate">Monitoring Kirim SO</span>
                            </a>
                        @elseif ($isSuperAdminUser || config('app.debug'))
                            <span class="block px-3 py-1.5 rounded-lg text-amber-400/90 text-[11px] font-mono">
                                ! route shipment-tracking belum ada
                            </span>
                        @endif
                    </div>
                </div>
                @endif

                {{-- Group 2: PPIC & Pengadaan --}}
                @if ($canMenuPpic || $canMenuPpicCheck || $canMenuPr || $canMenuPo)
                <div x-data="{ open: {{ request()->is('ppic*', 'procurement*') ? 'true' : 'false' }} }">
                    <button
                        type="button"
                        @click="sidebarCollapsed ? toggleCollapse() : (open = !open)"
                        title="PPIC &amp; Pengadaan"
                        class="w-full flex items-center justify-between px-3 py-2 rounded-xl text-slate-300 hover:bg-slate-800/60 hover:text-white transition"
                    >
                        <span class="flex items-center gap-3">
                            <span class="w-5 text-center text-indigo-400 shrink-0">◫</span>
                            <span x-show="!sidebarCollapsed" class="font-medium truncate">PPIC &amp; Pengadaan</span>
                        </span>
                        <span x-show="!sidebarCollapsed" class="flex items-center gap-2">
                            @if($pendingPrCount > 0)
                                <span class="px-1.5 py-0.5 text-[10px] font-semibold rounded-full bg-indigo-500/20 text-indigo-300">{{ $pendingPrCount }}</span>
                            @endif
                            <svg class="w-4 h-4 transition-transform duration-200" :class="open && 'rotate-90'" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5l7 7-7 7"/>
                            </svg>
                        </span>
                    </button>
                    <div x-show="open && !sidebarCollapsed" x-collapse class="mt-1 ml-8 space-y-1">
                        @if ($canMenuPpicCheck)
                            <a
                                href="{{ \Illuminate\Support\Facades\Route::has('ppic.stock-check.index') ? route('ppic.stock-check.index') : '#' }}"
                                title="Cek Stok &amp; Reservasi"
                                class="flex items-center gap-2 px-3 py-1.5 rounded-lg transition {{ request()->routeIs('ppic.stock-check.*') ? 'text-white bg-slate-800/80 font-medium' : 'text-slate-400 hover:text-white hover:bg-slate-800/50' }}"
                            >
                                <span class="text-indigo-400 text-xs">◫</span>
                                <span class="truncate">Cek Stok &amp; Reservasi</span>
                            </a>
                        @endif
                        @if ($canMenuPr && $ppicPrRouteName)
                            <a
                                href="{{ route($ppicPrRouteName) }}"
                                title="Purchase Requisition"
                                class="flex items-center justify-between gap-2 px-3 py-1.5 rounded-lg transition {{ request()->routeIs('ppic.purchase-requisitions.*') ? 'text-white bg-slate-800/80 font-medium' : 'text-slate-400 hover:text-white hover:bg-slate-800/50' }}"
                            >
                                <span class="flex items-center gap-2 min-w-0">
                                    <span class="text-amber-400 text-xs">▤</span>
                                    <span class="truncate">Purchase Requisition</span>
                                </span>
                                @if($pendingPrCount > 0)
                                    <span class="px-1.5 py-0.5 text-[9px] font-semibold rounded bg-indigo-500/20 text-indigo-300 shrink-0">{{ $pendingPrCount }}</span>
                                @endif
                            </a>
                        @elseif ($canMenuPr)
                            <span class="block px-3 py-1.5 rounded-lg text-slate-500 cursor-not-allowed opacity-60">Purchase Requisition</span>
                        @endif
                        @if ($canMenuPo)
                            <span class="block px-3 py-1.5 rounded-lg text-slate-500 cursor-not-allowed opacity-60">Purchase Order &amp; GRN</span>
                        @endif
                    </div>
                </div>
                @endif

                {{-- Group 2b: Purchasing --}}
                @if (($canMenuPurchasing && $purchasingPrRouteName) || $isSuperAdminUser)
                <div x-data="{ open: {{ request()->is('purchasing*') ? 'true' : 'false' }} }">
                    <button
                        type="button"
                        @click="sidebarCollapsed ? toggleCollapse() : (open = !open)"
                        title="Purchasing"
                        class="w-full flex items-center justify-between px-3 py-2 rounded-xl text-slate-300 hover:bg-slate-800/60 hover:text-white transition"
                    >
                        <span class="flex items-center gap-3">
                            <span class="w-5 text-center text-amber-400 shrink-0">◪</span>
                            <span x-show="!sidebarCollapsed" class="font-medium truncate">Purchasing</span>
                        </span>
                        <span x-show="!sidebarCollapsed" class="flex items-center gap-2">
                            @if($incomingPrCount > 0)
                                <span class="px-1.5 py-0.5 text-[10px] font-semibold rounded-full bg-amber-500/20 text-amber-300">{{ $incomingPrCount }}</span>
                            @endif
                            <svg class="w-4 h-4 transition-transform duration-200" :class="open && 'rotate-90'" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5l7 7-7 7"/>
                            </svg>
                        </span>
                    </button>
                    <div x-show="open && !sidebarCollapsed" x-collapse class="mt-1 ml-8 space-y-1">
                        @if ($purchasingPrRouteName)
                            <a
                                href="{{ route($purchasingPrRouteName) }}"
                                title="PR Masuk (Purchasing)"
                                class="flex items-center justify-between gap-2 px-3 py-1.5 rounded-lg transition {{ $purchasingPrRouteActive ? 'text-white bg-slate-800/80 font-medium' : 'text-slate-400 hover:text-white hover:bg-slate-800/50' }}"
                            >
                                <span class="flex items-center gap-2 min-w-0">
                                    <span class="text-amber-400 text-xs">↙</span>
                                    <span class="truncate">PR Masuk</span>
                                </span>
                                @if($incomingPrCount > 0)
                                    <span class="px-1.5 py-0.5 text-[9px] font-semibold rounded bg-amber-400 text-slate-950 shrink-0">{{ $incomingPrCount }}</span>
                                @endif
                            </a>
                        @endif
                    </div>
                </div>
                @endif

                {{-- Group 3: Multi Gudang --}}
                @if ($canMenuWarehouseStock || $canMenuMaterialIssue || $canMenuFgPutaway || $canMenuPacking || $canMenuDelivery)
                <div x-data="{ open: {{ request()->is('warehouse*', 'warehouses*', 'transfers*', 'opname*') ? 'true' : 'false' }} }">
                    <button
                        type="button"
                        @click="sidebarCollapsed ? toggleCollapse() : (open = !open)"
                        title="Multi Gudang"
                        class="w-full flex items-center justify-between px-3 py-2 rounded-xl text-slate-300 hover:bg-slate-800/60 hover:text-white transition"
                    >
                        <span class="flex items-center gap-3">
                            <span class="w-5 text-center text-emerald-400 shrink-0">▣</span>
                            <span x-show="!sidebarCollapsed" class="font-medium truncate">Multi Gudang</span>
                        </span>
                        <span x-show="!sidebarCollapsed" class="flex items-center gap-2">
                            <span
                                x-cloak
                                x-show="({{ (int) $pendingWarehouseIssueCount }} + fgPutawayCount + packingCount + deliveryCount) > 0"
                                x-text="({{ (int) $pendingWarehouseIssueCount }} + fgPutawayCount + packingCount + deliveryCount) > 99 ? '99+' : ({{ (int) $pendingWarehouseIssueCount }} + fgPutawayCount + packingCount + deliveryCount)"
                                class="px-1.5 py-0.5 text-[10px] font-semibold rounded-full bg-amber-500/20 text-amber-300"
                            ></span>
                            <svg class="w-4 h-4 transition-transform duration-200" :class="open && 'rotate-90'" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5l7 7-7 7"/>
                            </svg>
                        </span>
                    </button>
                    <div x-show="open && !sidebarCollapsed" x-collapse class="mt-1 ml-8 space-y-1">
                        @if ($canMenuWarehouseStock)
                            <a
                                href="{{ \Illuminate\Support\Facades\Route::has('warehouse.stocks.index') ? route('warehouse.stocks.index') : '#' }}"
                                title="Stok per Gudang &amp; BC"
                                class="flex items-center gap-2 px-3 py-1.5 rounded-lg transition {{ request()->routeIs('warehouse.stocks.*') ? 'text-white bg-slate-800/80 font-medium' : 'text-slate-400 hover:text-white hover:bg-slate-800/50' }}"
                            >
                                <span class="text-cyan-400 text-xs">▣</span>
                                <span class="truncate">Stok per Gudang &amp; BC</span>
                            </a>
                        @endif
                        @if ($canMenuMaterialIssue && \Illuminate\Support\Facades\Route::has('warehouse.material-issue.index'))
                            <a
                                href="{{ route('warehouse.material-issue.index') }}"
                                title="Material Issue WO"
                                class="flex items-center justify-between gap-2 px-3 py-1.5 rounded-lg transition {{ request()->routeIs('warehouse.material-issue.*') ? 'text-white bg-slate-800/80 font-medium' : 'text-slate-400 hover:text-white hover:bg-slate-800/50' }}"
                            >
                                <span class="flex items-center gap-2 min-w-0">
                                    <span class="text-emerald-400 text-xs">↙</span>
                                    <span class="truncate">Material Issue WO</span>
                                </span>
                                @if ($canApproveMaterialIssue && $pendingWarehouseIssueCount > 0)
                                    <span class="px-1.5 py-0.5 text-[9px] font-semibold rounded bg-amber-500/20 text-amber-300 shrink-0">{{ $pendingWarehouseIssueCount }}</span>
                                @endif
                            </a>
                        @endif
                        @if ($canMenuFgPutaway && \Illuminate\Support\Facades\Route::has('warehouse.fg-putaway.index'))
                            <a
                                href="{{ route('warehouse.fg-putaway.index') }}"
                                title="FG Putaway"
                                class="flex items-center justify-between gap-2 px-3 py-1.5 rounded-lg transition {{ request()->routeIs('warehouse.fg-putaway.*') ? 'text-white bg-slate-800/80 font-medium' : 'text-slate-400 hover:text-white hover:bg-slate-800/50' }}"
                            >
                                <span class="flex items-center gap-2 min-w-0">
                                    <span class="text-indigo-400 text-xs">↗</span>
                                    <span class="truncate">FG Putaway</span>
                                </span>
                                <span
                                    x-cloak
                                    x-show="fgPutawayCount > 0"
                                    x-text="fgPutawayCount > 99 ? '99+' : fgPutawayCount"
                                    class="px-1.5 py-0.5 text-[9px] font-semibold rounded bg-indigo-500/20 text-indigo-300 shrink-0"
                                ></span>
                            </a>
                        @endif
                        @if ($canMenuPacking && \Illuminate\Support\Facades\Route::has('warehouse.packing.index'))
                            <a
                                href="{{ route('warehouse.packing.index') }}"
                                title="Packing Karton"
                                class="flex items-center justify-between gap-2 px-3 py-1.5 rounded-lg transition {{ request()->routeIs('warehouse.packing.*') ? 'text-white bg-slate-800/80 font-medium' : 'text-slate-400 hover:text-white hover:bg-slate-800/50' }}"
                            >
                                <span class="flex items-center gap-2 min-w-0">
                                    <span class="text-sky-400 text-xs">❖</span>
                                    <span class="truncate">Packing Karton</span>
                                </span>
                                <span
                                    x-cloak
                                    x-show="packingCount > 0"
                                    x-text="packingCount > 99 ? '99+' : packingCount"
                                    class="px-1.5 py-0.5 text-[9px] font-semibold rounded bg-sky-500/20 text-sky-300 shrink-0"
                                ></span>
                            </a>
                        @endif
                        @if ($canMenuDelivery && \Illuminate\Support\Facades\Route::has('warehouse.delivery.index'))
                            <a
                                href="{{ route('warehouse.delivery.index') }}"
                                title="Delivery &amp; Surat Jalan"
                                class="flex items-center justify-between gap-2 px-3 py-1.5 rounded-lg transition {{ request()->routeIs('warehouse.delivery.*') ? 'text-white bg-slate-800/80 font-medium' : 'text-slate-400 hover:text-white hover:bg-slate-800/50' }}"
                            >
                                <span class="flex items-center gap-2 min-w-0">
                                    <span class="text-emerald-400 text-xs">⇄</span>
                                    <span class="truncate">Delivery &amp; Surat Jalan</span>
                                </span>
                                <span
                                    x-cloak
                                    x-show="deliveryCount > 0"
                                    x-text="deliveryCount > 99 ? '99+' : deliveryCount"
                                    class="px-1.5 py-0.5 text-[9px] font-semibold rounded bg-emerald-500/20 text-emerald-300 shrink-0"
                                ></span>
                            </a>
                        @endif
                        <span class="block px-3 py-1.5 rounded-lg text-slate-500 cursor-not-allowed opacity-60">Transfer Antar Gudang</span>
                        <span class="block px-3 py-1.5 rounded-lg text-slate-500 cursor-not-allowed opacity-60">Stock Opname</span>
                    </div>
                </div>
                @endif

                {{-- Group 4: Multi Produksi & FG --}}
                @if ($canMenuWorkOrders || $canMenuLineWip || $canMenuQc || $canMenuBcOutbound)
                <div x-data="{ open: {{ request()->is('ppic/work-orders*', 'production*', 'qc*', 'fg*', 'deliveries*', 'customs*') ? 'true' : 'false' }} }">
                    <button
                        type="button"
                        @click="sidebarCollapsed ? toggleCollapse() : (open = !open)"
                        title="Multi Produksi &amp; FG"
                        class="w-full flex items-center justify-between px-3 py-2 rounded-xl text-slate-300 hover:bg-slate-800/60 hover:text-white transition"
                    >
                        <span class="flex items-center gap-3">
                            <span class="w-5 text-center text-fuchsia-400 shrink-0">⚙</span>
                            <span x-show="!sidebarCollapsed" class="font-medium truncate">Multi Produksi &amp; FG</span>
                        </span>
                        <span x-show="!sidebarCollapsed" class="flex items-center gap-2">
                            <span
                                x-cloak
                                x-show="(activeWoCount + pendingQcCount + bcOutboundCount) > 0"
                                x-text="(activeWoCount + pendingQcCount + bcOutboundCount) > 99 ? '99+' : (activeWoCount + pendingQcCount + bcOutboundCount)"
                                class="px-1.5 py-0.5 text-[10px] font-semibold rounded-full bg-fuchsia-500/20 text-fuchsia-300"
                            ></span>
                            <svg class="w-4 h-4 transition-transform duration-200" :class="open && 'rotate-90'" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5l7 7-7 7"/>
                            </svg>
                        </span>
                    </button>
                    <div x-show="open && !sidebarCollapsed" x-collapse class="mt-1 ml-8 space-y-1">
                        @if ($canMenuWorkOrders)
                            <a
                                href="{{ \Illuminate\Support\Facades\Route::has('ppic.work-orders.index') ? route('ppic.work-orders.index') : '#' }}"
                                title="Work Order &amp; WIP"
                                class="flex items-center gap-2 px-3 py-1.5 rounded-lg transition {{ request()->routeIs('ppic.work-orders.*') ? 'text-white bg-slate-800/80 font-medium' : 'text-slate-400 hover:text-white hover:bg-slate-800/50' }}"
                            >
                                <span class="text-fuchsia-400 text-xs">⚙</span>
                                <span class="truncate">Work Order &amp; WIP</span>
                            </a>
                        @endif
                        @if ($canMenuLineWip && \Illuminate\Support\Facades\Route::has('production.wip.index'))
                            <a
                                href="{{ route('production.wip.index') }}"
                                title="WIP per Line"
                                class="flex items-center justify-between gap-2 px-3 py-1.5 rounded-lg transition {{ request()->routeIs('production.wip.*') ? 'text-white bg-slate-800/80 font-medium' : 'text-slate-400 hover:text-white hover:bg-slate-800/50' }}"
                            >
                                <span class="flex items-center gap-2 min-w-0">
                                    <span class="text-amber-400 text-xs">▸</span>
                                    <span class="truncate">WIP per Line</span>
                                </span>
                                <span
                                    x-cloak
                                    x-show="activeWoCount > 0"
                                    x-text="activeWoCount > 99 ? '99+' : activeWoCount"
                                    class="px-1.5 py-0.5 text-[9px] font-semibold rounded bg-amber-500/20 text-amber-300 shrink-0"
                                ></span>
                            </a>
                        @endif
                        @if (! $canMenuWorkOrders && ! $canMenuLineWip)
                            <span class="block px-3 py-1.5 rounded-lg text-slate-500 cursor-not-allowed opacity-60">Work Order &amp; WIP</span>
                        @endif
                        @if ($canMenuQc && \Illuminate\Support\Facades\Route::has('qc.inspections.index'))
                            <a
                                href="{{ route('qc.inspections.index') }}"
                                title="Quality Control (QC)"
                                class="flex items-center justify-between gap-2 px-3 py-1.5 rounded-lg transition {{ request()->routeIs('qc.*') ? 'text-white bg-slate-800/80 font-medium' : 'text-slate-400 hover:text-white hover:bg-slate-800/50' }}"
                            >
                                <span class="flex items-center gap-2 min-w-0">
                                    <span class="text-emerald-400 text-xs">✓</span>
                                    <span class="truncate">Quality Control</span>
                                </span>
                                <span
                                    x-cloak
                                    x-show="pendingQcCount > 0"
                                    x-text="pendingQcCount > 99 ? '99+' : pendingQcCount"
                                    class="px-1.5 py-0.5 text-[9px] font-semibold rounded bg-emerald-500/20 text-emerald-300 shrink-0"
                                ></span>
                            </a>
                        @elseif ($canMenuQc)
                            <span class="block px-3 py-1.5 rounded-lg text-slate-500 cursor-not-allowed opacity-60">QC &amp; Reject/Scrap</span>
                        @endif
                        @if ($canMenuFgPutaway && \Illuminate\Support\Facades\Route::has('warehouse.fg-putaway.index'))
                            <a
                                href="{{ route('warehouse.fg-putaway.index') }}"
                                title="FG Putaway &amp; Picking"
                                class="flex items-center justify-between gap-2 px-3 py-1.5 rounded-lg transition {{ request()->routeIs('warehouse.fg-putaway.*') ? 'text-white bg-slate-800/80 font-medium' : 'text-slate-400 hover:text-white hover:bg-slate-800/50' }}"
                            >
                                <span class="flex items-center gap-2 min-w-0">
                                    <span class="text-indigo-400 text-xs">↗</span>
                                    <span class="truncate">FG Putaway &amp; Picking</span>
                                </span>
                                <span
                                    x-cloak
                                    x-show="fgPutawayCount > 0"
                                    x-text="fgPutawayCount > 99 ? '99+' : fgPutawayCount"
                                    class="px-1.5 py-0.5 text-[9px] font-semibold rounded bg-indigo-500/20 text-indigo-300 shrink-0"
                                ></span>
                            </a>
                        @endif
                        @if ($canMenuPacking && \Illuminate\Support\Facades\Route::has('warehouse.packing.index'))
                            <a
                                href="{{ route('warehouse.packing.index') }}"
                                title="Packing Karton"
                                class="flex items-center justify-between gap-2 px-3 py-1.5 rounded-lg transition {{ request()->routeIs('warehouse.packing.*') ? 'text-white bg-slate-800/80 font-medium' : 'text-slate-400 hover:text-white hover:bg-slate-800/50' }}"
                            >
                                <span class="flex items-center gap-2 min-w-0">
                                    <span class="text-sky-400 text-xs">❖</span>
                                    <span class="truncate">Packing Karton</span>
                                </span>
                                <span
                                    x-cloak
                                    x-show="packingCount > 0"
                                    x-text="packingCount > 99 ? '99+' : packingCount"
                                    class="px-1.5 py-0.5 text-[9px] font-semibold rounded bg-sky-500/20 text-sky-300 shrink-0"
                                ></span>
                            </a>
                        @endif
                        @if ($canMenuBcOutbound && \Illuminate\Support\Facades\Route::has('customs.outbound.index'))
                            <a
                                href="{{ route('customs.outbound.index') }}"
                                title="BC Keluar (Outbound)"
                                class="flex items-center justify-between gap-2 px-3 py-1.5 rounded-lg transition {{ request()->routeIs('customs.outbound.*') ? 'text-white bg-slate-800/80 font-medium' : 'text-slate-400 hover:text-white hover:bg-slate-800/50' }}"
                            >
                                <span class="flex items-center gap-2 min-w-0">
                                    <span class="text-cyan-400 text-xs">◧</span>
                                    <span class="truncate">BC Keluar (Outbound)</span>
                                </span>
                                <span
                                    x-cloak
                                    x-show="bcOutboundCount > 0"
                                    x-text="bcOutboundCount > 99 ? '99+' : bcOutboundCount"
                                    class="px-1.5 py-0.5 text-[9px] font-semibold rounded bg-cyan-500/20 text-cyan-300 shrink-0"
                                ></span>
                            </a>
                        @endif
                        @if ($canMenuDelivery && \Illuminate\Support\Facades\Route::has('warehouse.delivery.index'))
                            <a
                                href="{{ route('warehouse.delivery.index') }}"
                                title="Delivery &amp; BC Keluar"
                                class="flex items-center justify-between gap-2 px-3 py-1.5 rounded-lg transition {{ request()->routeIs('warehouse.delivery.*') ? 'text-white bg-slate-800/80 font-medium' : 'text-slate-400 hover:text-white hover:bg-slate-800/50' }}"
                            >
                                <span class="flex items-center gap-2 min-w-0">
                                    <span class="text-emerald-400 text-xs">⇄</span>
                                    <span class="truncate">Delivery &amp; BC Keluar</span>
                                </span>
                                <span
                                    x-cloak
                                    x-show="deliveryCount > 0"
                                    x-text="deliveryCount > 99 ? '99+' : deliveryCount"
                                    class="px-1.5 py-0.5 text-[9px] font-semibold rounded bg-emerald-500/20 text-emerald-300 shrink-0"
                                ></span>
                            </a>
                        @endif
                    </div>
                </div>
                @endif

                {{-- Group Master Data --}}
                @if ($canShowMasterGroup)
                <div x-data="{ open: {{ (request()->is('master*') || $isItemBomProdOpen) ? 'true' : 'false' }} }">
                    <button
                        type="button"
                        @click="sidebarCollapsed ? toggleCollapse() : (open = !open)"
                        title="Master Data"
                        class="w-full flex items-center justify-between px-3 py-2 rounded-xl text-slate-300 hover:bg-slate-800/60 hover:text-white transition"
                    >
                        <span class="flex items-center gap-3">
                            <span class="w-5 text-center text-sky-400 shrink-0">❖</span>
                            <span x-show="!sidebarCollapsed" class="font-medium truncate">Master Data</span>
                        </span>
                        <svg x-show="!sidebarCollapsed" class="w-4 h-4 transition-transform duration-200" :class="open && 'rotate-90'" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5l7 7-7 7"/>
                        </svg>
                    </button>
                    <div x-show="open && !sidebarCollapsed" x-collapse class="mt-1 ml-4 space-y-1">
                        @if ($canCustomerMenu)
                            <a href="{{ \Illuminate\Support\Facades\Route::has('master.customers.index') ? route('master.customers.index') : '#' }}" class="flex items-start gap-2 px-2.5 py-1.5 rounded-lg transition {{ request()->routeIs('master.customers.*') ? 'text-white bg-slate-800/80 font-medium' : 'text-slate-400 hover:text-white hover:bg-slate-800/50' }}">
                                <span class="leading-snug truncate">Master Pelanggan</span>
                            </a>
                        @endif
                        @if ($canMenuSuppliers)
                            <a href="{{ \Illuminate\Support\Facades\Route::has('master.suppliers.index') ? route('master.suppliers.index') : '#' }}" class="flex items-start gap-2 px-2.5 py-1.5 rounded-lg transition {{ request()->routeIs('master.suppliers.*') ? 'text-white bg-slate-800/80 font-medium' : 'text-slate-400 hover:text-white hover:bg-slate-800/50' }}">
                                <span class="leading-snug truncate">Master Supplier</span>
                            </a>
                        @endif
                        @if ($canMenuWarehouses)
                            <a href="{{ \Illuminate\Support\Facades\Route::has('master.warehouses.index') ? route('master.warehouses.index') : '#' }}" class="flex items-start gap-2 px-2.5 py-1.5 rounded-lg transition {{ request()->routeIs('master.warehouses.*') ? 'text-white bg-slate-800/80 font-medium' : 'text-slate-400 hover:text-white hover:bg-slate-800/50' }}">
                                <span class="leading-snug truncate">Master Gudang</span>
                            </a>
                        @endif
                        @if ($canMenuDept)
                            <a href="{{ \Illuminate\Support\Facades\Route::has('master.departments.index') ? route('master.departments.index') : '#' }}" class="flex items-start gap-2 px-2.5 py-1.5 rounded-lg transition {{ request()->is('master/departments*') ? 'text-white bg-slate-800/80 font-medium' : 'text-slate-400 hover:text-white hover:bg-slate-800/50' }}">
                                <span class="leading-snug">Departemen &amp; Level Jabatan</span>
                            </a>
                        @endif
                        @if ($canMenuEmp)
                            <a href="{{ \Illuminate\Support\Facades\Route::has('master.employees.index') ? route('master.employees.index') : '#' }}" class="flex items-start gap-2 px-2.5 py-1.5 rounded-lg transition {{ request()->is('master/employees*') ? 'text-white bg-slate-800/80 font-medium' : 'text-slate-400 hover:text-white hover:bg-slate-800/50' }}">
                                <span class="leading-snug">Karyawan</span>
                            </a>
                        @endif
                        @if ($canMenuRoles)
                            <a href="{{ \Illuminate\Support\Facades\Route::has('master.roles.index') ? route('master.roles.index') : '#' }}" class="flex items-start gap-2 px-2.5 py-1.5 rounded-lg transition {{ request()->is('master/roles*') ? 'text-white bg-slate-800/80 font-medium' : 'text-slate-400 hover:text-white hover:bg-slate-800/50' }}">
                                <span class="leading-snug">Hak Akses Role</span>
                            </a>
                        @endif
                        @if ($canMenuAlertRouting && \Illuminate\Support\Facades\Route::has('master.alert-routing.index'))
                            <a href="{{ route('master.alert-routing.index') }}" class="flex items-start gap-2 px-2.5 py-1.5 rounded-lg transition {{ request()->routeIs('master.alert-routing.*') ? 'text-white bg-slate-800/80 font-medium' : 'text-slate-400 hover:text-white hover:bg-slate-800/50' }}">
                                <span class="leading-snug">Pengaturan Notifikasi</span>
                            </a>
                        @endif
                        @if ($canShowItemBomGroup)
                        <div class="pt-1.5 mt-1.5 border-t border-slate-800/70 space-y-0.5">
                            <p class="px-2.5 py-1 text-[10px] font-bold uppercase tracking-wider text-slate-500">Item, BOM &amp; Produksi</p>
                            @if ($canMenuUnits)<a href="{{ \Illuminate\Support\Facades\Route::has('master.units.index') ? route('master.units.index') : '#' }}" class="flex items-center gap-2.5 px-2.5 py-1.5 rounded-lg text-slate-400 hover:text-white">Satuan (UOM)</a>@endif
                            @if ($canMenuCategories)<a href="{{ \Illuminate\Support\Facades\Route::has('master.item-categories.index') ? route('master.item-categories.index') : '#' }}" class="flex items-center gap-2.5 px-2.5 py-1.5 rounded-lg text-slate-400 hover:text-white">Kategori Item</a>@endif
                            @if ($canMenuItems)<a href="{{ \Illuminate\Support\Facades\Route::has('master.items.index') ? route('master.items.index') : '#' }}" class="flex items-center gap-2.5 px-2.5 py-1.5 rounded-lg text-slate-400 hover:text-white">Master Item / SKU</a>@endif
                            @if ($canMenuBoms)<a href="{{ \Illuminate\Support\Facades\Route::has('master.boms.index') ? route('master.boms.index') : '#' }}" class="flex items-center gap-2.5 px-2.5 py-1.5 rounded-lg text-slate-400 hover:text-white">Bill of Materials (BOM)</a>@endif
                            @if ($canMenuWorkCenter)<a href="{{ \Illuminate\Support\Facades\Route::has('master.work-centers.index') ? route('master.work-centers.index') : '#' }}" class="flex items-center gap-2.5 px-2.5 py-1.5 rounded-lg text-slate-400 hover:text-white">Work Center / Lini</a>@endif
                            @if ($canMenuCurrencies)<a href="{{ \Illuminate\Support\Facades\Route::has('master.currencies.index') ? route('master.currencies.index') : '#' }}" class="flex items-center gap-2.5 px-2.5 py-1.5 rounded-lg text-slate-400 hover:text-white">Currency</a>@endif
                            @if ($canMenuQcParams)<a href="{{ \Illuminate\Support\Facades\Route::has('master.qc-parameters.index') ? route('master.qc-parameters.index') : '#' }}" class="flex items-center gap-2.5 px-2.5 py-1.5 rounded-lg text-slate-400 hover:text-white">Standar QC</a>@endif
                        </div>
                        @endif
                    </div>
                </div>
                @endif

                {{-- Sidebar Workflow Notifications Panel --}}
                <div class="pt-3 mt-2 border-t border-slate-800/80" x-data="{ notifOpen: true }">
                    <button
                        type="button"
                        @click="sidebarCollapsed ? toggleCollapse() : (notifOpen = !notifOpen)"
                        title="Notifikasi Workflow"
                        class="w-full flex items-center justify-between px-3 py-2 rounded-xl text-slate-200 hover:bg-slate-800/70 transition group"
                    >
                        <span class="flex items-center gap-3 min-w-0">
                            <span class="relative w-5 flex items-center justify-center shrink-0">
                                <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" class="block h-4 w-4 shrink-0 transition" :class="unreadCount > 0 ? 'text-indigo-400' : 'text-slate-400 group-hover:text-slate-200'" aria-hidden="true">
                                    <path d="M6 8a6 6 0 0 1 12 0c0 7 3 9 3 9H3s3-2 3-9" />
                                    <path d="M10.3 21a1.94 1.94 0 0 0 3.4 0" />
                                </svg>
                                <span x-cloak x-show="sidebarCollapsed && unreadCount > 0" class="absolute -top-0.5 -right-0.5 h-2 w-2 rounded-full bg-rose-500 ring-2 ring-slate-950"></span>
                            </span>
                            <span x-show="!sidebarCollapsed" class="text-xs font-semibold tracking-wide text-slate-200 truncate">Notifikasi</span>
                        </span>
                        <span x-show="!sidebarCollapsed" class="flex items-center gap-1.5">
                            <span x-cloak x-show="unreadCount > 0" x-text="unreadCount > 99 ? '99+' : unreadCount" class="min-w-[20px] text-center px-1.5 py-0.5 text-[10px] font-bold rounded-full bg-rose-500/90 text-white shadow-sm shadow-rose-500/30"></span>
                            <svg class="w-3.5 h-3.5 text-slate-500 transition-transform duration-200" :class="notifOpen && 'rotate-90'" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5l7 7-7 7"/>
                            </svg>
                        </span>
                    </button>

                    <div x-show="notifOpen && !sidebarCollapsed" x-collapse class="mt-2 px-1 space-y-2">
                        <div class="flex items-center justify-between px-2.5 py-1 rounded-lg bg-slate-900/60 border border-slate-800/70 text-[10px]">
                            <button type="button" :disabled="!unreadUrl || isPolling" @click="pollNotifications({ force: true })" class="text-slate-400 hover:text-cyan-300 transition inline-flex items-center gap-1.5 disabled:opacity-50">
                                <span class="inline-block text-xs leading-none" :class="isPolling && 'animate-spin'">↻</span>
                                <span x-text="isPolling ? 'Sync...' : 'Refresh'"></span>
                            </button>
                            <button type="button" x-cloak x-show="unreadCount > 0 && markAllReadUrl" :disabled="markingAllRead" @click="markAllRead()" class="text-indigo-400 hover:text-indigo-300 font-semibold transition disabled:opacity-50">
                                <span x-text="markingAllRead ? 'Proses...' : 'Tandai semua'"></span>
                            </button>
                        </div>

                        <div class="max-h-60 overflow-y-auto inv-nav-scroll rounded-xl bg-slate-900/70 border border-slate-800/80 p-1.5 space-y-1.5">
                            <template x-if="notifications.length === 0">
                                <div class="px-3 py-5 text-center">
                                    <p class="text-[11px] font-medium text-slate-400">Semua beres</p>
                                    <p class="text-[10px] text-slate-600 mt-0.5">Belum ada notifikasi baru.</p>
                                </div>
                            </template>

                            <template x-for="(item, idx) in notifications.slice(0, 6)" :key="itemKey(item, idx, 'sb')">
                                <button
                                    type="button"
                                    @click="markRead(item)"
                                    class="w-full text-left px-2.5 py-2 rounded-lg border-l-2 transition flex flex-col gap-1"
                                    :class="item.read_at
                                        ? 'bg-slate-900/40 border-slate-700/60 hover:bg-slate-800/60 opacity-65 hover:opacity-100'
                                        : (item.severity === 'danger' ? 'bg-rose-500/[0.08] border-rose-500 hover:bg-rose-500/[0.14]'
                                            : item.severity === 'warning' ? 'bg-amber-500/[0.08] border-amber-400 hover:bg-amber-500/[0.14]'
                                            : item.severity === 'success' ? 'bg-emerald-500/[0.08] border-emerald-400 hover:bg-emerald-500/[0.14]'
                                            : 'bg-indigo-500/[0.10] border-indigo-400 hover:bg-indigo-500/[0.16]')"
                                >
                                    <div class="flex items-center justify-between gap-2">
                                        <span x-show="item.module" class="px-1.5 py-0.5 rounded bg-slate-800/90 text-slate-300 text-[9px] font-mono uppercase tracking-wide truncate" x-text="item.module"></span>
                                        <span class="text-[9px] text-slate-500 font-mono shrink-0" x-text="item.created_at ? String(item.created_at).slice(11, 16) : ''"></span>
                                    </div>
                                    <p class="text-[11px] font-semibold text-slate-100 leading-snug line-clamp-1" x-text="item.title"></p>
                                    <p class="text-[10px] text-slate-400 leading-relaxed line-clamp-2" x-text="item.message"></p>
                                </button>
                            </template>
                        </div>
                    </div>
                </div>
            </nav>

            {{-- Sticky Footer User & Logout --}}
            <div class="relative p-3 border-t border-slate-800/80 bg-slate-950/95 shrink-0 space-y-2">
                <div class="flex items-center gap-2.5 px-2.5 py-2 rounded-xl bg-slate-900/90 border border-slate-800/70">
                    <div class="h-8 w-8 rounded-full bg-indigo-500/20 text-indigo-300 flex items-center justify-center text-xs font-bold shrink-0">
                        {{ $authEmployee?->department?->code ?? ($hasAuthUser ? strtoupper(substr($authUser->name ?? 'US', 0, 2)) : 'DEV') }}
                    </div>
                    <div x-show="!sidebarCollapsed" class="min-w-0 flex-1">
                        <p class="text-xs font-semibold text-white truncate">{{ $authEmployee?->name ?? ($authUser?->name ?? 'Dev Mode (No Login)') }}</p>
                        <p class="text-[11px] text-slate-400 truncate">{{ $authEmployee?->jobLevel?->code ? ($authEmployee->department?->code . ' · ' . $authEmployee->jobLevel->code) : 'PPIC & Multi Gudang' }}</p>
                    </div>
                    @if ($hasAuthUser && \Illuminate\Support\Facades\Route::has('logout'))
                        <form action="{{ $logoutUrl }}" method="POST" class="shrink-0" @submit="loggingOut = true">
                            @csrf
                            <button type="submit" :disabled="loggingOut" title="Keluar dari Sesi" class="h-8 w-8 rounded-lg border border-slate-700/80 bg-slate-950/70 text-slate-300 hover:text-white hover:bg-rose-600 hover:border-rose-500 flex items-center justify-center transition disabled:opacity-60">
                                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.9" d="M17 16l4-4m0 0l-4-4m4 4H7m6 4v1a3 3 0 01-3 3H6a3 3 0 01-3-3V7a3 3 0 013-3h4a3 3 0 013 3v1"/>
                                </svg>
                            </button>
                        </form>
                    @endif
                </div>

                @if ($hasAuthUser && \Illuminate\Support\Facades\Route::has('logout'))
                    <form action="{{ $logoutUrl }}" method="POST" x-show="!sidebarCollapsed" @submit="loggingOut = true">
                        @csrf
                        <button type="submit" :disabled="loggingOut" class="w-full py-2 px-3 rounded-xl border border-rose-500/30 bg-rose-500/10 hover:bg-rose-600 text-rose-200 hover:text-white text-xs font-semibold transition flex items-center justify-center gap-2 disabled:opacity-60">
                            <span x-text="loggingOut ? 'Keluar...' : 'Logout'"></span>
                        </button>
                    </form>
                @elseif (\Illuminate\Support\Facades\Route::has('login'))
                    <a href="{{ $loginUrl }}" x-show="!sidebarCollapsed" class="w-full py-2 px-3 rounded-xl border border-indigo-500/30 bg-indigo-500/10 hover:bg-indigo-600 text-indigo-200 hover:text-white text-xs font-semibold transition flex items-center justify-center gap-2">
                        <span>Masuk Akun</span>
                    </a>
                @endif
            </div>
        </aside>

        {{-- Main Column --}}
        <div
            class="flex-1 flex flex-col min-w-0 min-h-0 overflow-hidden transition-[filter] duration-200 ease-out"
            :class="modalLocked && 'blur-[2px]'"
        >
            {{-- Top Navbar --}}
            <header class="sticky top-0 z-30 h-16 shrink-0 bg-white/85 backdrop-blur-md border-b border-slate-200/80 px-4 sm:px-6 flex items-center justify-between gap-4">
                <div class="flex items-center gap-3 min-w-0">
                    <button type="button" @click="mobileOpen = true" class="lg:hidden h-9 w-9 inline-flex items-center justify-center rounded-xl border border-slate-200 text-slate-600 hover:bg-slate-100">☰</button>
                    <div class="truncate">
                        <h1 class="text-base sm:text-lg font-bold text-slate-900 truncate">@yield('page_title', 'Dashboard Inventory')</h1>
                        <p class="hidden sm:block text-xs text-slate-500 truncate">@yield('page_subtitle', 'Marketing · Multi Gudang · Multi Produksi')</p>
                    </div>
                </div>

                <div class="flex items-center gap-2 sm:gap-3">
                    <form method="GET" action="{{ $globalSearchUrl }}" class="hidden md:flex items-center bg-slate-100 rounded-xl px-3 py-1.5 border border-slate-200/70 focus-within:border-indigo-500 focus-within:ring-2 focus-within:ring-indigo-500/20 transition">
                        <span class="text-slate-400 text-xs mr-2">⌕</span>
                        <input type="text" name="q" value="{{ request('q', '') }}" autocomplete="off" placeholder="Cari SO, WO, SKU, No. BC..." class="bg-transparent text-xs text-slate-700 placeholder-slate-400 focus:outline-none w-48">
                    </form>

                    <div class="relative shrink-0" x-data="{ open: false }" @click.outside="open = false">
                        <button
                            type="button"
                            @click="open = !open; if (open && unreadUrl) pollNotifications({ force: true });"
                            class="relative inline-flex h-9 w-9 shrink-0 items-center justify-center rounded-xl border border-slate-200 bg-white text-slate-700 hover:bg-slate-50 transition"
                            aria-label="Notifikasi"
                            title="Notifikasi Workflow"
                        >
                            <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" class="block h-[18px] w-[18px] shrink-0 overflow-visible" :class="unreadCount > 0 ? 'text-indigo-600' : 'text-slate-600'" aria-hidden="true">
                                <path d="M6 8a6 6 0 0 1 12 0c0 7 3 9 3 9H3s3-2 3-9" />
                                <path d="M10.3 21a1.94 1.94 0 0 0 3.4 0" />
                            </svg>
                            <span x-cloak x-show="unreadCount > 0" class="absolute -top-1 -right-1 flex h-[18px] min-w-[18px] items-center justify-center rounded-full bg-rose-600 px-1 text-[10px] font-bold leading-none text-white shadow-sm" x-text="unreadCount > 99 ? '99+' : unreadCount"></span>
                        </button>

                        <div
                            x-cloak
                            x-show="open"
                            x-transition:enter="transition ease-out duration-150"
                            x-transition:enter-start="opacity-0 scale-95 -translate-y-1"
                            x-transition:enter-end="opacity-100 scale-100 translate-y-0"
                            x-transition:leave="transition ease-in duration-100"
                            x-transition:leave-start="opacity-100 scale-100"
                            x-transition:leave-end="opacity-0 scale-95"
                            class="absolute right-0 mt-2 w-80 max-w-[92vw] rounded-2xl border border-slate-200 bg-white shadow-xl overflow-hidden z-50"
                        >
                            <div class="px-4 py-3 border-b border-slate-100 flex items-center justify-between gap-2 bg-slate-50">
                                <div class="flex items-center gap-2">
                                    <span class="text-xs font-bold text-slate-800">Notifikasi Workflow</span>
                                    <span class="px-1.5 py-0.5 rounded-full bg-indigo-100 text-indigo-700 text-[10px] font-bold" x-text="unreadCount"></span>
                                </div>
                                <button type="button" x-show="unreadCount > 0 && markAllReadUrl" :disabled="markingAllRead" @click="markAllRead()" class="text-[11px] font-semibold text-indigo-600 hover:text-indigo-800 disabled:opacity-50">Tandai dibaca</button>
                            </div>
                            <div class="max-h-80 overflow-y-auto divide-y divide-slate-100">
                                <template x-if="notifications.length === 0">
                                    <p class="p-5 text-xs text-slate-400 text-center">Belum ada notifikasi untuk akun Anda.</p>
                                </template>
                                <template x-for="(item, idx) in notifications" :key="itemKey(item, idx, 'hd')">
                                    <button type="button" @click="markRead(item)" class="w-full text-left px-4 py-3 hover:bg-slate-50 transition flex items-start gap-2.5" :class="!item.read_at && 'bg-indigo-50/40'">
                                        <span class="mt-1.5 h-2 w-2 rounded-full shrink-0" :class="item.read_at ? 'bg-slate-300' : (item.severity === 'danger' ? 'bg-rose-600' : item.severity === 'warning' ? 'bg-amber-500' : item.severity === 'success' ? 'bg-emerald-500' : 'bg-indigo-600')"></span>
                                        <div class="min-w-0 flex-1">
                                            <div class="flex items-center justify-between gap-2">
                                                <p class="text-xs font-semibold text-slate-800 truncate" x-text="item.title"></p>
                                                <span x-show="item.module" class="px-1.5 py-0.5 rounded bg-slate-100 text-slate-600 text-[9px] font-mono uppercase shrink-0" x-text="item.module"></span>
                                            </div>
                                            <p class="text-[11px] text-slate-500 line-clamp-2 mt-0.5" x-text="item.message"></p>
                                            <p class="text-[10px] text-slate-400 font-mono mt-1" x-text="item.created_at || ''"></p>
                                        </div>
                                    </button>
                                </template>
                            </div>
                            @if (\Illuminate\Support\Facades\Route::has('alerts.index'))
                                <div class="px-4 py-2.5 border-t border-slate-100 bg-slate-50 text-center">
                                    <a href="{{ route('alerts.index') }}" class="text-xs font-semibold text-indigo-600 hover:text-indigo-800">Lihat Semua Notifikasi</a>
                                </div>
                            @endif
                        </div>
                    </div>

                    @if ($hasAuthUser && \Illuminate\Support\Facades\Route::has('logout'))
                        <form action="{{ $logoutUrl }}" method="POST" @submit="loggingOut = true">
                            @csrf
                            <button type="submit" :disabled="loggingOut" class="h-9 px-3 rounded-xl border border-slate-200 bg-white hover:bg-rose-50 hover:border-rose-200 hover:text-rose-700 text-slate-600 text-xs font-semibold inline-flex items-center gap-1.5 transition disabled:opacity-60" title="Logout">
                                <span class="hidden sm:inline" x-text="loggingOut ? 'Keluar...' : 'Logout'"></span>
                            </button>
                        </form>
                    @endif
                </div>
            </header>

            {{-- Scrollable Page Content --}}
            <main class="flex-1 min-h-0 overflow-y-auto overscroll-contain p-4 sm:p-6">
                <div class="max-w-[1600px] w-full mx-auto">
                    @yield('content')
                </div>
            </main>
        </div>
    </div>

    <script>
        function inventoryShell(config) {
            return {
                mobileOpen: false,
                sidebarCollapsed: localStorage.getItem('inv_sidebar_collapsed') === '1',
                modalLocked: false,
                loggingOut: false,
                navCanScrollUp: false,
                navCanScrollDown: false,
                unreadUrl: config.unreadUrl || '',
                markReadBaseUrl: (config.markReadBaseUrl || '').replace(/\/+$/, ''),
                markAllReadUrl: config.markAllReadUrl || '',
                lineWipFeedUrl: config.lineWipFeedUrl || '',
                qcFeedUrl: config.qcFeedUrl || '',
                fgPutawayFeedUrl: config.fgPutawayFeedUrl || '',
                packingFeedUrl: config.packingFeedUrl || '',
                deliveryFeedUrl: config.deliveryFeedUrl || '',
                bcOutboundFeedUrl: config.bcOutboundFeedUrl || '',
                purchasingPrRoutes: @js($purchasingPrActionRoutes),
                unreadCount: Number(config.initialUnread || 0),
                approvalCount: Number(config.initialApprovalCount || 0),
                activeWoCount: Number(config.initialActiveWoCount || 0),
                pendingQcCount: Number(config.initialPendingQcCount || 0),
                fgPutawayCount: Number(config.initialFgPutawayCount || 0),
                packingCount: Number(config.initialPackingCount || 0),
                deliveryCount: Number(config.initialDeliveryCount || 0),
                bcOutboundCount: Number(config.initialBcOutboundCount || 0),
                notifications: Array.isArray(config.initialItems) ? config.initialItems : [],
                toast: { show: false, title: '', message: '', severity: 'info' },
                pollIntervalMs: config.pollIntervalMs || 5000,
                pollTimer: null,
                isPolling: false,
                markingAllRead: false,
                _inFlight: false,
                _pollAbort: null,
                _toastTimer: null,
                _seenToastIds: new Set(),
                _initialHydrated: false,
                _broadcastChannel: null,

                itemKey(item, idx, prefix) {
                    const id = item?.id ?? item?.uuid ?? idx;
                    return `${prefix}-${id}-${idx}`;
                },
                isSafeUrl(url) {
                    if (!url || typeof url !== 'string') return false;
                    const trimmed = url.trim();
                    if (trimmed.startsWith('/')) return true;
                    try {
                        const parsed = new URL(trimmed, window.location.origin);
                        return parsed.origin === window.location.origin;
                    } catch (_) {
                        return false;
                    }
                },
                refreshAllFeeds() {
                    this.pollNotifications({ force: true });
                    this.pollLineWipCount();
                    this.pollQcCount();
                    this.pollFgPutawayCount();
                    this.pollPackingCount();
                    this.pollDeliveryCount();
                    this.pollBcOutboundCount();
                },
                init() {
                    if ('BroadcastChannel' in window) {
                        this._broadcastChannel = new BroadcastChannel('inv_alerts_channel');
                        this._broadcastChannel.onmessage = (event) => {
                            if (event.data?.type === 'refresh') {
                                this.refreshAllFeeds();
                                if (event.data?.toast?.title) {
                                    this.notify(
                                        event.data.toast.title,
                                        event.data.toast.message || '',
                                        event.data.toast.severity || 'info'
                                    );
                                }
                            }
                        };
                    }
                    if (config.flashToast?.title) {
                        this.notify(config.flashToast.title, config.flashToast.message || '', config.flashToast.severity || 'success');
                        this._broadcastChannel?.postMessage({ type: 'refresh', toast: config.flashToast });
                    }
                    this.$nextTick(() => this.updateNavScrollState());
                    window.addEventListener('resize', () => this.updateNavScrollState());
                    window.addEventListener('inv-modal-toggle', (e) => {
                        this.modalLocked = Boolean(e.detail?.open);
                        document.documentElement.classList.toggle('overflow-hidden', this.modalLocked);
                        document.body.classList.toggle('overflow-hidden', this.modalLocked);
                    });
                    window.addEventListener('inv-alerts-refresh', () => {
                        this.refreshAllFeeds();
                        this._broadcastChannel?.postMessage({ type: 'refresh' });
                    });
                    document.addEventListener('visibilitychange', () => {
                        if (document.hidden) this.stopPolling();
                        else {
                            this.refreshAllFeeds();
                            this.startPolling();
                        }
                    });
                    window.addEventListener('online', () => {
                        this.refreshAllFeeds();
                    });
                    window.addEventListener('beforeunload', () => { this.stopPolling(); this._broadcastChannel?.close(); });
                    this.refreshAllFeeds();
                    if (this.unreadUrl || this.lineWipFeedUrl || this.qcFeedUrl || this.fgPutawayFeedUrl || this.packingFeedUrl || this.deliveryFeedUrl || this.bcOutboundFeedUrl) {
                        this.startPolling();
                    }
                },
                startPolling() {
                    this.stopPolling();
                    if ((!this.unreadUrl && !this.lineWipFeedUrl && !this.qcFeedUrl && !this.fgPutawayFeedUrl && !this.packingFeedUrl && !this.deliveryFeedUrl && !this.bcOutboundFeedUrl) || document.hidden) return;
                    this.pollTimer = setInterval(() => {
                        if (this.unreadUrl) this.pollNotifications();
                        if (this.lineWipFeedUrl) this.pollLineWipCount();
                        if (this.qcFeedUrl) this.pollQcCount();
                        if (this.fgPutawayFeedUrl) this.pollFgPutawayCount();
                        if (this.packingFeedUrl) this.pollPackingCount();
                        if (this.deliveryFeedUrl) this.pollDeliveryCount();
                        if (this.bcOutboundFeedUrl) this.pollBcOutboundCount();
                    }, this.pollIntervalMs);
                },
                stopPolling() {
                    if (this.pollTimer) { clearInterval(this.pollTimer); this.pollTimer = null; }
                    if (this._pollAbort) { this._pollAbort.abort(); this._pollAbort = null; }
                },
                updateNavScrollState() {
                    const nav = this.$refs.sidebarNav;
                    if (!nav) return;
                    this.navCanScrollUp = nav.scrollTop > 4;
                    this.navCanScrollDown = nav.scrollTop + nav.clientHeight < nav.scrollHeight - 4;
                },
                scrollNav(direction) {
                    const nav = this.$refs.sidebarNav;
                    if (!nav) return;
                    nav.scrollBy({ top: direction === 'up' ? -220 : 220, behavior: 'smooth' });
                },
                toggleCollapse() {
                    this.sidebarCollapsed = !this.sidebarCollapsed;
                    localStorage.setItem('inv_sidebar_collapsed', this.sidebarCollapsed ? '1' : '0');
                    this.$nextTick(() => this.updateNavScrollState());
                },
                notify(title, message, severity = 'info') {
                    this.toast = { show: true, title, message, severity };
                    clearTimeout(this._toastTimer);
                    this._toastTimer = setTimeout(() => { this.toast.show = false; }, 4500);
                },
                async pollLineWipCount() {
                    if (!this.lineWipFeedUrl || document.hidden) return;
                    try {
                        const sep = this.lineWipFeedUrl.includes('?') ? '&' : '?';
                        const res = await fetch(`${this.lineWipFeedUrl}${sep}_t=${Date.now()}`, {
                            headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                            credentials: 'same-origin',
                            cache: 'no-store',
                        });
                        if (!res.ok) return;
                        const data = await res.json();
                        if (typeof data.active_wo_count === 'number') {
                            this.activeWoCount = data.active_wo_count;
                        }
                    } catch (_) {}
                },
                async pollQcCount() {
                    if (!this.qcFeedUrl || document.hidden) return;
                    try {
                        const sep = this.qcFeedUrl.includes('?') ? '&' : '?';
                        const res = await fetch(`${this.qcFeedUrl}${sep}_t=${Date.now()}`, {
                            headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                            credentials: 'same-origin',
                            cache: 'no-store',
                        });
                        if (!res.ok) return;
                        const data = await res.json();
                        const count = data.pending_qc_count ?? data.queue_count;
                        if (typeof count === 'number') {
                            this.pendingQcCount = count;
                        }
                    } catch (_) {}
                },
                async pollFgPutawayCount() {
                    if (!this.fgPutawayFeedUrl || document.hidden) return;
                    try {
                        const sep = this.fgPutawayFeedUrl.includes('?') ? '&' : '?';
                        const res = await fetch(`${this.fgPutawayFeedUrl}${sep}_t=${Date.now()}`, {
                            headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                            credentials: 'same-origin',
                            cache: 'no-store',
                        });
                        if (!res.ok) return;
                        const data = await res.json();
                        const count = data.queue_count ?? data.pending_fg_putaway_count;
                        if (typeof count === 'number') {
                            this.fgPutawayCount = count;
                        }
                    } catch (_) {}
                },
                async pollPackingCount() {
                    if (!this.packingFeedUrl || document.hidden) return;
                    try {
                        const sep = this.packingFeedUrl.includes('?') ? '&' : '?';
                        const res = await fetch(`${this.packingFeedUrl}${sep}_t=${Date.now()}`, {
                            headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                            credentials: 'same-origin',
                            cache: 'no-store',
                        });
                        if (!res.ok) return;
                        const data = await res.json();
                        const count = data.queue_count ?? data.pending_packing_count;
                        if (typeof count === 'number') {
                            this.packingCount = count;
                        }
                    } catch (_) {}
                },
                async pollDeliveryCount() {
                    if (!this.deliveryFeedUrl || document.hidden) return;
                    try {
                        const sep = this.deliveryFeedUrl.includes('?') ? '&' : '?';
                        const res = await fetch(`${this.deliveryFeedUrl}${sep}_t=${Date.now()}`, {
                            headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                            credentials: 'same-origin',
                            cache: 'no-store',
                        });
                        if (!res.ok) return;
                        const data = await res.json();
                        const count = data.queue_count ?? data.pending_delivery_count;
                        if (typeof count === 'number') {
                            this.deliveryCount = count;
                        }
                    } catch (_) {}
                },
                async pollBcOutboundCount() {
                    if (!this.bcOutboundFeedUrl || document.hidden) return;
                    try {
                        const sep = this.bcOutboundFeedUrl.includes('?') ? '&' : '?';
                        const res = await fetch(`${this.bcOutboundFeedUrl}${sep}_t=${Date.now()}`, {
                            headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                            credentials: 'same-origin',
                            cache: 'no-store',
                        });
                        if (!res.ok) return;
                        const data = await res.json();
                        const count = data.pending_bc_outbound_count ?? data.queue_count;
                        if (typeof count === 'number') {
                            this.bcOutboundCount = count;
                        }
                    } catch (_) {}
                },
                async pollNotifications({ force = false } = {}) {
                    if (!this.unreadUrl || this._inFlight) return;
                    if (!force && document.hidden) return;
                    this._inFlight = true;
                    this.isPolling = true;
                    this._pollAbort = new AbortController();
                    try {
                        const sep = this.unreadUrl.includes('?') ? '&' : '?';
                        const res = await fetch(`${this.unreadUrl}${sep}_t=${Date.now()}`, {
                            headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                            credentials: 'same-origin',
                            cache: 'no-store',
                            signal: this._pollAbort.signal,
                        });
                        if (!res.ok) return;
                        const data = await res.json();
                        const rawItems = data.items ?? data.notifications ?? data.data ?? [];
                        const items = Array.isArray(rawItems) ? rawItems : [];
                        const computedUnread = data.unread_count ?? data.unreadCount ?? data.count;
                        this.unreadCount = computedUnread !== undefined ? Number(computedUnread) : items.filter((n) => !n.read_at).length;
                        if (data.pending_approval_count !== undefined) this.approvalCount = Number(data.pending_approval_count);
                        if (typeof data.pending_qc_count === 'number') this.pendingQcCount = data.pending_qc_count;
                        if (typeof data.pending_fg_putaway_count === 'number') this.fgPutawayCount = data.pending_fg_putaway_count;
                        if (typeof data.pending_packing_count === 'number') this.packingCount = data.pending_packing_count;
                        if (typeof data.pending_delivery_count === 'number') this.deliveryCount = data.pending_delivery_count;
                        if (typeof data.pending_bc_outbound_count === 'number') this.bcOutboundCount = data.pending_bc_outbound_count;
                        this.notifications = items;
                        const toasts = Array.isArray(data.toasts) ? data.toasts : [];
                        const unseenToast = toasts.find((t) => {
                            const key = t.id ?? `${t.title}|${t.message}`;
                            if (this._seenToastIds.has(key)) return false;
                            this._seenToastIds.add(key);
                            return true;
                        });
                        if (unseenToast) this.notify(unseenToast.title, unseenToast.message || '', unseenToast.severity || 'info');
                        if (!this._initialHydrated) {
                            this.notifications.forEach((n) => this._seenToastIds.add(n.id ?? `${n.title}|${n.message}`));
                            this._initialHydrated = true;
                        }
                    } catch (_) {} finally {
                        this._inFlight = false;
                        this._pollAbort = null;
                        this.isPolling = false;
                    }
                },
                async markRead(item) {
                    const targetUrl = item?.action_url || item?.url || '';
                    const wasUnread = !item?.read_at;
                    const prevUnread = this.unreadCount;
                    const prevReadAt = item?.read_at ?? null;
                    if (wasUnread && item) { item.read_at = new Date().toISOString(); this.unreadCount = Math.max(0, this.unreadCount - 1); }
                    if (!this.markReadBaseUrl || !item?.id) {
                        if (this.isSafeUrl(targetUrl)) window.location.href = targetUrl;
                        return;
                    }
                    const token = document.querySelector('meta[name="csrf-token"]')?.content || '';
                    try {
                        const res = await fetch(`${this.markReadBaseUrl}/${encodeURIComponent(item.id)}/read`, {
                            method: 'POST',
                            headers: { 'X-CSRF-TOKEN': token, 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                            credentials: 'same-origin',
                        });
                        if (res.ok) {
                            const data = await res.json().catch(() => null);
                            if (data && typeof data.unread_count === 'number') this.unreadCount = data.unread_count;
                            this._broadcastChannel?.postMessage({ type: 'refresh' });
                        } else if (wasUnread) { item.read_at = prevReadAt; this.unreadCount = prevUnread; }
                    } catch (_) { if (wasUnread) { item.read_at = prevReadAt; this.unreadCount = prevUnread; } }
                    if (this.isSafeUrl(targetUrl)) window.location.href = targetUrl;
                },
                async markAllRead() {
                    if (!this.markAllReadUrl || this.markingAllRead) return;
                    this.markingAllRead = true;
                    const token = document.querySelector('meta[name="csrf-token"]')?.content || '';
                    try {
                        const res = await fetch(this.markAllReadUrl, {
                            method: 'POST',
                            headers: { 'X-CSRF-TOKEN': token, 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                            credentials: 'same-origin',
                        });
                        if (res.ok) {
                            const nowIso = new Date().toISOString();
                            this.notifications.forEach((n) => { n.read_at = nowIso; });
                            this.unreadCount = 0;
                            this._broadcastChannel?.postMessage({ type: 'refresh' });
                        }
                    } catch (_) {} finally { this.markingAllRead = false; }
                },
            };
        }
    </script>
    @stack('scripts')
</body>
</html>