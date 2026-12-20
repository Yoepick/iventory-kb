@extends('layouts.app')

@section('title', 'Departemen & Level Jabatan')
@section('page_title', 'Departemen & Level Jabatan')
@section('page_subtitle', 'Struktur terpadu Departemen dan Level Jabatan berelasi dalam satu layar')

@section('content')
@php
    $authUser = auth()->user();
    $authEmp = $authUser instanceof \App\Models\Employee
        ? $authUser
        : ($authUser?->employee ?? $authUser);

    if ($authEmp && method_exists($authEmp, 'loadMissing')) {
        $authEmp->loadMissing('jobLevel.roles.permissions');
    }

    $hasDeptPerm = function (string $action) use ($authEmp, $abilities): bool {
        if (isset($abilities) && array_key_exists($action, $abilities)) {
            if ((bool) $abilities[$action]) {
                return true;
            }
        }
        if (
            \App\Support\PermissionGate::allows('department', $action)
            || \App\Support\PermissionGate::allows('departments', $action)
        ) {
            return true;
        }
        if (! $authEmp) {
            return false;
        }
        if (method_exists($authEmp, 'hasRole') && $authEmp->hasRole('SUPER_ADMIN')) {
            return true;
        }

        $codes = match ($action) {
            'view'   => ['menu.departments.view', 'departments.view', 'department.view', 'departments.all', 'department.all', 'menu.master.view'],
            'create' => ['departments.create', 'department.create', 'departments.all', 'department.all'],
            'update' => ['departments.update', 'department.update', 'departments.all', 'department.all'],
            'delete' => ['departments.delete', 'department.delete', 'departments.all', 'department.all'],
            default  => ["departments.{$action}", "department.{$action}", 'departments.all', 'department.all'],
        };

        if (method_exists($authEmp, 'hasPermission')) {
            foreach ($codes as $code) {
                if ($authEmp->hasPermission($code)) {
                    return true;
                }
            }
        }

        $roleCodes = collect($authEmp->jobLevel?->roles ?? [])
            ->flatMap(fn ($r) => $r->permissions ?? collect())
            ->map(fn ($p) => strtolower((string) ($p->code ?? '')))
            ->filter();

        return $roleCodes->intersect(array_map('strtolower', $codes))->isNotEmpty();
    };

    $canCreateDept = $hasDeptPerm('create');
    $canUpdateDept = $hasDeptPerm('update');
    $canDeleteDept = $hasDeptPerm('delete');
@endphp

<div
    x-data="departmentUnified({
        departments: @js($departments),
        employees: @js($employees),
        canCreate: @js($canCreateDept),
        canUpdate: @js($canUpdateDept),
        canDelete: @js($canDeleteDept),
        csrfToken: @js(csrf_token()),
        urls: {
            deptStore: @js(route('master.departments.store')),
            deptUpdateBase: @js(url('/master/departments')),
            levelStore: @js(route('master.departments.levels.store')),
            levelUpdateBase: @js(url('/master/departments/levels')),
            levelSyncBase: @js(url('/master/departments/levels')),
            levelSyncTemplate: @js(\Illuminate\Support\Facades\Route::has('master.departments.levels.employees.sync') ? route('master.departments.levels.employees.sync', ['level' => '__LEVEL__']) : null),
        },
        flashToast: @js(session('toast')),
    })"
    x-init="init()"
    :class="(deptModal.open || levelModal.open || linkModal.open)
        ? 'space-y-5 pointer-events-none select-none transition-opacity duration-200'
        : 'space-y-5 transition-opacity duration-200'"
>
    @if ($errors->any())
        <div class="rounded-2xl bg-rose-50/90 border border-rose-200 px-4 py-3 text-xs text-rose-700 shadow-sm">
            <p class="font-bold mb-1">Periksa kembali input Anda:</p>
            <ul class="list-disc list-inside space-y-0.5">
                @foreach ($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    {{-- KPI Strip --}}
    <div class="grid grid-cols-2 lg:grid-cols-4 gap-4">
        <div class="relative overflow-hidden bg-white rounded-2xl border border-slate-200/90 p-4 shadow-sm">
            <div class="absolute inset-x-0 top-0 h-1 bg-slate-900"></div>
            <div class="flex items-center justify-between">
                <p class="text-[11px] font-bold uppercase tracking-wider text-slate-500">Departemen</p>
                <span class="h-6 w-6 rounded-lg bg-slate-100 text-slate-700 flex items-center justify-center text-xs font-bold">❖</span>
            </div>
            <p class="text-2xl font-extrabold text-slate-900 mt-2">{{ $stats['dept_total'] }}</p>
        </div>

        <div class="relative overflow-hidden bg-white rounded-2xl border border-slate-200/90 p-4 shadow-sm">
            <div class="absolute inset-x-0 top-0 h-1 bg-emerald-500"></div>
            <div class="flex items-center justify-between">
                <p class="text-[11px] font-bold uppercase tracking-wider text-emerald-700">Dept Aktif</p>
                <span class="h-6 w-6 rounded-lg bg-emerald-50 text-emerald-700 flex items-center justify-center text-xs font-bold">✓</span>
            </div>
            <p class="text-2xl font-extrabold text-slate-900 mt-2">{{ $stats['dept_active'] }}</p>
        </div>

        <div class="relative overflow-hidden bg-white rounded-2xl border border-slate-200/90 p-4 shadow-sm">
            <div class="absolute inset-x-0 top-0 h-1 bg-indigo-600"></div>
            <div class="flex items-center justify-between">
                <p class="text-[11px] font-bold uppercase tracking-wider text-indigo-700">Total Level Jabatan</p>
                <span class="h-6 w-6 rounded-lg bg-indigo-50 text-indigo-700 flex items-center justify-center text-xs font-bold">▲</span>
            </div>
            <p class="text-2xl font-extrabold text-slate-900 mt-2">{{ $stats['level_total'] }}</p>
        </div>

        <div class="relative overflow-hidden bg-white rounded-2xl border border-slate-200/90 p-4 shadow-sm">
            <div class="absolute inset-x-0 top-0 h-1 bg-cyan-500"></div>
            <div class="flex items-center justify-between">
                <p class="text-[11px] font-bold uppercase tracking-wider text-cyan-700">Level Aktif</p>
                <span class="h-6 w-6 rounded-lg bg-cyan-50 text-cyan-700 flex items-center justify-center text-xs font-bold">◎</span>
            </div>
            <p class="text-2xl font-extrabold text-slate-900 mt-2">{{ $stats['level_active'] }}</p>
        </div>
    </div>

    {{-- Filter & Action Bar --}}
    <div class="bg-white rounded-2xl border border-slate-200/90 p-4 shadow-sm flex flex-wrap items-center justify-between gap-3">
        <div class="flex flex-wrap items-center gap-1.5 bg-slate-100/90 p-1 rounded-xl">
            <button type="button" @click="statusFilter = 'ALL'" :class="statusFilter === 'ALL' ? 'bg-slate-950 text-white shadow-sm' : 'text-slate-600 hover:text-slate-900 hover:bg-white/60'" class="px-3.5 py-1.5 rounded-lg text-xs font-semibold transition">Semua</button>
            <button type="button" @click="statusFilter = 'ACTIVE'" :class="statusFilter === 'ACTIVE' ? 'bg-emerald-600 text-white shadow-sm' : 'text-slate-600 hover:text-slate-900 hover:bg-white/60'" class="px-3.5 py-1.5 rounded-lg text-xs font-semibold transition">Aktif</button>
            <button type="button" @click="statusFilter = 'INACTIVE'" :class="statusFilter === 'INACTIVE' ? 'bg-slate-700 text-white shadow-sm' : 'text-slate-600 hover:text-slate-900 hover:bg-white/60'" class="px-3.5 py-1.5 rounded-lg text-xs font-semibold transition">Nonaktif</button>
        </div>

        <div class="flex flex-wrap items-center gap-2.5 flex-1 sm:flex-initial justify-end">
            <div class="relative w-full sm:w-64">
                <span class="pointer-events-none absolute inset-y-0 left-3 flex items-center text-slate-400 text-xs">⌕</span>
                <input type="text" x-model="search" placeholder="Cari departemen atau level..." class="w-full text-xs rounded-xl border border-slate-200 bg-slate-50/60 focus:bg-white pl-8 pr-3.5 py-2 text-slate-800 placeholder-slate-400 focus:outline-none focus:border-indigo-500 focus:ring-2 focus:ring-indigo-500/20 transition">
            </div>
            <button type="button" @click="toggleAllLevels()" class="px-3.5 py-2 rounded-xl border border-slate-200 bg-white hover:bg-indigo-50/60 hover:border-indigo-200 text-slate-700 hover:text-indigo-700 text-xs font-semibold transition inline-flex items-center gap-2">
                <svg class="w-3.5 h-3.5 text-indigo-600 transition-transform duration-200" :class="!allLevelsHidden && 'rotate-180'" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"/>
                </svg>
                <span x-text="allLevelsHidden ? 'Tampilkan Semua Level' : 'Sembunyikan Semua Level'"></span>
            </button>
            @if ($canCreateDept)
                <button type="button" @click="openDeptModal()" class="px-4 py-2 rounded-xl bg-gradient-to-r from-indigo-600 to-cyan-600 hover:from-indigo-500 hover:to-cyan-500 text-white text-xs font-semibold shadow-md shadow-indigo-600/20 transition">+ Departemen</button>
            @endif
        </div>
    </div>

    {{-- Unified Hierarchy Cards --}}
    <div class="space-y-3.5">
        <template x-for="dept in paginatedDepartments" :key="dept.id">
            <div class="group bg-white rounded-2xl border border-slate-200/90 border-l-4 shadow-sm overflow-hidden transition-colors duration-200 hover:border-indigo-300" :class="dept.is_active ? 'border-l-indigo-600' : 'border-l-slate-300'">
                <div class="px-5 py-4 bg-gradient-to-r from-slate-50/90 via-white to-indigo-50/40 flex flex-wrap items-center justify-between gap-4">
                    <div class="flex items-start sm:items-center gap-3.5 min-w-0 flex-1">
                        <span class="px-2.5 py-1.5 rounded-xl font-mono text-xs font-bold shrink-0 tracking-wide shadow-sm ring-1 ring-inset" :class="dept.is_active ? 'bg-slate-950 text-cyan-300 ring-slate-800' : 'bg-slate-200 text-slate-600 ring-slate-300'" x-text="dept.code"></span>
                        <div class="min-w-0 flex-1">
                            <div class="flex items-center gap-2 flex-wrap">
                                <h2 class="text-sm font-bold text-slate-900" x-text="dept.name"></h2>
                                <span class="px-2 py-0.5 rounded-full text-[10px] font-semibold border" :class="dept.is_active ? 'bg-emerald-50 text-emerald-700 border-emerald-200/80' : 'bg-slate-100 text-slate-600 border-slate-200'" x-text="dept.is_active ? 'Aktif' : 'Nonaktif'"></span>
                                <span class="px-2 py-0.5 rounded-full bg-indigo-50 text-indigo-700 border border-indigo-200/70 text-[10px] font-semibold" x-text="`${(dept.job_levels || []).length} level`"></span>
                            </div>
                            <p class="text-xs text-slate-500 truncate mt-0.5" x-text="dept.description || 'Belum ada deskripsi departemen.'"></p>
                        </div>
                    </div>

                    <div class="flex flex-wrap items-center gap-2 text-xs">
                        <button type="button" @click="toggleDeptLevels(dept.id)" :class="!isDeptCollapsed(dept.id) ? 'bg-indigo-600 border-indigo-600 text-white shadow-sm' : 'bg-white border-slate-200 text-slate-700 hover:bg-indigo-50/70 hover:border-indigo-200 hover:text-indigo-700'" class="px-3 py-1.5 rounded-xl border font-semibold transition inline-flex items-center gap-1.5">
                            <svg class="w-3.5 h-3.5 transition-transform duration-200" :class="!isDeptCollapsed(dept.id) && 'rotate-180'" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"/>
                            </svg>
                            <span x-text="isDeptCollapsed(dept.id) ? 'Show Level' : 'Hide Level'"></span>
                        </button>
                        <template x-if="canCreate">
                            <button type="button" @click="openLevelModal(null, dept.id)" class="px-3 py-1.5 rounded-xl bg-slate-950 hover:bg-slate-800 text-white font-semibold transition shadow-sm">+ Level</button>
                        </template>
                        <template x-if="canUpdate">
                            <button type="button" @click="openDeptModal(dept)" class="px-3 py-1.5 rounded-xl border border-slate-200 bg-white hover:bg-slate-50 text-slate-700 font-semibold transition">Edit</button>
                        </template>
                        <template x-if="canDelete">
                            <form :action="`${urls.deptUpdateBase}/${dept.id}`" method="POST" class="inline" onsubmit="return confirm('Hapus departemen ini?')">
                                @csrf
                                @method('DELETE')
                                <button type="submit" class="px-3 py-1.5 rounded-xl border border-rose-200/90 bg-rose-50/80 hover:bg-rose-100 text-rose-700 font-semibold transition">Hapus</button>
                            </form>
                        </template>
                    </div>
                </div>

                {{-- Related Job Levels Panel --}}
                <div x-show="!isDeptCollapsed(dept.id)" x-collapse.duration.200ms class="border-t border-slate-200/70 divide-y divide-slate-100 bg-slate-50/35">
                    <template x-if="!(dept.job_levels && dept.job_levels.length)">
                        <div class="px-5 py-4 text-xs text-slate-500 flex items-center justify-between">
                            <span>Belum ada level jabatan di departemen ini.</span>
                            <template x-if="canCreate">
                                <button type="button" @click="openLevelModal(null, dept.id)" class="text-indigo-600 font-semibold hover:underline">Tambah level pertama</button>
                            </template>
                        </div>
                    </template>

                    <template x-for="lvl in (dept.job_levels || [])" :key="lvl.id">
                        <div class="px-5 py-3.5 text-xs bg-white/90 hover:bg-indigo-50/40 transition-colors space-y-2">
                            <div class="flex flex-wrap items-center justify-between gap-3">
                                <div class="flex items-center gap-3 min-w-0">
                                    <span class="inline-flex h-6 min-w-[2.4rem] px-1.5 items-center justify-center rounded-lg bg-gradient-to-br from-indigo-600 to-cyan-600 text-white font-mono font-bold text-[11px] shadow-sm" x-text="`T${lvl.tier_rank}`"></span>
                                    <span class="font-mono font-bold text-slate-900" x-text="lvl.code"></span>
                                    <span class="font-semibold text-slate-800" x-text="lvl.name"></span>
                                    <span class="hidden md:inline text-slate-400 truncate" x-text="lvl.description ? `· ${lvl.description}` : ''"></span>
                                </div>

                                <div class="flex items-center gap-2.5">
                                    <span class="px-2 py-0.5 rounded-full text-[10px] font-semibold border" :class="lvl.is_active ? 'bg-emerald-50 text-emerald-700 border-emerald-200/80' : 'bg-slate-100 text-slate-500 border-slate-200'" x-text="lvl.is_active ? 'Aktif' : 'Nonaktif'"></span>

                                    <template x-if="canUpdate">
                                        <button
                                            type="button"
                                            @click="openLinkModal(dept, lvl)"
                                            class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-lg border border-cyan-200 bg-cyan-50/80 hover:bg-cyan-100 text-cyan-800 font-semibold transition"
                                        >
                                            <span>Tautkan Karyawan</span>
                                            <span class="px-1.5 py-0 rounded-full bg-cyan-700 text-white text-[10px] font-mono" x-text="(lvl.employees || []).length"></span>
                                        </button>
                                    </template>
                                    <template x-if="!canUpdate">
                                        <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-lg bg-slate-100 text-slate-600 text-[10px] font-mono" x-text="`${(lvl.employees || []).length} karyawan`"></span>
                                    </template>

                                    <template x-if="canUpdate">
                                        <button type="button" @click="openLevelModal(lvl)" class="text-indigo-600 hover:text-indigo-800 hover:underline font-semibold">Edit</button>
                                    </template>
                                    <template x-if="canDelete">
                                        <form :action="`${urls.levelUpdateBase}/${lvl.id}`" method="POST" class="inline" onsubmit="return confirm('Hapus level jabatan ini?')">
                                            @csrf
                                            @method('DELETE')
                                            <button type="submit" class="text-rose-600 hover:text-rose-800 hover:underline font-semibold">Hapus</button>
                                        </form>
                                    </template>
                                </div>
                            </div>

                            {{-- Daftar Karyawan Tertaut pada Level --}}
                            <div class="flex flex-wrap items-center gap-1.5 pl-0 sm:pl-12">
                                <template x-if="!(lvl.employees && lvl.employees.length)">
                                    <span class="text-[11px] text-slate-400">Belum ada karyawan tertaut di level ini.</span>
                                </template>
                                <template x-for="emp in (lvl.employees || [])" :key="emp.id">
                                    <button
                                        type="button"
                                        :disabled="!canUpdate"
                                        @click="canUpdate && openLinkModal(dept, lvl)"
                                        :class="canUpdate ? 'hover:bg-indigo-50 hover:text-indigo-800 cursor-pointer' : 'cursor-default'"
                                        class="inline-flex items-center gap-1 px-2 py-0.5 rounded-md bg-slate-100 text-slate-700 border border-slate-200/80 text-[10px] font-medium transition"
                                        x-text="`${emp.name} (${emp.nik})`"
                                    ></button>
                                </template>
                            </div>
                        </div>
                    </template>
                </div>
            </div>
        </template>

        <template x-if="filteredDepartments.length === 0">
            <div class="bg-white rounded-2xl border border-slate-200/90 p-8 text-center text-xs text-slate-400">
                Tidak ada departemen atau level jabatan yang cocok dengan filter.
            </div>
        </template>
    </div>

    {{-- Pagination Bar --}}
    <div
        x-show="filteredDepartments.length > 0"
        class="bg-white rounded-2xl border border-slate-200/90 px-4 py-3 shadow-sm flex flex-wrap items-center justify-between gap-3 text-xs"
    >
        <div class="flex flex-wrap items-center gap-3 text-slate-600">
            <span x-text="`Menampilkan ${pageRangeStart}–${pageRangeEnd} dari ${filteredDepartments.length} departemen`"></span>
            <label class="inline-flex items-center gap-1.5">
                <span class="text-slate-500">Per halaman:</span>
                <select
                    x-model.number="perPage"
                    @change="currentPage = 1"
                    class="rounded-lg border border-slate-200 bg-slate-50 px-2 py-1 font-semibold text-slate-800 focus:outline-none focus:border-indigo-500"
                >
                    <option :value="5">5</option>
                    <option :value="10">10</option>
                    <option :value="15">15</option>
                    <option :value="25">25</option>
                </select>
            </label>
        </div>

        <div class="flex items-center gap-1.5">
            <button
                type="button"
                @click="goToPage(1)"
                :disabled="currentPage <= 1"
                class="px-2.5 py-1.5 rounded-lg border border-slate-200 font-semibold text-slate-700 hover:bg-slate-50 disabled:opacity-40 disabled:pointer-events-none transition"
                title="Halaman pertama"
            >«</button>
            <button
                type="button"
                @click="goToPage(currentPage - 1)"
                :disabled="currentPage <= 1"
                class="px-3 py-1.5 rounded-lg border border-slate-200 font-semibold text-slate-700 hover:bg-slate-50 disabled:opacity-40 disabled:pointer-events-none transition"
            >Prev</button>

            <template x-for="(p, idx) in paginationPages" :key="`pg-${idx}-${p}`">
                <button
                    type="button"
                    :disabled="p === '...'"
                    @click="p !== '...' && goToPage(p)"
                    :class="p === currentPage
                        ? 'bg-slate-950 text-white border-slate-950 shadow-sm'
                        : (p === '...' ? 'border-transparent text-slate-400 cursor-default' : 'bg-white text-slate-700 border-slate-200 hover:bg-slate-50')"
                    class="min-w-[2.1rem] px-2.5 py-1.5 rounded-lg border font-mono font-semibold transition"
                    x-text="p"
                ></button>
            </template>

            <button
                type="button"
                @click="goToPage(currentPage + 1)"
                :disabled="currentPage >= totalPages"
                class="px-3 py-1.5 rounded-lg border border-slate-200 font-semibold text-slate-700 hover:bg-slate-50 disabled:opacity-40 disabled:pointer-events-none transition"
            >Next</button>
            <button
                type="button"
                @click="goToPage(totalPages)"
                :disabled="currentPage >= totalPages"
                class="px-2.5 py-1.5 rounded-lg border border-slate-200 font-semibold text-slate-700 hover:bg-slate-50 disabled:opacity-40 disabled:pointer-events-none transition"
                title="Halaman terakhir"
            >»</button>
        </div>
    </div>

    {{-- Modal Tautkan Karyawan --}}
    @if ($canUpdateDept)
    <template x-teleport="body">
        <div
            x-cloak
            x-show="linkModal.open"
            x-transition:enter="transition ease-out duration-200"
            x-transition:enter-start="opacity-0"
            x-transition:enter-end="opacity-100"
            x-transition:leave="transition ease-in duration-150"
            x-transition:leave-start="opacity-100"
            x-transition:leave-end="opacity-0"
            @keydown.escape.window="linkModal.open = false"
            class="inv-modal-backdrop flex items-center justify-center p-3 sm:p-5 overflow-y-auto overscroll-contain"
            role="dialog"
            aria-modal="true"
        >
            <div
                @click.outside="linkModal.open = false"
                x-show="linkModal.open"
                x-transition:enter="transition ease-out duration-200"
                x-transition:enter-start="opacity-0 scale-95 translate-y-2"
                x-transition:enter-end="opacity-100 scale-100 translate-y-0"
                x-transition:leave="transition ease-in duration-150"
                x-transition:leave-start="opacity-100 scale-100 translate-y-0"
                x-transition:leave-end="opacity-0 scale-95 translate-y-2"
                class="bg-white rounded-2xl max-w-2xl w-full max-h-[90dvh] flex flex-col overflow-hidden shadow-2xl border border-slate-200 my-auto"
            >
                <div class="px-6 py-4 bg-slate-950 text-white flex items-center justify-between gap-3 shrink-0">
                    <div class="min-w-0">
                        <h3 class="text-sm font-bold truncate" x-text="`Tautkan Karyawan · ${linkModal.deptCode} / ${linkModal.levelCode}`"></h3>
                        <p class="text-[11px] text-slate-400 truncate" x-text="`${linkModal.deptName} — ${linkModal.levelName}`"></p>
                    </div>
                    <button type="button" @click="linkModal.open = false" class="h-7 w-7 rounded-lg text-slate-400 hover:text-white hover:bg-slate-800 text-xs transition">✕</button>
                </div>

                <div class="px-5 pt-4 pb-3 border-b border-slate-100 bg-slate-50/70 space-y-2.5 text-xs shrink-0">
                    <div class="flex flex-wrap items-center gap-2">
                        <div class="relative flex-1 min-w-[200px]">
                            <span class="pointer-events-none absolute inset-y-0 left-3 flex items-center text-slate-400">⌕</span>
                            <input
                                type="text"
                                x-model.debounce.120ms="linkModal.query"
                                @keydown.escape.stop="linkModal.query ? (linkModal.query = '') : (linkModal.open = false)"
                                placeholder="Cari nama, NIK, username, departemen, atau jabatan..."
                                class="w-full rounded-xl border border-slate-200 bg-white pl-8 pr-8 py-2 text-slate-800 focus:outline-none focus:border-indigo-500 focus:ring-2 focus:ring-indigo-500/20"
                            >
                            <button
                                type="button"
                                x-show="linkModal.query.length > 0"
                                @click="linkModal.query = ''"
                                class="absolute inset-y-0 right-2.5 flex items-center text-slate-400 hover:text-slate-700 text-[11px]"
                                title="Hapus pencarian"
                            >✕</button>
                        </div>

                        <select x-model="linkModal.scope" class="rounded-xl border border-slate-200 bg-white px-2.5 py-2 text-slate-700 font-semibold focus:outline-none focus:border-indigo-500">
                            <option value="all">Semua Karyawan</option>
                            <option value="other_dept">Tertaut Dept Lain</option>
                            <option value="unassigned">Belum Ditautkan</option>
                            <option value="selected">Sudah Dipilih</option>
                            <option value="dept">Dept Ini</option>
                        </select>

                        <select x-model="linkModal.mode" class="rounded-xl border border-slate-200 bg-white px-2.5 py-2 text-slate-700 font-semibold focus:outline-none focus:border-indigo-500">
                            <option value="replace">Sinkronkan</option>
                            <option value="add">Tambahkan saja</option>
                        </select>
                    </div>

                    <div class="flex flex-wrap items-center justify-between gap-2 text-[11px] text-slate-500">
                        <span x-text="`Menampilkan ${filteredLinkEmployees.length} dari ${employees.length} karyawan`"></span>
                        <div class="flex items-center gap-3">
                            <button type="button" @click="selectFilteredLinkEmployees()" class="text-indigo-600 hover:underline font-semibold">Pilih hasil</button>
                            <button type="button" @click="clearFilteredLinkEmployees()" class="text-slate-600 hover:underline font-semibold">Lepas hasil</button>
                        </div>
                    </div>
                </div>

                <div class="flex-1 min-h-0 overflow-y-auto overscroll-contain divide-y divide-slate-100">
                    <template x-if="filteredLinkEmployees.length === 0">
                        <div class="px-6 py-10 text-center text-xs text-slate-400">
                            Tidak ada karyawan yang cocok dengan pencarian atau filter.
                        </div>
                    </template>

                    <template x-for="emp in filteredLinkEmployees" :key="emp.id">
                        <label class="flex items-center justify-between gap-3 px-5 py-3 hover:bg-indigo-50/50 cursor-pointer transition-colors">
                            <div class="flex items-center gap-3 min-w-0">
                                <input
                                    type="checkbox"
                                    :value="Number(emp.id)"
                                    :checked="linkModal.selectedIds.includes(Number(emp.id))"
                                    @change="toggleLinkEmployee(emp.id)"
                                    class="rounded border-slate-300 text-indigo-600 focus:ring-indigo-500"
                                >
                                <div class="min-w-0">
                                    <p class="text-xs font-semibold text-slate-900 truncate" x-text="emp.name"></p>
                                    <p class="text-[10px] text-slate-500 font-mono truncate" x-text="`${emp.nik} · @${emp.username}`"></p>
                                </div>
                            </div>

                            <div class="flex items-center gap-1.5 shrink-0">
                                <span x-show="Number(emp.department_id) === Number(linkModal.deptId) && Number(emp.job_level_id) === Number(linkModal.levelId)" class="text-[10px] px-2 py-0.5 rounded-md bg-emerald-50 text-emerald-700 border border-emerald-200 font-semibold">Tertaut di sini</span>
                                <span x-show="linkModal.selectedIds.includes(Number(emp.id)) && (Number(emp.department_id) !== Number(linkModal.deptId) || Number(emp.job_level_id) !== Number(linkModal.levelId)) && emp.department_id" class="text-[10px] px-2 py-0.5 rounded-md bg-amber-50 text-amber-800 border border-amber-200 font-semibold">Pindah</span>
                                <span x-show="!linkModal.selectedIds.includes(Number(emp.id)) && emp.department_id && Number(emp.department_id) !== Number(linkModal.deptId)" class="text-[10px] px-2 py-0.5 rounded-md bg-orange-50 text-orange-800 border border-orange-200 font-semibold" x-text="`Tertaut di ${emp.department?.code || 'Dept Lain'}${emp.job_level?.code ? ' · ' + emp.job_level.code : ''}`"></span>
                                <span x-show="!linkModal.selectedIds.includes(Number(emp.id)) && emp.department_id && Number(emp.department_id) === Number(linkModal.deptId) && Number(emp.job_level_id) !== Number(linkModal.levelId)" class="text-[10px] px-2 py-0.5 rounded-md bg-sky-50 text-sky-800 border border-sky-200 font-semibold" x-text="`Level lain (${emp.job_level?.code || '-'})`"></span>
                                <span x-show="!emp.department_id" class="text-[10px] px-2 py-0.5 rounded-md bg-slate-100 text-slate-400 italic border border-dashed border-slate-300">Belum ditautkan</span>
                            </div>
                        </label>
                    </template>
                </div>

                <div class="px-5 py-3.5 border-t border-slate-100 bg-white flex flex-wrap items-center justify-between gap-3 text-xs shrink-0">
                    <span class="text-[11px] font-semibold text-slate-700" x-text="`${linkModal.selectedIds.length} karyawan dipilih`"></span>
                    <div class="flex gap-2">
                        <button type="button" @click="linkModal.open = false" class="px-4 py-2 rounded-xl border border-slate-200 text-slate-600 font-semibold hover:bg-slate-50">Batal</button>
                        <button
                            type="button"
                            :disabled="linkModal.saving"
                            @click="saveLinkEmployees()"
                            class="px-4 py-2 rounded-xl bg-gradient-to-r from-indigo-600 to-cyan-600 text-white font-semibold shadow-sm disabled:opacity-60"
                        >
                            <span x-text="linkModal.saving ? 'Menyimpan...' : 'Simpan Tautan'"></span>
                        </button>
                    </div>
                </div>
            </div>
        </div>
    </template>
    @endif

    {{-- Modal Departemen --}}
    @if ($canCreateDept || $canUpdateDept)
    <template x-teleport="body">
        <div
            x-cloak
            x-show="deptModal.open"
            x-transition:enter="transition ease-out duration-200"
            x-transition:enter-start="opacity-0"
            x-transition:enter-end="opacity-100"
            x-transition:leave="transition ease-in duration-150"
            x-transition:leave-start="opacity-100"
            x-transition:leave-end="opacity-0"
            @keydown.escape.window="deptModal.open = false"
            class="inv-modal-backdrop flex items-center justify-center p-4 overflow-y-auto overscroll-contain"
            role="dialog"
            aria-modal="true"
        >
            <div
                @click.outside="deptModal.open = false"
                x-show="deptModal.open"
                x-transition:enter="transition ease-out duration-200"
                x-transition:enter-start="opacity-0 scale-95 translate-y-2"
                x-transition:enter-end="opacity-100 scale-100 translate-y-0"
                x-transition:leave="transition ease-in duration-150"
                x-transition:leave-start="opacity-100 scale-100 translate-y-0"
                x-transition:leave-end="opacity-0 scale-95 translate-y-2"
                class="bg-white rounded-2xl max-w-md w-full overflow-hidden shadow-2xl border border-slate-200 my-auto"
            >
                <div class="px-6 py-4 bg-slate-950 text-white flex items-center justify-between">
                    <h3 class="text-sm font-bold" x-text="deptModal.isEdit ? 'Edit Departemen' : 'Tambah Departemen'"></h3>
                    <button type="button" @click="deptModal.open = false" class="text-slate-400 hover:text-white text-xs">✕</button>
                </div>
                <form :action="deptModal.action" method="POST" class="p-6 space-y-3 text-xs">
                    @csrf
                    <template x-if="deptModal.isEdit"><input type="hidden" name="_method" value="PUT"></template>
                    <div>
                        <label class="font-semibold text-slate-700">Kode</label>
                        <input type="text" name="code" x-model="deptModal.form.code" required class="mt-1 w-full rounded-xl border border-slate-200 px-3 py-2 uppercase focus:outline-none focus:border-indigo-500 focus:ring-2 focus:ring-indigo-500/20">
                    </div>
                    <div>
                        <label class="font-semibold text-slate-700">Nama Departemen</label>
                        <input type="text" name="name" x-model="deptModal.form.name" required class="mt-1 w-full rounded-xl border border-slate-200 px-3 py-2 focus:outline-none focus:border-indigo-500 focus:ring-2 focus:ring-indigo-500/20">
                    </div>
                    <div>
                        <label class="font-semibold text-slate-700">Deskripsi</label>
                        <textarea name="description" rows="2" x-model="deptModal.form.description" class="mt-1 w-full rounded-xl border border-slate-200 px-3 py-2 focus:outline-none focus:border-indigo-500 focus:ring-2 focus:ring-indigo-500/20"></textarea>
                    </div>
                    <label class="flex items-center gap-2 pt-1">
                        <input type="checkbox" name="is_active" value="1" :checked="deptModal.form.is_active" class="rounded border-slate-300 text-indigo-600">
                        <span class="text-slate-700 font-medium">Aktif</span>
                    </label>
                    <div class="pt-3 flex justify-end gap-2">
                        <button type="button" @click="deptModal.open = false" class="px-4 py-2 rounded-xl border border-slate-200 text-slate-600 font-semibold hover:bg-slate-50">Batal</button>
                        <button type="submit" class="px-4 py-2 rounded-xl bg-gradient-to-r from-indigo-600 to-cyan-600 text-white font-semibold shadow-sm">Simpan</button>
                    </div>
                </form>
            </div>
        </div>
    </template>

    {{-- Modal Level Jabatan --}}
    <template x-teleport="body">
        <div
            x-cloak
            x-show="levelModal.open"
            x-transition:enter="transition ease-out duration-200"
            x-transition:enter-start="opacity-0"
            x-transition:enter-end="opacity-100"
            x-transition:leave="transition ease-in duration-150"
            x-transition:leave-start="opacity-100"
            x-transition:leave-end="opacity-0"
            @keydown.escape.window="levelModal.open = false"
            class="inv-modal-backdrop flex items-center justify-center p-4 overflow-y-auto overscroll-contain"
            role="dialog"
            aria-modal="true"
        >
            <div
                @click.outside="levelModal.open = false"
                x-show="levelModal.open"
                x-transition:enter="transition ease-out duration-200"
                x-transition:enter-start="opacity-0 scale-95 translate-y-2"
                x-transition:enter-end="opacity-100 scale-100 translate-y-0"
                x-transition:leave="transition ease-in duration-150"
                x-transition:leave-start="opacity-100 scale-100 translate-y-0"
                x-transition:leave-end="opacity-0 scale-95 translate-y-2"
                class="bg-white rounded-2xl max-w-md w-full overflow-hidden shadow-2xl border border-slate-200 my-auto"
            >
                <div class="px-6 py-4 bg-slate-950 text-white flex items-center justify-between">
                    <h3 class="text-sm font-bold" x-text="levelModal.isEdit ? 'Edit Level Jabatan' : 'Tambah Level Jabatan'"></h3>
                    <button type="button" @click="levelModal.open = false" class="text-slate-400 hover:text-white text-xs">✕</button>
                </div>
                <form :action="levelModal.action" method="POST" class="p-6 space-y-3 text-xs">
                    @csrf
                    <template x-if="levelModal.isEdit"><input type="hidden" name="_method" value="PUT"></template>
                    <div>
                        <label class="font-semibold text-slate-700">Departemen (Wajib)</label>
                        <select name="department_id" x-model="levelModal.form.department_id" required class="mt-1 w-full rounded-xl border border-slate-200 px-3 py-2 bg-white focus:outline-none focus:border-indigo-500 focus:ring-2 focus:ring-indigo-500/20">
                            <option value="" disabled>Pilih Departemen</option>
                            <template x-for="d in departments" :key="d.id">
                                <option :value="String(d.id)" x-text="`${d.code} - ${d.name}`"></option>
                            </template>
                        </select>
                    </div>
                    <div class="grid grid-cols-2 gap-3">
                        <div>
                            <label class="font-semibold text-slate-700">Kode</label>
                            <input type="text" name="code" x-model="levelModal.form.code" required class="mt-1 w-full rounded-xl border border-slate-200 px-3 py-2 uppercase focus:outline-none focus:border-indigo-500 focus:ring-2 focus:ring-indigo-500/20">
                        </div>
                        <div>
                            <label class="font-semibold text-slate-700">Tier Rank</label>
                            <input type="number" min="1" max="999" name="tier_rank" x-model="levelModal.form.tier_rank" required class="mt-1 w-full rounded-xl border border-slate-200 px-3 py-2 focus:outline-none focus:border-indigo-500 focus:ring-2 focus:ring-indigo-500/20">
                        </div>
                    </div>
                    <div>
                        <label class="font-semibold text-slate-700">Nama Level</label>
                        <input type="text" name="name" x-model="levelModal.form.name" required class="mt-1 w-full rounded-xl border border-slate-200 px-3 py-2 focus:outline-none focus:border-indigo-500 focus:ring-2 focus:ring-indigo-500/20">
                    </div>
                    <div>
                        <label class="font-semibold text-slate-700">Deskripsi</label>
                        <input type="text" name="description" x-model="levelModal.form.description" class="mt-1 w-full rounded-xl border border-slate-200 px-3 py-2 focus:outline-none focus:border-indigo-500 focus:ring-2 focus:ring-indigo-500/20">
                    </div>
                    <label class="flex items-center gap-2 pt-1">
                        <input type="checkbox" name="is_active" value="1" :checked="levelModal.form.is_active" class="rounded border-slate-300 text-indigo-600">
                        <span class="text-slate-700 font-medium">Aktif</span>
                    </label>
                    <div class="pt-3 flex justify-end gap-2">
                        <button type="button" @click="levelModal.open = false" class="px-4 py-2 rounded-xl border border-slate-200 text-slate-600 font-semibold hover:bg-slate-50">Batal</button>
                        <button type="submit" class="px-4 py-2 rounded-xl bg-slate-950 hover:bg-slate-800 text-white font-semibold shadow-sm">Simpan</button>
                    </div>
                </form>
            </div>
        </div>
    </template>
    @endif
</div>

<script>
    function departmentUnified(cfg) {
        const storageKey = 'inv_dept_expanded_levels_v1';
        let expandedIds = [];
        try {
            expandedIds = JSON.parse(localStorage.getItem(storageKey) || '[]').map(Number);
        } catch (_) {
            expandedIds = [];
        }

        return {
            statusFilter: 'ALL',
            search: '',
            currentPage: 1,
            perPage: 10,
            expandedDeptIds: expandedIds,
            departments: cfg.departments || [],
            employees: cfg.employees || [],
            canCreate: Boolean(cfg.canCreate),
            canUpdate: Boolean(cfg.canUpdate),
            canDelete: Boolean(cfg.canDelete),
            csrfToken: cfg.csrfToken,
            urls: cfg.urls,
            deptModal: { open: false, isEdit: false, action: '', form: { code: '', name: '', description: '', is_active: true } },
            levelModal: { open: false, isEdit: false, action: '', form: { department_id: '', code: '', name: '', tier_rank: 1, description: '', is_active: true } },
            linkModal: {
                open: false,
                saving: false,
                deptId: null,
                deptCode: '',
                deptName: '',
                levelId: null,
                levelCode: '',
                levelName: '',
                query: '',
                scope: 'all',
                mode: 'replace',
                initialIds: [],
                selectedIds: [],
            },
            init() {
                const shell = document.body._x_dataStack?.[0];
                if (cfg.flashToast && shell?.notify) {
                    shell.notify(cfg.flashToast.title, cfg.flashToast.message);
                }
                const syncModal = () => {
                    const isOpen = Boolean(this.deptModal.open || this.levelModal.open || this.linkModal.open);
                    window.dispatchEvent(new CustomEvent('inv-modal-toggle', { detail: { open: isOpen } }));
                };
                this.$watch('deptModal.open', syncModal);
                this.$watch('levelModal.open', syncModal);
                this.$watch('linkModal.open', syncModal);

                this.$watch('search', () => { this.currentPage = 1; });
                this.$watch('statusFilter', () => { this.currentPage = 1; });
                this.$watch('perPage', () => { this.currentPage = 1; });
            },
            persistExpanded() {
                localStorage.setItem(storageKey, JSON.stringify(this.expandedDeptIds));
            },
            isDeptCollapsed(deptId) {
                return !this.expandedDeptIds.includes(Number(deptId));
            },
            toggleDeptLevels(deptId) {
                const id = Number(deptId);
                this.expandedDeptIds = this.expandedDeptIds.includes(id)
                    ? this.expandedDeptIds.filter(x => x !== id)
                    : [...this.expandedDeptIds, id];
                this.persistExpanded();
            },
            get allLevelsHidden() {
                const ids = this.paginatedDepartments.map(d => Number(d.id));
                return ids.length === 0 || ids.every(id => this.isDeptCollapsed(id));
            },
            toggleAllLevels() {
                const ids = this.paginatedDepartments.map(d => Number(d.id));
                if (!ids.length) return;
                this.expandedDeptIds = this.allLevelsHidden
                    ? Array.from(new Set([...this.expandedDeptIds, ...ids]))
                    : this.expandedDeptIds.filter(id => !ids.includes(id));
                this.persistExpanded();
            },
            get filteredDepartments() {
                const q = this.search.trim().toLowerCase();
                return this.departments.filter(d => {
                    const matchStatus = this.statusFilter === 'ALL'
                        || (this.statusFilter === 'ACTIVE' && !!d.is_active)
                        || (this.statusFilter === 'INACTIVE' && !d.is_active);
                    if (!matchStatus) return false;
                    if (!q) return true;
                    return [d.code, d.name, d.description].some(v => (v || '').toLowerCase().includes(q))
                        || (d.job_levels || []).some(l => [l.code, l.name].some(v => (v || '').toLowerCase().includes(q)));
                });
            },
            get totalPages() {
                return Math.max(1, Math.ceil(this.filteredDepartments.length / this.perPage));
            },
            get paginatedDepartments() {
                const total = this.totalPages;
                if (this.currentPage > total) this.currentPage = total;
                const start = (this.currentPage - 1) * this.perPage;
                return this.filteredDepartments.slice(start, start + this.perPage);
            },
            get pageRangeStart() {
                if (!this.filteredDepartments.length) return 0;
                return (this.currentPage - 1) * this.perPage + 1;
            },
            get pageRangeEnd() {
                return Math.min(this.currentPage * this.perPage, this.filteredDepartments.length);
            },
            get paginationPages() {
                const total = this.totalPages;
                const cur = this.currentPage;
                if (total <= 7) {
                    return Array.from({ length: total }, (_, i) => i + 1);
                }
                const pages = [1];
                const left = Math.max(2, cur - 1);
                const right = Math.min(total - 1, cur + 1);
                if (left > 2) pages.push('...');
                for (let i = left; i <= right; i++) pages.push(i);
                if (right < total - 1) pages.push('...');
                pages.push(total);
                return pages;
            },
            goToPage(page) {
                const target = Math.min(Math.max(1, Number(page) || 1), this.totalPages);
                this.currentPage = target;
                this.$nextTick(() => {
                    document.querySelector('main')?.scrollTo({ top: 0, behavior: 'smooth' });
                });
            },
            get filteredLinkEmployees() {
                const q = this.linkModal.query.trim().toLowerCase().replace(/\s+/g, ' ');
                return this.employees.filter(e => {
                    const id = Number(e.id);
                    const isAssigned = Boolean(e.department_id);
                    const isOtherDept = isAssigned && Number(e.department_id) !== Number(this.linkModal.deptId);

                    if (this.linkModal.scope === 'other_dept' && !isOtherDept) return false;
                    if (this.linkModal.scope === 'unassigned' && isAssigned) return false;
                    if (this.linkModal.scope === 'selected' && !this.linkModal.selectedIds.includes(id)) return false;
                    if (this.linkModal.scope === 'dept' && Number(e.department_id) !== Number(this.linkModal.deptId)) return false;
                    if (!q) return true;

                    const haystack = [
                        e.name, e.nik, e.username,
                        e.department?.code, e.department?.name,
                        e.job_level?.code, e.job_level?.name,
                        isOtherDept ? `tertaut di ${e.department?.code || ''}` : '',
                        !isAssigned ? 'belum ditautkan' : 'tertaut',
                    ].join(' ').toLowerCase();

                    return q.split(' ').every(token => haystack.includes(token));
                });
            },
            selectFilteredLinkEmployees() {
                const ids = this.filteredLinkEmployees.map(e => Number(e.id));
                this.linkModal.selectedIds = Array.from(new Set([...this.linkModal.selectedIds, ...ids]));
            },
            clearFilteredLinkEmployees() {
                const removeSet = new Set(this.filteredLinkEmployees.map(e => Number(e.id)));
                this.linkModal.selectedIds = this.linkModal.selectedIds.filter(id => !removeSet.has(id));
            },
            openLinkModal(dept, lvl) {
                if (!this.canUpdate) return;
                const initialIds = (lvl.employees || []).map(e => Number(e.id));
                this.linkModal = {
                    open: true,
                    saving: false,
                    deptId: Number(dept.id),
                    deptCode: dept.code,
                    deptName: dept.name,
                    levelId: Number(lvl.id),
                    levelCode: lvl.code,
                    levelName: lvl.name,
                    query: '',
                    scope: 'all',
                    mode: 'replace',
                    initialIds,
                    selectedIds: [...initialIds],
                };
            },
            toggleLinkEmployee(empId) {
                const id = Number(empId);
                this.linkModal.selectedIds = this.linkModal.selectedIds.includes(id)
                    ? this.linkModal.selectedIds.filter(x => x !== id)
                    : [...this.linkModal.selectedIds, id];
            },
            async saveLinkEmployees() {
                if (!this.canUpdate) return;
                this.linkModal.saving = true;
                try {
                    const detachedIds = (this.linkModal.initialIds || []).filter(
                        id => !this.linkModal.selectedIds.includes(Number(id))
                    );
                    const syncUrl = this.urls.levelSyncTemplate
                        ? this.urls.levelSyncTemplate.replace('__LEVEL__', String(this.linkModal.levelId))
                        : `${this.urls.levelSyncBase}/${this.linkModal.levelId}/employees/sync`;

                    const res = await fetch(syncUrl, {
                        method: 'POST',
                        headers: {
                            'Content-Type': 'application/json',
                            'Accept': 'application/json',
                            'X-CSRF-TOKEN': this.csrfToken,
                        },
                        body: JSON.stringify({
                            employee_ids: this.linkModal.selectedIds,
                            detached_ids: detachedIds,
                            mode: this.linkModal.mode,
                        }),
                    });
                    const data = await res.json();
                    if (!res.ok) throw new Error(data.message || 'Gagal menyimpan tautan karyawan.');

                    this.employees = data.employees || this.employees;
                    if (data.departments) this.departments = data.departments;

                    const shell = document.body._x_dataStack?.[0];
                    if (shell?.notify) shell.notify('Berhasil', data.message);
                    this.linkModal.open = false;
                } catch (err) {
                    const shell = document.body._x_dataStack?.[0];
                    if (shell?.notify) shell.notify('Gagal', err.message);
                } finally {
                    this.linkModal.saving = false;
                }
            },
            openDeptModal(dept = null) {
                if (dept ? !this.canUpdate : !this.canCreate) return;
                this.deptModal.isEdit = !!dept;
                this.deptModal.action = dept ? `${this.urls.deptUpdateBase}/${dept.id}` : this.urls.deptStore;
                this.deptModal.form = dept
                    ? { code: dept.code, name: dept.name, description: dept.description || '', is_active: !!dept.is_active }
                    : { code: '', name: '', description: '', is_active: true };
                this.deptModal.open = true;
            },
            openLevelModal(lvl = null, presetDeptId = null) {
                if (lvl ? !this.canUpdate : !this.canCreate) return;
                this.levelModal.isEdit = !!lvl;
                this.levelModal.action = lvl ? `${this.urls.levelUpdateBase}/${lvl.id}` : this.urls.levelStore;
                const fallbackDept = presetDeptId ?? (this.departments[0]?.id ?? '');
                this.levelModal.form = lvl
                    ? { department_id: String(lvl.department_id), code: lvl.code, name: lvl.name, tier_rank: lvl.tier_rank, description: lvl.description || '', is_active: !!lvl.is_active }
                    : { department_id: String(fallbackDept), code: '', name: '', tier_rank: 1, description: '', is_active: true };
                this.levelModal.open = true;
            },
        };
    }
</script>
@endsection