<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" class="h-full bg-slate-50">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>@yield('title', 'IT Inventory') — {{ config('app.name', 'Kawasan Berikat ERP') }}</title>

    @php
        $hasViteManifest = file_exists(public_path('build/manifest.json')) || file_exists(public_path('hot'));
        $unreadUrl = \Illuminate\Support\Facades\Route::has('notifications.unread')
            ? route('notifications.unread', [], false)
            : '';
        $markReadBaseUrl = \Illuminate\Support\Facades\Route::has('notifications.read')
            ? url('/notifications')
            : '';
        $logoutUrl = \Illuminate\Support\Facades\Route::has('logout')
            ? route('logout')
            : '#';
        $loginUrl = \Illuminate\Support\Facades\Route::has('login')
            ? route('login')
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
</head>
<body
    class="h-dvh overflow-hidden text-slate-800 antialiased selection:bg-indigo-600 selection:text-white"
    x-data="inventoryShell({
        unreadUrl: @js($unreadUrl),
        markReadBaseUrl: @js($markReadBaseUrl),
        initialUnread: {{ $unreadNotificationsCount ?? 0 }},
        initialItems: @js($headerNotifications ?? []),
        flashToast: @js(session('toast')),
    })"
    x-init="init()"
>
    @php
        $pendingSoCount = $pendingSoCount ?? 0;
        $pendingPrCount = $pendingPrCount ?? 0;
        $pendingApprovalCount = $pendingApprovalCount ?? ($pendingSoCount + $pendingPrCount);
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
        $canPerm = function (string $code) use ($authEmployee, $hasAuthUser): bool {
            if (! $authEmployee) {
                return ! $hasAuthUser;
            }
            if (method_exists($authEmployee, 'hasRole') && $authEmployee->hasRole('SUPER_ADMIN')) {
                return true;
            }
            if (method_exists($authEmployee, 'hasPermission')) {
                if ($authEmployee->hasPermission($code)) {
                    return true;
                }
                if (str_contains($code, '.')) {
                    $module = explode('.', $code, 2)[0];
                    if ($authEmployee->hasPermission($module . '.all')) {
                        return true;
                    }
                }
            }

            return false;
        };

        $canMenuSo = $canPerm('menu.sales_order.view') || $canPerm('sales_order.view');
        $canMenuPr = $canPerm('menu.pr.view') || $canPerm('pr.view');
        $canMenuPo = $canPerm('menu.po.view') || $canPerm('po.view');
        $canMenuPpic = $canPerm('menu.ppic.view') || $canPerm('ppic.view');
        $canMenuQc = $canPerm('menu.qc.view') || $canPerm('qc.view');
        $canMenuMaster = $canPerm('menu.master.view') || $canPerm('master.view');
        $canMenuCurrencies = $canPerm('menu.currencies.view') || $canPerm('currencies.view') || $canMenuMaster;
        $canMenuDept = $canPerm('menu.departments.view') || $canPerm('departments.view');
        $canMenuEmp = $canPerm('menu.employees.view') || $canPerm('employees.view');
        $canMenuRoles = $canPerm('menu.roles.view') || $canPerm('roles.view');
        $canApproveSoCreate = $canPerm('sales_order.create.approve');
        $canApproveAny = $canApproveSoCreate
            || $canPerm('sales_order.approve')
            || $canPerm('pr.approve')
            || $canPerm('po.approve')
            || $canPerm('qc.approve');

        $isItemBomProdOpen = request()->is(
            'master/units*',
            'master/item-categories*',
            'master/items*',
            'master/boms*',
            'master/work-centers*',
            'master/qc-parameters*',
            'master/currencies*'
        );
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
        <span class="mt-0.5 h-2.5 w-2.5 rounded-full bg-emerald-400 shrink-0"></span>
        <div class="flex-1 text-sm">
            <p class="font-semibold" x-text="toast.title"></p>
            <p class="text-slate-300 text-xs mt-0.5" x-text="toast.message"></p>
        </div>
        <button @click="toast.show = false" class="text-slate-400 hover:text-white text-xs">✕</button>
    </div>

    <div
        class="h-full flex overflow-hidden transition-[filter] duration-200 ease-out"
        :class="modalLocked && 'blur-[2px]'"
    >
        {{-- Mobile Backdrop --}}
        <div
            x-cloak
            x-show="mobileOpen"
            x-transition.opacity.duration.200ms
            @click="mobileOpen = false"
            class="fixed inset-0 z-40 bg-slate-950/60 backdrop-blur-sm lg:hidden"
        ></div>

        {{-- Sidebar (Sticky Header & Footer, Scrollable Nav) --}}
        <aside
            :class="[
                mobileOpen ? 'translate-x-0' : '-translate-x-full lg:translate-x-0',
                sidebarCollapsed ? 'lg:w-20' : 'lg:w-72'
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
                    @click="toggleCollapse()"
                    class="hidden lg:inline-flex h-8 w-8 items-center justify-center rounded-lg text-slate-400 hover:text-white hover:bg-slate-800/80 transition"
                    title="Toggle Sidebar"
                >
                    <svg class="w-4 h-4 transition-transform duration-300" :class="sidebarCollapsed && 'rotate-180'" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 19l-7-7 7-7"/>
                    </svg>
                </button>
                <button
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
                <a
                    href="{{ $dashboardUrl }}"
                    class="flex items-center gap-3 px-3 py-2.5 rounded-xl transition-all duration-150 {{ $isDashboardActive ? 'bg-indigo-600 text-white shadow-md shadow-indigo-600/30 font-medium' : 'text-slate-300 hover:bg-slate-800/70 hover:text-white' }}"
                >
                    <span class="w-5 text-center">◈</span>
                    <span x-show="!sidebarCollapsed" class="truncate">Dashboard</span>
                </a>

                {{-- Group 1: Marketing & SO --}}
                @if ($canMenuSo)
                <div class="pt-2" x-data="{ open: {{ request()->is('marketing*', 'sales-orders*') ? 'true' : 'false' }} }">
                    <button
                        @click="sidebarCollapsed ? toggleCollapse() : (open = !open)"
                        class="w-full flex items-center justify-between px-3 py-2 rounded-xl text-slate-300 hover:bg-slate-800/60 hover:text-white transition"
                    >
                        <span class="flex items-center gap-3">
                            <span class="w-5 text-center text-cyan-400">◎</span>
                            <span x-show="!sidebarCollapsed" class="font-medium">Marketing & SO</span>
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
                        <a href="#" class="flex items-center justify-between px-3 py-1.5 rounded-lg text-slate-400 hover:text-white hover:bg-slate-800/50 transition">
                            <span>Sales Order (SO)</span>
                            @if($canApproveSoCreate)
                                <span class="px-1.5 py-0.5 text-[9px] font-semibold rounded bg-emerald-500/20 text-emerald-300">APV SO</span>
                            @endif
                        </a>
                        <a href="{{ \Illuminate\Support\Facades\Route::has('master.boms.index') ? route('master.boms.index') : '#' }}" class="block px-3 py-1.5 rounded-lg text-slate-400 hover:text-white hover:bg-slate-800/50 transition">Master BOM & Spec</a>
                    </div>
                </div>
                @endif

                {{-- Group 2: PPIC & Pengadaan --}}
                @if ($canMenuPr || $canMenuPo || $canMenuPpic)
                <div x-data="{ open: {{ request()->is('ppic*', 'procurement*') ? 'true' : 'false' }} }">
                    <button
                        @click="sidebarCollapsed ? toggleCollapse() : (open = !open)"
                        class="w-full flex items-center justify-between px-3 py-2 rounded-xl text-slate-300 hover:bg-slate-800/60 hover:text-white transition"
                    >
                        <span class="flex items-center gap-3">
                            <span class="w-5 text-center text-indigo-400">◫</span>
                            <span x-show="!sidebarCollapsed" class="font-medium">PPIC & Pengadaan</span>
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
                        @if ($canMenuPpic)
                            <a href="#" class="block px-3 py-1.5 rounded-lg text-slate-400 hover:text-white hover:bg-slate-800/50 transition">Cek Stok & Reservasi</a>
                        @endif
                        @if ($canMenuPr)
                            <a href="#" class="block px-3 py-1.5 rounded-lg text-slate-400 hover:text-white hover:bg-slate-800/50 transition">Purchase Requisition</a>
                        @endif
                        @if ($canMenuPo)
                            <a href="#" class="block px-3 py-1.5 rounded-lg text-slate-400 hover:text-white hover:bg-slate-800/50 transition">Purchase Order & GRN</a>
                        @endif
                    </div>
                </div>
                @endif

                {{-- Group 3: Multi Gudang --}}
                @if ($canMenuPpic || $canMenuPo)
                <div x-data="{ open: {{ request()->is('warehouses*', 'transfers*', 'opname*') ? 'true' : 'false' }} }">
                    <button
                        @click="sidebarCollapsed ? toggleCollapse() : (open = !open)"
                        class="w-full flex items-center justify-between px-3 py-2 rounded-xl text-slate-300 hover:bg-slate-800/60 hover:text-white transition"
                    >
                        <span class="flex items-center gap-3">
                            <span class="w-5 text-center text-emerald-400">▣</span>
                            <span x-show="!sidebarCollapsed" class="font-medium">Multi Gudang</span>
                        </span>
                        <span x-show="!sidebarCollapsed" class="flex items-center gap-2">
                            @if($activeTransferCount > 0)
                                <span class="px-1.5 py-0.5 text-[10px] font-semibold rounded-full bg-emerald-500/20 text-emerald-300">{{ $activeTransferCount }}</span>
                            @endif
                            <svg class="w-4 h-4 transition-transform duration-200" :class="open && 'rotate-90'" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5l7 7-7 7"/>
                            </svg>
                        </span>
                    </button>
                    <div x-show="open && !sidebarCollapsed" x-collapse class="mt-1 ml-8 space-y-1">
                        <a href="#" class="block px-3 py-1.5 rounded-lg text-slate-400 hover:text-white hover:bg-slate-800/50 transition">Stok per Gudang & BC</a>
                        <a href="#" class="block px-3 py-1.5 rounded-lg text-slate-400 hover:text-white hover:bg-slate-800/50 transition">Transfer Antar Gudang</a>
                        <a href="#" class="block px-3 py-1.5 rounded-lg text-slate-400 hover:text-white hover:bg-slate-800/50 transition">Stock Opname</a>
                    </div>
                </div>
                @endif

                {{-- Group 4: Multi Produksi & FG --}}
                @if ($canMenuPpic || $canMenuQc)
                <div x-data="{ open: {{ request()->is('production*', 'qc*', 'fg*', 'deliveries*') ? 'true' : 'false' }} }">
                    <button
                        @click="sidebarCollapsed ? toggleCollapse() : (open = !open)"
                        class="w-full flex items-center justify-between px-3 py-2 rounded-xl text-slate-300 hover:bg-slate-800/60 hover:text-white transition"
                    >
                        <span class="flex items-center gap-3">
                            <span class="w-5 text-center text-fuchsia-400">⚙</span>
                            <span x-show="!sidebarCollapsed" class="font-medium">Multi Produksi & FG</span>
                        </span>
                        <span x-show="!sidebarCollapsed" class="flex items-center gap-2">
                            @if($activeWoCount > 0)
                                <span class="px-1.5 py-0.5 text-[10px] font-semibold rounded-full bg-fuchsia-500/20 text-fuchsia-300">{{ $activeWoCount }}</span>
                            @endif
                            <svg class="w-4 h-4 transition-transform duration-200" :class="open && 'rotate-90'" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5l7 7-7 7"/>
                            </svg>
                        </span>
                    </button>
                    <div x-show="open && !sidebarCollapsed" x-collapse class="mt-1 ml-8 space-y-1">
                        @if ($canMenuPpic)
                            <a href="#" class="block px-3 py-1.5 rounded-lg text-slate-400 hover:text-white hover:bg-slate-800/50 transition">Work Order & WIP</a>
                        @endif
                        @if ($canMenuQc)
                            <a href="#" class="block px-3 py-1.5 rounded-lg text-slate-400 hover:text-white hover:bg-slate-800/50 transition">QC & Reject/Scrap</a>
                        @endif
                        @if ($canMenuPpic)
                            <a href="#" class="block px-3 py-1.5 rounded-lg text-slate-400 hover:text-white hover:bg-slate-800/50 transition">FG Putaway & Picking</a>
                            <a href="#" class="block px-3 py-1.5 rounded-lg text-slate-400 hover:text-white hover:bg-slate-800/50 transition">Delivery & BC Keluar</a>
                        @endif
                    </div>
                </div>
                @endif

                {{-- Group Master Data --}}
                @if ($canMenuMaster || $canMenuCurrencies || $canMenuDept || $canMenuEmp || $canMenuRoles || $canMenuPpic || $canMenuQc)
                <div x-data="{ open: {{ (request()->is('master*') || $isItemBomProdOpen) ? 'true' : 'false' }} }">
                    <button
                        @click="sidebarCollapsed ? toggleCollapse() : (open = !open)"
                        class="w-full flex items-center justify-between px-3 py-2 rounded-xl text-slate-300 hover:bg-slate-800/60 hover:text-white transition"
                    >
                        <span class="flex items-center gap-3">
                            <span class="w-5 text-center text-sky-400">❖</span>
                            <span x-show="!sidebarCollapsed" class="font-medium">Master Data</span>
                        </span>
                        <svg x-show="!sidebarCollapsed" class="w-4 h-4 transition-transform duration-200" :class="open && 'rotate-90'" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5l7 7-7 7"/>
                        </svg>
                    </button>
                    <div x-show="open && !sidebarCollapsed" x-collapse class="mt-1 ml-4 space-y-1">
                        @if ($canMenuDept)
                        <a
                            href="{{ \Illuminate\Support\Facades\Route::has('master.departments.index') ? route('master.departments.index') : '#' }}"
                            class="flex items-start gap-2 px-2.5 py-1.5 rounded-lg transition {{ request()->is('master/departments*') ? 'text-white bg-slate-800/80 font-medium' : 'text-slate-400 hover:text-white hover:bg-slate-800/50' }}"
                        >
                            <svg class="w-4 h-4 mt-0.5 shrink-0 text-sky-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M17 20h5v-2a3 3 0 00-5.356-1.857M17 20H7m10 0v-2c0-.656-.126-1.283-.356-1.857M7 20H2v-2a3 3 0 015.356-1.857M7 20v-2c0-.656.126-1.283.356-1.857m0 0a5.002 5.002 0 019.288 0M15 7a3 3 0 11-6 0 3 3 0 016 0z"/>
                            </svg>
                            <span class="leading-snug">Departemen & Level Jabatan</span>
                        </a>
                        @endif
                        @if ($canMenuEmp)
                        <a
                            href="{{ \Illuminate\Support\Facades\Route::has('master.employees.index') ? route('master.employees.index') : '#' }}"
                            class="flex items-start gap-2 px-2.5 py-1.5 rounded-lg transition {{ request()->is('master/employees*') ? 'text-white bg-slate-800/80 font-medium' : 'text-slate-400 hover:text-white hover:bg-slate-800/50' }}"
                        >
                            <svg class="w-4 h-4 mt-0.5 shrink-0 text-emerald-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M5.121 17.804A13.937 13.937 0 0112 16c2.5 0 4.847.655 6.879 1.804M15 10a3 3 0 11-6 0 3 3 0 016 0zm6 2a9 9 0 11-18 0 9 9 0 0118 0z"/>
                            </svg>
                            <span class="leading-snug">Karyawan</span>
                        </a>
                        @endif
                        @if ($canMenuRoles)
                        <a
                            href="{{ \Illuminate\Support\Facades\Route::has('master.roles.index') ? route('master.roles.index') : '#' }}"
                            class="flex items-start gap-2 px-2.5 py-1.5 rounded-lg transition {{ request()->is('master/roles*') ? 'text-white bg-slate-800/80 font-medium' : 'text-slate-400 hover:text-white hover:bg-slate-800/50' }}"
                        >
                            <svg class="w-4 h-4 mt-0.5 shrink-0 text-cyan-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M9 12l2 2 4-4m5.618-4.016A11.955 11.955 0 0112 2.944a11.955 11.955 0 01-8.618 3.04A12.02 12.02 0 003 9c0 5.591 3.824 10.29 9 11.622 5.176-1.332 9-6.03 9-11.622 0-1.042-.133-2.052-.382-3.016z"/>
                            </svg>
                            <span class="leading-snug">Hak Akses Role</span>
                        </a>
                        @endif

                        {{-- Sub-grup: Item, BOM & Produksi di dalam Master Data --}}
                        @if ($canMenuMaster || $canMenuCurrencies || $canMenuPpic || $canMenuQc)
                        <div class="pt-1.5 mt-1.5 border-t border-slate-800/70 space-y-0.5">
                            <p class="px-2.5 py-1 text-[10px] font-bold uppercase tracking-wider text-slate-500">Item, BOM & Produksi</p>

                            @if ($canMenuMaster || $canMenuPpic)
                            <a
                                href="{{ \Illuminate\Support\Facades\Route::has('master.units.index') ? route('master.units.index') : '#' }}"
                                title="Satuan (UOM)"
                                class="flex items-center gap-2.5 px-2.5 py-1.5 rounded-lg transition {{ request()->is('master/units*') ? 'text-white bg-slate-800/80 font-medium' : 'text-slate-400 hover:text-white hover:bg-slate-800/50' }}"
                            >
                                <svg class="w-4 h-4 shrink-0 text-slate-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M3 6h18M6 6v12m4-12v6m4-6v12m4-12v6M3 18h18"/>
                                </svg>
                                <span class="truncate">Satuan (UOM)</span>
                            </a>
                            <a
                                href="{{ \Illuminate\Support\Facades\Route::has('master.item-categories.index') ? route('master.item-categories.index') : '#' }}"
                                title="Kategori Item"
                                class="flex items-center gap-2.5 px-2.5 py-1.5 rounded-lg transition {{ request()->is('master/item-categories*') ? 'text-white bg-slate-800/80 font-medium' : 'text-slate-400 hover:text-white hover:bg-slate-800/50' }}"
                            >
                                <svg class="w-4 h-4 shrink-0 text-cyan-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M7 7h.01M7 3h5c.512 0 1.024.195 1.414.586l7 7a2 2 0 010 2.828l-7 7a2 2 0 01-2.828 0l-7-7A1.994 1.994 0 013 12V7a4 4 0 014-4z"/>
                                </svg>
                                <span class="truncate">Kategori Item</span>
                            </a>
                            <a
                                href="{{ \Illuminate\Support\Facades\Route::has('master.items.index') ? route('master.items.index') : '#' }}"
                                title="Master Item / SKU"
                                class="flex items-center gap-2.5 px-2.5 py-1.5 rounded-lg transition {{ request()->is('master/items*') ? 'text-white bg-slate-800/80 font-medium' : 'text-slate-400 hover:text-white hover:bg-slate-800/50' }}"
                            >
                                <svg class="w-4 h-4 shrink-0 text-indigo-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M20 7l-8-4-8 4m16 0l-8 4m8-4v10l-8 4m0-10L4 7m8 4v10M4 7v10l8 4"/>
                                </svg>
                                <span class="truncate">Master Item / SKU</span>
                            </a>
                            <a
                                href="{{ \Illuminate\Support\Facades\Route::has('master.boms.index') ? route('master.boms.index') : '#' }}"
                                title="Bill of Materials (BOM)"
                                class="flex items-center gap-2.5 px-2.5 py-1.5 rounded-lg transition {{ request()->is('master/boms*') ? 'text-white bg-slate-800/80 font-medium' : 'text-slate-400 hover:text-white hover:bg-slate-800/50' }}"
                            >
                                <svg class="w-4 h-4 shrink-0 text-emerald-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2m-6 9l2 2 4-4"/>
                                </svg>
                                <span class="truncate">Bill of Materials (BOM)</span>
                            </a>
                            <a
                                href="{{ \Illuminate\Support\Facades\Route::has('master.work-centers.index') ? route('master.work-centers.index') : '#' }}"
                                title="Work Center / Lini"
                                class="flex items-center gap-2.5 px-2.5 py-1.5 rounded-lg transition {{ request()->is('master/work-centers*') ? 'text-white bg-slate-800/80 font-medium' : 'text-slate-400 hover:text-white hover:bg-slate-800/50' }}"
                            >
                                <svg class="w-4 h-4 shrink-0 text-fuchsia-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M10.325 4.317c.426-1.756 2.924-1.756 3.35 0a1.724 1.724 0 002.573 1.066c1.543-.94 3.31.826 2.37 2.37a1.724 1.724 0 001.065 2.572c1.756.426 1.756 2.924 0 3.35a1.724 1.724 0 00-1.066 2.573c.94 1.543-.826 3.31-2.37 2.37a1.724 1.724 0 00-2.572 1.065c-.426 1.756-2.924 1.756-3.35 0a1.724 1.724 0 00-2.573-1.066c-1.543.94-3.31-.826-2.37-2.37a1.724 1.724 0 00-1.065-2.572c-1.756-.426-1.756-2.924 0-3.35a1.724 1.724 0 001.066-2.573c-.94-1.543.826-3.31 2.37-2.37.996.608 2.296.07 2.572-1.065z"/><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"/>
                                </svg>
                                <span class="truncate">Work Center / Lini</span>
                            </a>
                            @endif

                            @if ($canMenuCurrencies || $canMenuPpic)
                            <a
                                href="{{ \Illuminate\Support\Facades\Route::has('master.currencies.index') ? route('master.currencies.index') : '#' }}"
                                title="Currency"
                                class="flex items-center gap-2.5 px-2.5 py-1.5 rounded-lg transition {{ request()->is('master/currencies*') ? 'text-white bg-slate-800/80 font-medium' : 'text-slate-400 hover:text-white hover:bg-slate-800/50' }}"
                            >
                                <svg class="w-4 h-4 shrink-0 text-amber-300" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M12 8c-1.657 0-3 .895-3 2s1.343 2 3 2 3 .895 3 2-1.343 2-3 2m0-8c1.11 0 2.08.402 2.599 1M12 8V7m0 1v8m0 0v1m0-1c-1.11 0-2.08-.402-2.599-1M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/>
                                </svg>
                                <span class="truncate">Currency</span>
                            </a>
                            @endif

                            @if ($canMenuMaster || $canMenuQc)
                            <a
                                href="{{ \Illuminate\Support\Facades\Route::has('master.qc-parameters.index') ? route('master.qc-parameters.index') : '#' }}"
                                title="Standar QC"
                                class="flex items-center gap-2.5 px-2.5 py-1.5 rounded-lg transition {{ request()->is('master/qc-parameters*') ? 'text-white bg-slate-800/80 font-medium' : 'text-slate-400 hover:text-white hover:bg-slate-800/50' }}"
                            >
                                <svg class="w-4 h-4 shrink-0 text-amber-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"/>
                                </svg>
                                <span class="truncate">Standar QC</span>
                            </a>
                            @endif
                        </div>
                        @endif
                    </div>
                </div>
                @endif

                {{-- Approval Center --}}
                @if ($canApproveAny)
                <div class="pt-2 border-t border-slate-800/80">
                    <a
                        href="#"
                        class="flex items-center justify-between px-3 py-2.5 rounded-xl text-slate-300 hover:bg-slate-800/70 hover:text-white transition"
                    >
                        <span class="flex items-center gap-3">
                            <span class="w-5 text-center text-amber-400">✓</span>
                            <span x-show="!sidebarCollapsed" class="font-medium">Approval Center</span>
                        </span>
                        @if($pendingApprovalCount > 0)
                            <span x-show="!sidebarCollapsed" class="px-2 py-0.5 text-xs font-semibold rounded-full bg-rose-500 text-white">
                                {{ $pendingApprovalCount }}
                            </span>
                        @endif
                    </a>
                </div>
                @endif
            </nav>

            {{-- Sticky Footer User & Logout (Selalu Terlihat) --}}
            <div class="relative p-3 border-t border-slate-800/80 bg-slate-950/95 shrink-0 space-y-2">
                <div
                    x-cloak
                    x-show="navCanScrollDown && !sidebarCollapsed"
                    class="pointer-events-none -mt-9 mb-1 flex items-center justify-between px-2 py-1 rounded-lg bg-gradient-to-t from-slate-950 via-slate-950/90 to-transparent text-[10px] text-slate-400"
                >
                    <span>Menu di bawah</span>
                    <button
                        type="button"
                        @click="scrollNav('down')"
                        class="pointer-events-auto inline-flex items-center gap-1 px-1.5 py-0.5 rounded bg-slate-800/90 text-slate-200 hover:text-white"
                    >
                        <span>↓</span>
                    </button>
                </div>

                <div class="flex items-center gap-2.5 px-2.5 py-2 rounded-xl bg-slate-900/90 border border-slate-800/70">
                    <div class="h-8 w-8 rounded-full bg-indigo-500/20 text-indigo-300 flex items-center justify-center text-xs font-bold shrink-0">
                        {{ $authEmployee?->department?->code ?? ($hasAuthUser ? strtoupper(substr($authUser->name ?? 'US', 0, 2)) : 'DEV') }}
                    </div>
                    <div x-show="!sidebarCollapsed" class="min-w-0 flex-1">
                        <p class="text-xs font-semibold text-white truncate">
                            {{ $authEmployee?->name ?? ($authUser?->name ?? 'Dev Mode (No Login)') }}
                        </p>
                        <p class="text-[11px] text-slate-400 truncate">
                            {{ $authEmployee?->jobLevel?->code ? ($authEmployee->department?->code . ' · ' . $authEmployee->jobLevel->code) : 'PPIC & Multi Gudang' }}
                        </p>
                    </div>
                    @if ($hasAuthUser && \Illuminate\Support\Facades\Route::has('logout'))
                        <form
                            action="{{ $logoutUrl }}"
                            method="POST"
                            class="shrink-0"
                            @submit="loggingOut = true"
                        >
                            @csrf
                            <button
                                type="submit"
                                :disabled="loggingOut"
                                title="Keluar dari Sesi"
                                class="h-8 w-8 rounded-lg border border-slate-700/80 bg-slate-950/70 text-slate-300 hover:text-white hover:bg-rose-600 hover:border-rose-500 flex items-center justify-center transition disabled:opacity-60"
                            >
                                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.9" d="M17 16l4-4m0 0l-4-4m4 4H7m6 4v1a3 3 0 01-3 3H6a3 3 0 01-3-3V7a3 3 0 013-3h4a3 3 0 013 3v1"/>
                                </svg>
                            </button>
                        </form>
                    @endif
                </div>

                @if ($hasAuthUser && \Illuminate\Support\Facades\Route::has('logout'))
                    <form
                        action="{{ $logoutUrl }}"
                        method="POST"
                        x-show="!sidebarCollapsed"
                        @submit="loggingOut = true"
                    >
                        @csrf
                        <button
                            type="submit"
                            :disabled="loggingOut"
                            class="w-full py-2 px-3 rounded-xl border border-rose-500/30 bg-rose-500/10 hover:bg-rose-600 text-rose-200 hover:text-white text-xs font-semibold transition flex items-center justify-center gap-2 disabled:opacity-60"
                        >
                            <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 16l4-4m0 0l-4-4m4 4H7m6 4v1a3 3 0 01-3 3H6a3 3 0 01-3-3V7a3 3 0 013-3h4a3 3 0 013 3v1"/>
                            </svg>
                            <span x-text="loggingOut ? 'Keluar...' : 'Logout'"></span>
                        </button>
                    </form>
                @elseif (\Illuminate\Support\Facades\Route::has('login'))
                    <a
                        href="{{ $loginUrl }}"
                        x-show="!sidebarCollapsed"
                        class="w-full py-2 px-3 rounded-xl border border-indigo-500/30 bg-indigo-500/10 hover:bg-indigo-600 text-indigo-200 hover:text-white text-xs font-semibold transition flex items-center justify-center gap-2"
                    >
                        <span>Masuk Akun</span>
                    </a>
                @endif

                <div x-show="!sidebarCollapsed && (navCanScrollUp || navCanScrollDown)" class="flex items-center justify-between text-[10px] text-slate-500 px-1">
                    <button type="button" @click="scrollNav('up')" :disabled="!navCanScrollUp" class="hover:text-slate-300 disabled:opacity-30">↑ Scroll Atas</button>
                    <button type="button" @click="scrollNav('down')" :disabled="!navCanScrollDown" class="hover:text-slate-300 disabled:opacity-30">Scroll Bawah ↓</button>
                </div>
            </div>
        </aside>

        {{-- Main Column --}}
        <div class="flex-1 flex flex-col min-w-0 min-h-0 overflow-hidden">
            {{-- Top Navbar --}}
            <header class="sticky top-0 z-30 h-16 shrink-0 bg-white/85 backdrop-blur-md border-b border-slate-200/80 px-4 sm:px-6 flex items-center justify-between gap-4">
                <div class="flex items-center gap-3 min-w-0">
                    <button
                        @click="mobileOpen = true"
                        class="lg:hidden h-9 w-9 inline-flex items-center justify-center rounded-xl border border-slate-200 text-slate-600 hover:bg-slate-100"
                    >☰</button>
                    <div class="truncate">
                        <h1 class="text-base sm:text-lg font-bold text-slate-900 truncate">@yield('page_title', 'Dashboard Inventory')</h1>
                        <p class="hidden sm:block text-xs text-slate-500 truncate">@yield('page_subtitle', 'Marketing · Multi Gudang · Multi Produksi')</p>
                    </div>
                </div>

                <div class="flex items-center gap-2 sm:gap-3">
                    <div class="hidden md:flex items-center bg-slate-100 rounded-xl px-3 py-1.5 border border-slate-200/70 focus-within:border-indigo-500 focus-within:ring-2 focus-within:ring-indigo-500/20 transition">
                        <span class="text-slate-400 text-xs mr-2">⌕</span>
                        <input
                            type="text"
                            placeholder="Cari SO, WO, SKU, No. BC..."
                            class="bg-transparent text-xs text-slate-700 placeholder-slate-400 focus:outline-none w-48"
                        >
                    </div>

                    <div class="relative" x-data="{ open: false }" @click.outside="open = false">
                        <button
                            @click="open = !open"
                            class="relative h-9 w-9 rounded-xl border border-slate-200 bg-white hover:bg-slate-50 flex items-center justify-center text-slate-600 transition"
                            aria-label="Notifikasi"
                        >
                            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 17h5l-1.4-1.4A2 2 0 0118 14.2V11a6 0 10-12 0v3.2a2 2 0 01-.6 1.4L4 17h5m6 0a3 3 0 11-6 0h6z"/>
                            </svg>
                            <span
                                x-show="unreadCount > 0"
                                x-text="unreadCount"
                                class="absolute -top-1 -right-1 min-w-[18px] h-[18px] px-1 rounded-full bg-rose-600 text-white text-[10px] font-bold flex items-center justify-center"
                            ></span>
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
                            class="absolute right-0 mt-2 w-80 rounded-2xl bg-white shadow-xl border border-slate-200 overflow-hidden z-50"
                        >
                            <div class="px-4 py-3 border-b border-slate-100 flex items-center justify-between">
                                <span class="text-xs font-bold text-slate-800">Notifikasi Workflow</span>
                                <span class="text-[11px] text-indigo-600 font-medium" x-text="unreadCount + ' belum dibaca'"></span>
                            </div>
                            <div class="max-h-72 overflow-y-auto divide-y divide-slate-100">
                                <template x-if="notifications.length === 0">
                                    <p class="p-4 text-xs text-slate-400 text-center">Belum ada notifikasi baru.</p>
                                </template>
                                <template x-for="item in notifications" :key="item.id">
                                    <button
                                        @click="markRead(item)"
                                        class="w-full text-left px-4 py-3 hover:bg-slate-50 transition flex items-start gap-2.5"
                                    >
                                        <span class="mt-1.5 h-2 w-2 rounded-full shrink-0" :class="item.read_at ? 'bg-slate-300' : 'bg-indigo-600'"></span>
                                        <div class="min-w-0 flex-1">
                                            <p class="text-xs font-semibold text-slate-800 truncate" x-text="item.title"></p>
                                            <p class="text-[11px] text-slate-500 line-clamp-2" x-text="item.message"></p>
                                        </div>
                                    </button>
                                </template>
                            </div>
                        </div>
                    </div>

                    @if ($hasAuthUser && \Illuminate\Support\Facades\Route::has('logout'))
                        <form action="{{ $logoutUrl }}" method="POST" @submit="loggingOut = true">
                            @csrf
                            <button
                                type="submit"
                                :disabled="loggingOut"
                                class="h-9 px-3 rounded-xl border border-slate-200 bg-white hover:bg-rose-50 hover:border-rose-200 hover:text-rose-700 text-slate-600 text-xs font-semibold inline-flex items-center gap-1.5 transition disabled:opacity-60"
                                title="Logout"
                            >
                                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.9" d="M17 16l4-4m0 0l-4-4m4 4H7m6 4v1a3 3 0 01-3 3H6a3 3 0 01-3-3V7a3 3 0 013-3h4a3 3 0 013 3v1"/>
                                </svg>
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
                unreadCount: config.initialUnread || 0,
                notifications: config.initialItems || [],
                toast: { show: false, title: '', message: '' },
                pollTimer: null,

                init() {
                    if (config.flashToast?.title) {
                        this.notify(config.flashToast.title, config.flashToast.message || '');
                    }

                    this.$nextTick(() => this.updateNavScrollState());
                    window.addEventListener('resize', () => this.updateNavScrollState());

                    window.addEventListener('inv-modal-toggle', (e) => {
                        this.modalLocked = Boolean(e.detail?.open);
                        document.documentElement.classList.toggle('overflow-hidden', this.modalLocked);
                        document.body.classList.toggle('overflow-hidden', this.modalLocked);
                    });

                    if (config.unreadUrl) {
                        this.pollNotifications();
                        this.pollTimer = setInterval(() => this.pollNotifications(), 30000);
                    }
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
                    const delta = direction === 'up' ? -220 : 220;
                    nav.scrollBy({ top: delta, behavior: 'smooth' });
                },
                toggleCollapse() {
                    this.sidebarCollapsed = !this.sidebarCollapsed;
                    localStorage.setItem('inv_sidebar_collapsed', this.sidebarCollapsed ? '1' : '0');
                    this.$nextTick(() => this.updateNavScrollState());
                },
                notify(title, message) {
                    this.toast = { show: true, title, message };
                    clearTimeout(this._toastTimer);
                    this._toastTimer = setTimeout(() => { this.toast.show = false; }, 4000);
                },
                async pollNotifications() {
                    try {
                        const res = await fetch(config.unreadUrl, { headers: { 'Accept': 'application/json' } });
                        if (!res.ok) return;
                        const data = await res.json();
                        const prev = this.unreadCount;
                        this.unreadCount = data.count ?? 0;
                        this.notifications = data.items ?? [];
                        if (this.unreadCount > prev && prev > 0) {
                            this.notify('Update Approval / Stok', 'Ada notifikasi workflow baru.');
                        }
                    } catch (_) {}
                },
                async markRead(item) {
                    item.read_at = new Date().toISOString();
                    this.unreadCount = Math.max(0, this.unreadCount - 1);
                    if (!config.markReadBaseUrl) {
                        if (item.url) window.location.href = item.url;
                        return;
                    }
                    const token = document.querySelector('meta[name="csrf-token"]')?.content;
                    try {
                        await fetch(`${config.markReadBaseUrl}/${item.id}/read`, {
                            method: 'POST',
                            headers: { 'X-CSRF-TOKEN': token, 'Accept': 'application/json' },
                        });
                    } catch (_) {}
                    if (item.url) window.location.href = item.url;
                },
            };
        }
    </script>
    @stack('scripts')
</body>
</html>