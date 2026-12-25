@extends('layouts.app')

@section('title', 'Hak Akses Role')
@section('page_title', 'Hak Akses Role')
@section('page_subtitle', 'Model relasi Role → Departemen & Level Jabatan ← Karyawan untuk kontrol tombol View, Create, Update, Delete, Approve, Gudang, Lini WIP & Kategori PR')

@section('content')
@php
    $authUser = auth()->user();
    $authEmp = $authUser instanceof \App\Models\Employee
        ? $authUser
        : ($authUser?->employee ?? $authUser);

    if ($authEmp && method_exists($authEmp, 'loadMissing')) {
        $authEmp->loadMissing('jobLevel.roles.permissions');
    }

    $hasRolePerm = function (string $action) use ($authEmp): bool {
        if (\App\Support\PermissionGate::allows('role', $action) || \App\Support\PermissionGate::allows('roles', $action)) {
            return true;
        }
        if (! $authEmp) {
            return false;
        }
        if (method_exists($authEmp, 'hasRole') && $authEmp->hasRole('SUPER_ADMIN')) {
            return true;
        }

        $codes = match ($action) {
            'view'   => ['menu.roles.view', 'roles.view', 'role.view', 'roles.all', 'role.all'],
            'create' => ['roles.create', 'role.create', 'roles.all', 'role.all'],
            'update' => ['roles.update', 'role.update', 'roles.all', 'role.all'],
            'delete' => ['roles.delete', 'role.delete', 'roles.all', 'role.all'],
            default  => ["roles.{$action}", "role.{$action}", 'roles.all', 'role.all'],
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

    $canCreateRole = $hasRolePerm('create');
    $canUpdateRole = $hasRolePerm('update');
    $canDeleteRole = $hasRolePerm('delete');
    $workCentersList = collect($workCenters ?? [])->values();
    $itemCategoriesList = collect($itemCategories ?? [])->values();
@endphp

<div
    x-data="roleAccessManager({
        roles: @js($roles),
        permissions: @js($permissions),
        departments: @js($departments),
        warehouses: @js($warehouses),
        workCenters: @js($workCentersList),
        itemCategories: @js($itemCategoriesList),
        linkedLevelsCount: @js($stats['linked_levels']),
        csrfToken: @js(csrf_token()),
        canCreate: @js($canCreateRole),
        canUpdate: @js($canUpdateRole),
        canDelete: @js($canDeleteRole),
        urls: {
            roleStore: @js(route('master.roles.store')),
            roleUpdateBase: @js(url('/master/roles')),
            permSyncTemplate: @js(route('master.roles.permissions.sync', ['role' => '__ROLE__'])),
            levelSyncTemplate: @js(route('master.roles.levels.sync', ['role' => '__ROLE__'])),
            warehouseSyncTemplate: @js(route('master.roles.warehouses.sync', ['role' => '__ROLE__'])),
            workCenterSyncTemplate: @js(\Illuminate\Support\Facades\Route::has('master.roles.work-centers.sync')
                ? route('master.roles.work-centers.sync', ['role' => '__ROLE__'])
                : url('/master/roles/__ROLE__/work-centers/sync')),
            itemCategorySyncTemplate: @js(\Illuminate\Support\Facades\Route::has('master.roles.item-categories.sync')
                ? route('master.roles.item-categories.sync', ['role' => '__ROLE__'])
                : url('/master/roles/__ROLE__/item-categories/sync')),
        },
        flashToast: @js(session('toast')),
    })"
    x-init="init()"
    class="space-y-5"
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
            <p class="text-[11px] font-bold uppercase tracking-wider text-slate-500">Total Role</p>
            <p class="text-2xl font-extrabold text-slate-900 mt-2 tabular-nums">{{ $stats['role_total'] }}</p>
        </div>
        <div class="relative overflow-hidden bg-white rounded-2xl border border-slate-200/90 p-4 shadow-sm">
            <div class="absolute inset-x-0 top-0 h-1 bg-emerald-500"></div>
            <p class="text-[11px] font-bold uppercase tracking-wider text-emerald-700">Role Aktif</p>
            <p class="text-2xl font-extrabold text-slate-900 mt-2 tabular-nums">{{ $stats['role_active'] }}</p>
        </div>
        <div class="relative overflow-hidden bg-white rounded-2xl border border-slate-200/90 p-4 shadow-sm">
            <div class="absolute inset-x-0 top-0 h-1 bg-indigo-600"></div>
            <p class="text-[11px] font-bold uppercase tracking-wider text-indigo-700">Total Permission</p>
            <p class="text-2xl font-extrabold text-slate-900 mt-2 tabular-nums">{{ $stats['permission_total'] }}</p>
        </div>
        <div class="relative overflow-hidden bg-white rounded-2xl border border-slate-200/90 p-4 shadow-sm">
            <div class="absolute inset-x-0 top-0 h-1 bg-cyan-500"></div>
            <p class="text-[11px] font-bold uppercase tracking-wider text-cyan-700">Level Tertaut</p>
            <p class="text-2xl font-extrabold text-slate-900 mt-2 tabular-nums" x-text="linkedLevelsCount"></p>
        </div>
    </div>

    {{-- Filter & Action Bar --}}
    <div class="bg-white rounded-2xl border border-slate-200/90 p-4 shadow-sm flex flex-wrap items-center justify-between gap-3">
        <div class="relative w-full sm:w-72">
            <span class="pointer-events-none absolute inset-y-0 left-3 flex items-center text-slate-400 text-xs">⌕</span>
            <input type="text" x-model="search" placeholder="Cari role, permission, departemen, gudang, lini, atau kategori PR..." class="w-full text-xs rounded-xl border border-slate-200 bg-slate-50/60 focus:bg-white pl-8 pr-3.5 py-2 focus:outline-none focus:border-indigo-500">
        </div>
        @if ($canCreateRole)
            <button type="button" @click="openRoleModal()" class="px-4 py-2 rounded-xl bg-gradient-to-r from-indigo-600 to-cyan-600 text-white text-xs font-semibold shadow-sm hover:opacity-95 transition">+ Tambah Role</button>
        @endif
    </div>

    {{-- Daftar Card Role --}}
    <div class="space-y-3.5">
        <template x-for="role in filteredRoles" :key="role.id">
            <div class="bg-white rounded-2xl border border-slate-200/90 border-l-4 shadow-sm overflow-hidden" :class="role.is_active ? 'border-l-indigo-600' : 'border-l-slate-300'">
                <div class="px-5 py-4 flex flex-wrap items-center justify-between gap-4 bg-gradient-to-r from-slate-50/80 via-white to-indigo-50/30">
                    <div class="flex items-start sm:items-center gap-3 min-w-0 flex-1">
                        <span class="px-2.5 py-1.5 rounded-xl font-mono text-xs font-bold bg-slate-950 text-cyan-300 shrink-0" x-text="role.code"></span>
                        <div class="min-w-0">
                            <div class="flex items-center gap-2 flex-wrap">
                                <h2 class="text-sm font-bold text-slate-900" x-text="role.name"></h2>
                                <span class="px-2 py-0.5 rounded-full text-[10px] font-semibold border" :class="role.is_active ? 'bg-emerald-50 text-emerald-700 border-emerald-200' : 'bg-slate-100 text-slate-500 border-slate-200'" x-text="role.is_active ? 'Aktif' : 'Nonaktif'"></span>
                            </div>
                            <p class="text-xs text-slate-500 mt-0.5" x-text="role.description || 'Belum ada deskripsi role.'"></p>
                        </div>
                    </div>

                    <div class="flex flex-wrap items-center gap-2 text-xs">
                        @if ($canUpdateRole)
                            <button type="button" @click="openPermModal(role)" class="px-3 py-1.5 rounded-xl border border-indigo-200 bg-indigo-50 hover:bg-indigo-100 text-indigo-800 font-semibold transition inline-flex items-center gap-1.5">
                                <span>Hak Akses</span>
                                <span class="px-1.5 rounded-full bg-indigo-700 text-white text-[10px] font-mono tabular-nums" x-text="uniqueIds((role.permissions || []).map(p => p.id)).length"></span>
                            </button>
                            <button type="button" @click="openLevelLinkModal(role)" class="px-3 py-1.5 rounded-xl border border-cyan-200 bg-cyan-50 hover:bg-cyan-100 text-cyan-800 font-semibold transition inline-flex items-center gap-1.5">
                                <span>Departemen / Level</span>
                                <span class="px-1.5 rounded-full bg-cyan-700 text-white text-[10px] font-mono tabular-nums" x-text="uniqueIds((role.job_levels || []).map(l => l.id)).length"></span>
                            </button>
                            <button type="button" @click="openWarehouseModal(role)" class="px-3 py-1.5 rounded-xl border border-emerald-200 bg-emerald-50 hover:bg-emerald-100 text-emerald-800 font-semibold transition inline-flex items-center gap-1.5">
                                <span>Gudang</span>
                                <span class="px-1.5 rounded-full bg-emerald-700 text-white text-[10px] font-mono tabular-nums" x-text="uniqueIds((role.warehouses || []).map(w => w.id)).length"></span>
                            </button>
                            <button type="button" @click="openWorkCenterModal(role)" class="px-3 py-1.5 rounded-xl border border-amber-200 bg-amber-50 hover:bg-amber-100 text-amber-800 font-semibold transition inline-flex items-center gap-1.5">
                                <span>Lini / WIP</span>
                                <span class="px-1.5 rounded-full bg-amber-700 text-white text-[10px] font-mono tabular-nums" x-text="uniqueIds((role.work_centers || []).map(wc => wc.id)).length"></span>
                            </button>
                            <button type="button" @click="openItemCategoryModal(role)" class="px-3 py-1.5 rounded-xl border border-violet-200 bg-violet-50 hover:bg-violet-100 text-violet-800 font-semibold transition inline-flex items-center gap-1.5">
                                <span>Kategori PR</span>
                                <span class="px-1.5 rounded-full bg-violet-700 text-white text-[10px] font-mono tabular-nums" x-text="uniqueIds((role.item_categories || []).map(c => c.id)).length"></span>
                            </button>
                            <button type="button" @click="openRoleModal(role)" class="px-3 py-1.5 rounded-xl border border-slate-200 bg-white hover:bg-slate-50 text-slate-700 font-semibold">Edit</button>
                        @endif
                        @if ($canDeleteRole)
                            <form :action="`${urls.roleUpdateBase}/${role.id}`" method="POST" class="inline" onsubmit="return confirm('Hapus role ini?')">
                                @csrf
                                @method('DELETE')
                                <button type="submit" class="px-3 py-1.5 rounded-xl border border-rose-200 bg-rose-50 hover:bg-rose-100 text-rose-700 font-semibold">Hapus</button>
                            </form>
                        @endif
                    </div>
                </div>

                <div class="px-5 py-3 border-t border-slate-100 grid md:grid-cols-5 gap-3 text-[11px] bg-slate-50/40">
                    <div>
                        <p class="font-bold text-slate-500 uppercase tracking-wider text-[10px] mb-1.5">Permission Aktif</p>
                        <div class="flex flex-wrap gap-1">
                            <template x-if="!(role.permissions && role.permissions.length)">
                                <span class="text-slate-400 italic">Belum ada permission dipilih.</span>
                            </template>
                            <template x-for="p in uniqueById(role.permissions || [])" :key="p.id">
                                <span class="px-2 py-0.5 rounded-md bg-indigo-50 text-indigo-800 border border-indigo-200/70 font-mono text-[10px]" x-text="p.code"></span>
                            </template>
                        </div>
                    </div>
                    <div>
                        <p class="font-bold text-slate-500 uppercase tracking-wider text-[10px] mb-1.5">Departemen & Level Tertaut</p>
                        <div class="flex flex-wrap gap-1">
                            <template x-if="!(role.job_levels && role.job_levels.length)">
                                <span class="text-slate-400 italic">Belum ditautkan ke departemen/level.</span>
                            </template>
                            <template x-for="lvl in uniqueById(role.job_levels || [])" :key="lvl.id">
                                <span class="px-2 py-0.5 rounded-md bg-cyan-50 text-cyan-900 border border-cyan-200/80 font-mono text-[10px]" x-text="`${lvl.department?.code || '-'} / ${lvl.code} (${lvl.employees_count ?? 0} emp)`"></span>
                            </template>
                        </div>
                    </div>
                    <div>
                        <p class="font-bold text-slate-500 uppercase tracking-wider text-[10px] mb-1.5">Gudang Tertaut</p>
                        <div class="flex flex-wrap gap-1">
                            <template x-if="!(role.warehouses && role.warehouses.length)">
                                <span class="text-slate-400 italic">Mengikuti warehouse_admins / belum diatur.</span>
                            </template>
                            <template x-for="wh in uniqueById(role.warehouses || [])" :key="wh.id">
                                <span class="px-2 py-0.5 rounded-md bg-emerald-50 text-emerald-900 border border-emerald-200/80 font-mono text-[10px]" x-text="wh.code"></span>
                            </template>
                        </div>
                    </div>
                    <div>
                        <p class="font-bold text-slate-500 uppercase tracking-wider text-[10px] mb-1.5">Lini / WIP Tertaut</p>
                        <div class="flex flex-wrap gap-1">
                            <template x-if="!(role.work_centers && role.work_centers.length)">
                                <span class="text-slate-400 italic">Belum ada mapping lini WIP.</span>
                            </template>
                            <template x-for="wc in uniqueById(role.work_centers || [])" :key="wc.id">
                                <span class="px-2 py-0.5 rounded-md bg-amber-50 text-amber-900 border border-amber-200/80 font-mono text-[10px]" x-text="wc.can_record_wip ? `${wc.code} (WIP)` : wc.code"></span>
                            </template>
                        </div>
                    </div>
                    <div>
                        <p class="font-bold text-slate-500 uppercase tracking-wider text-[10px] mb-1.5">Kategori Item PR</p>
                        <div class="flex flex-wrap gap-1">
                            <template x-if="!(role.item_categories && role.item_categories.length)">
                                <span class="text-slate-400 italic">Belum ada scope kategori PR.</span>
                            </template>
                            <template x-for="cat in uniqueById(role.item_categories || [])" :key="cat.id">
                                <span class="px-2 py-0.5 rounded-md bg-violet-50 text-violet-900 border border-violet-200/80 font-mono text-[10px]" x-text="cat.code || cat.name"></span>
                            </template>
                        </div>
                    </div>
                </div>
            </div>
        </template>
    </div>

    {{-- Modal Tambah/Edit Role --}}
    @if ($canCreateRole || $canUpdateRole)
    <template x-teleport="body">
        <div x-cloak x-show="roleModal.open" @keydown.escape.window="roleModal.open = false" class="inv-modal-backdrop flex items-center justify-center p-4 overflow-y-auto overscroll-contain">
            <div @click.outside="roleModal.open = false" class="bg-white rounded-2xl max-w-md w-full overflow-hidden shadow-2xl border border-slate-200">
                <div class="px-6 py-4 bg-slate-950 text-white flex items-center justify-between">
                    <h3 class="text-sm font-bold" x-text="roleModal.isEdit ? 'Edit Role' : 'Tambah Role'"></h3>
                    <button type="button" @click="roleModal.open = false" class="text-slate-400 hover:text-white text-xs">✕</button>
                </div>
                <form :action="roleModal.action" method="POST" class="p-6 space-y-3 text-xs">
                    @csrf
                    <template x-if="roleModal.isEdit"><input type="hidden" name="_method" value="PUT"></template>
                    <div>
                        <label class="font-semibold text-slate-700">Kode Role</label>
                        <input type="text" name="code" x-model="roleModal.form.code" required class="mt-1 w-full rounded-xl border border-slate-200 px-3 py-2 uppercase focus:outline-none focus:border-indigo-500">
                    </div>
                    <div>
                        <label class="font-semibold text-slate-700">Nama Role</label>
                        <input type="text" name="name" x-model="roleModal.form.name" required class="mt-1 w-full rounded-xl border border-slate-200 px-3 py-2 focus:outline-none focus:border-indigo-500">
                    </div>
                    <div>
                        <label class="font-semibold text-slate-700">Deskripsi</label>
                        <textarea name="description" rows="2" x-model="roleModal.form.description" class="mt-1 w-full rounded-xl border border-slate-200 px-3 py-2 focus:outline-none focus:border-indigo-500"></textarea>
                    </div>
                    <label class="flex items-center gap-2">
                        <input type="checkbox" name="is_active" value="1" :checked="roleModal.form.is_active" class="rounded border-slate-300 text-indigo-600">
                        <span class="font-medium text-slate-700">Aktif</span>
                    </label>
                    <div class="pt-2 flex justify-end gap-2">
                        <button type="button" @click="roleModal.open = false" class="px-4 py-2 rounded-xl border border-slate-200 text-slate-600 font-semibold">Batal</button>
                        <button type="submit" class="px-4 py-2 rounded-xl bg-slate-950 text-white font-semibold">Simpan</button>
                    </div>
                </form>
            </div>
        </div>
    </template>
    @endif

    {{-- Modal Hak Akses (Tab Menu & Matrix Modul) --}}
    @if ($canUpdateRole)
    <template x-teleport="body">
        <div x-cloak x-show="permModal.open" @keydown.escape.window="permModal.open = false" class="inv-modal-backdrop flex items-center justify-center p-4 overflow-y-auto overscroll-contain">
            <div @click.outside="permModal.open = false" class="bg-white rounded-2xl max-w-5xl w-full max-h-[90dvh] flex flex-col overflow-hidden shadow-2xl border border-slate-200">
                <div class="px-6 py-4 bg-gradient-to-r from-slate-950 via-slate-900 to-indigo-950 text-white flex items-center justify-between shrink-0">
                    <div class="flex items-center gap-3">
                        <span class="px-2.5 py-1 rounded-lg font-mono text-xs font-bold bg-indigo-500/20 text-cyan-300 border border-indigo-400/30" x-text="permModal.roleCode"></span>
                        <div>
                            <h3 class="text-sm font-bold leading-tight">Atur Hak Akses Role</h3>
                            <p class="text-[11px] text-slate-300" x-text="permModal.roleName"></p>
                        </div>
                    </div>
                    <button type="button" @click="permModal.open = false" class="h-8 w-8 rounded-lg text-slate-400 hover:text-white hover:bg-white/10 transition text-xs">✕</button>
                </div>

                <div class="px-5 py-3 border-b border-slate-200/80 bg-slate-50 shrink-0 space-y-2.5 text-xs">
                    <div class="flex flex-wrap items-center justify-between gap-2.5">
                        <div class="inline-flex p-1 rounded-xl bg-slate-200/70">
                            <button
                                type="button"
                                @click="permModal.tab = 'modules'"
                                class="px-3 py-1.5 rounded-lg font-semibold transition inline-flex items-center gap-1.5"
                                :class="permModal.tab === 'modules' ? 'bg-white text-slate-900 shadow-sm' : 'text-slate-600 hover:text-slate-900'"
                            >
                                <span>Matrix Modul & Aksi</span>
                                <span class="px-1.5 py-0.5 rounded-full text-[10px] font-mono bg-indigo-50 text-indigo-700 tabular-nums" x-text="moduleSelectedTotal"></span>
                            </button>
                            <button
                                type="button"
                                @click="permModal.tab = 'menus'"
                                class="px-3 py-1.5 rounded-lg font-semibold transition inline-flex items-center gap-1.5"
                                :class="permModal.tab === 'menus' ? 'bg-white text-slate-900 shadow-sm' : 'text-slate-600 hover:text-slate-900'"
                            >
                                <span>Akses Menu</span>
                                <span class="px-1.5 py-0.5 rounded-full text-[10px] font-mono bg-cyan-50 text-cyan-700 tabular-nums" x-text="`${menuSelectedCount}/${menuPermissions.length}`"></span>
                            </button>
                        </div>

                        <div class="flex flex-wrap items-center gap-1.5 text-[11px]">
                            <button type="button" @click="applyPreset('VIEW')" class="px-2.5 py-1.5 rounded-lg border border-slate-200 bg-white hover:bg-slate-100 font-semibold text-slate-700 transition">+ View</button>
                            <button type="button" @click="applyPreset('APPROVE')" class="px-2.5 py-1.5 rounded-lg border border-amber-200 bg-amber-50 hover:bg-amber-100 font-semibold text-amber-800 transition">+ Approve</button>
                            <button type="button" @click="permModal.selectedIds = []" class="px-2.5 py-1.5 rounded-lg border border-rose-200 bg-rose-50 hover:bg-rose-100 font-semibold text-rose-700 transition">Reset</button>
                        </div>
                    </div>

                    <div class="relative">
                        <span class="pointer-events-none absolute inset-y-0 left-3 flex items-center text-slate-400 text-xs">⌕</span>
                        <input
                            type="text"
                            x-model="permModal.query"
                            placeholder="Cari modul, menu, atau kode permission (production_wip, warehouse, qc, sales_order)..."
                            class="w-full rounded-xl border border-slate-200 bg-white pl-8 pr-3 py-2 focus:outline-none focus:border-indigo-500"
                        >
                    </div>
                </div>

                <div x-show="permModal.tab === 'modules'" class="flex-1 min-h-0 overflow-auto overscroll-contain">
                    <table class="w-full text-left border-collapse text-xs">
                        <thead class="sticky top-0 z-10 bg-white/95 backdrop-blur text-slate-600 uppercase text-[10px] tracking-wider border-b border-slate-200">
                            <tr>
                                <th class="px-4 py-2.5 font-bold">Modul & Ekstra</th>
                                <th class="px-2 py-2.5 text-center font-bold w-14">All</th>
                                <th class="px-2 py-2.5 text-center font-bold w-14">View</th>
                                <th class="px-2 py-2.5 text-center font-bold w-14">Create</th>
                                <th class="px-2 py-2.5 text-center font-bold w-14">Update</th>
                                <th class="px-2 py-2.5 text-center font-bold w-14">Delete</th>
                                <th class="px-2 py-2.5 text-center font-bold w-16">Approve</th>
                                <th class="px-4 py-2.5 text-right font-bold w-28">Aksi</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100">
                            <template x-if="matrixRows.length === 0">
                                <tr>
                                    <td colspan="8" class="px-5 py-10 text-center text-slate-400">Tidak ada modul yang cocok.</td>
                                </tr>
                            </template>
                            <template x-for="row in matrixRows" :key="row.module">
                                <tr class="transition hover:bg-slate-50/90" :class="row.selectedCount > 0 && 'bg-indigo-50/35'">
                                    <td class="px-4 py-2.5 align-middle">
                                        <div class="flex items-center gap-2 flex-wrap">
                                            <span class="font-mono font-bold text-slate-900 uppercase tracking-tight" x-text="row.label"></span>
                                            <span
                                                class="px-1.5 py-0.5 rounded-full text-[10px] font-mono tabular-nums border"
                                                :class="row.selectedCount === row.totalCount
                                                    ? 'bg-emerald-50 text-emerald-700 border-emerald-200'
                                                    : (row.selectedCount > 0 ? 'bg-indigo-50 text-indigo-700 border-indigo-200' : 'bg-slate-100 text-slate-500 border-slate-200')"
                                                x-text="`${row.selectedCount}/${row.totalCount}`"
                                            ></span>
                                        </div>
                                        <template x-if="row.extra.length > 0">
                                            <div class="mt-1.5 flex flex-wrap gap-1.5">
                                                <template x-for="ex in row.extra" :key="ex.id">
                                                    <label class="inline-flex items-center gap-1.5 px-2 py-0.5 rounded-lg border text-[10px] cursor-pointer transition"
                                                        :class="permModal.selectedIds.includes(Number(ex.id)) ? 'bg-indigo-50 border-indigo-200 text-indigo-900 font-medium' : 'bg-white border-slate-200 text-slate-600'">
                                                        <input
                                                            type="checkbox"
                                                            :checked="permModal.selectedIds.includes(Number(ex.id))"
                                                            @change="togglePerm(ex.id, row)"
                                                            class="rounded border-slate-300 text-indigo-600"
                                                        >
                                                        <span class="font-mono" x-text="ex.code"></span>
                                                    </label>
                                                </template>
                                            </div>
                                        </template>
                                    </td>

                                    <template x-for="col in ['ALL', 'VIEW', 'CREATE', 'UPDATE', 'DELETE', 'APPROVE']" :key="col">
                                        <td class="px-2 py-2.5 text-center align-middle">
                                            <template x-if="row.slots[col]">
                                                <label
                                                    class="inline-flex items-center justify-center w-8 h-8 rounded-lg border cursor-pointer transition"
                                                    :class="permModal.selectedIds.includes(Number(row.slots[col].id))
                                                        ? (col === 'APPROVE' ? 'bg-amber-50 border-amber-300' : 'bg-indigo-50 border-indigo-300')
                                                        : 'bg-white border-slate-200 hover:border-slate-300'"
                                                    :title="`${row.slots[col].name} (${row.slots[col].code})`"
                                                >
                                                    <input
                                                        type="checkbox"
                                                        :checked="permModal.selectedIds.includes(Number(row.slots[col].id))"
                                                        @change="toggleMatrixSlot(row, col)"
                                                        class="h-4 w-4 rounded border-slate-300 focus:ring-indigo-500"
                                                        :class="col === 'APPROVE' ? 'text-amber-600' : 'text-indigo-600'"
                                                    >
                                                </label>
                                            </template>
                                            <template x-if="!row.slots[col]">
                                                <span class="text-slate-300 select-none">—</span>
                                            </template>
                                        </td>
                                    </template>

                                    <td class="px-4 py-2.5 text-right align-middle whitespace-nowrap text-[11px]">
                                        <button type="button" @click="setModulePerms(row, true)" class="px-2 py-1 rounded-md text-indigo-700 hover:bg-indigo-50 font-semibold transition">Pilih</button>
                                        <button type="button" @click="setModulePerms(row, false)" class="px-2 py-1 rounded-md text-slate-500 hover:bg-slate-100 transition">Kosong</button>
                                    </td>
                                </tr>
                            </template>
                        </tbody>
                    </table>
                </div>

                <div x-show="permModal.tab === 'menus'" class="flex-1 min-h-0 overflow-y-auto overscroll-contain p-5">
                    <div class="flex items-center justify-between mb-3 text-xs">
                        <p class="text-slate-500">Kontrol visibilitas menu pada sidebar navigasi.</p>
                        <div class="flex items-center gap-2 text-[11px]">
                            <button type="button" @click="setListPerms(filteredMenuPermissions, true)" class="px-2.5 py-1 rounded-lg bg-indigo-50 text-indigo-700 font-semibold hover:bg-indigo-100">Pilih Semua</button>
                            <button type="button" @click="setListPerms(filteredMenuPermissions, false)" class="px-2.5 py-1 rounded-lg bg-slate-100 text-slate-600 hover:bg-slate-200">Kosongkan</button>
                        </div>
                    </div>
                    <div class="grid sm:grid-cols-2 lg:grid-cols-3 gap-2.5">
                        <template x-for="m in filteredMenuPermissions" :key="m.id">
                            <label
                                class="flex items-start gap-2.5 p-3 rounded-xl border cursor-pointer transition text-xs"
                                :class="permModal.selectedIds.includes(Number(m.id)) ? 'bg-cyan-50/70 border-cyan-300 text-slate-900' : 'bg-white border-slate-200 hover:bg-slate-50 text-slate-700'"
                            >
                                <input
                                    type="checkbox"
                                    :checked="permModal.selectedIds.includes(Number(m.id))"
                                    @change="togglePerm(m.id)"
                                    class="mt-0.5 h-4 w-4 rounded border-slate-300 text-cyan-600 shrink-0"
                                >
                                <div class="min-w-0">
                                    <p class="font-semibold truncate" x-text="m.name"></p>
                                    <p class="text-[10px] font-mono text-slate-500 truncate" x-text="m.code"></p>
                                </div>
                            </label>
                        </template>
                    </div>
                </div>

                <div class="px-5 py-3.5 border-t border-slate-200/80 bg-white flex items-center justify-between text-xs shrink-0">
                    <div class="flex items-center gap-2">
                        <span class="h-2 w-2 rounded-full bg-indigo-600"></span>
                        <span class="font-semibold text-slate-700 tabular-nums" x-text="`${permModal.selectedIds.length} permission dipilih`"></span>
                    </div>
                    <div class="flex gap-2">
                        <button type="button" @click="permModal.open = false" class="px-4 py-2 rounded-xl border border-slate-200 text-slate-600 hover:bg-slate-50 font-semibold">Batal</button>
                        <button type="button" :disabled="permModal.saving" @click="savePermissions()" class="px-4 py-2 rounded-xl bg-indigo-600 hover:bg-indigo-700 text-white font-semibold disabled:opacity-60 transition" x-text="permModal.saving ? 'Menyimpan...' : 'Simpan Hak Akses'"></button>
                    </div>
                </div>
            </div>
        </div>
    </template>

    {{-- Modal Tautkan Role ke Departemen & Level Jabatan --}}
    <template x-teleport="body">
        <div x-cloak x-show="levelLinkModal.open" @keydown.escape.window="levelLinkModal.open = false" class="inv-modal-backdrop flex items-center justify-center p-4 overflow-y-auto overscroll-contain">
            <div @click.outside="levelLinkModal.open = false" class="bg-white rounded-2xl max-w-2xl w-full max-h-[90dvh] flex flex-col overflow-hidden shadow-2xl border border-slate-200">
                <div class="px-6 py-4 bg-slate-950 text-white flex items-center justify-between shrink-0">
                    <div>
                        <h3 class="text-sm font-bold" x-text="`Tautkan ke Departemen & Level · ${levelLinkModal.roleCode}`"></h3>
                        <p class="text-[11px] text-slate-400">Eksklusif: 1 level jabatan hanya boleh ditautkan ke 1 role.</p>
                    </div>
                    <button type="button" @click="levelLinkModal.open = false" class="text-slate-400 hover:text-white text-xs">✕</button>
                </div>
                <div class="px-5 py-3 border-b border-slate-100 bg-slate-50 shrink-0">
                    <input type="text" x-model="levelLinkModal.query" placeholder="Cari departemen atau level jabatan..." class="w-full text-xs rounded-xl border border-slate-200 bg-white px-3 py-2 focus:outline-none focus:border-cyan-500">
                </div>
                <div class="flex-1 min-h-0 overflow-y-auto overscroll-contain divide-y divide-slate-100">
                    <template x-for="dept in filteredLinkDepartments" :key="dept.id">
                        <div class="px-5 py-3">
                            <p class="text-xs font-bold text-slate-900 mb-2" x-text="`${dept.code} — ${dept.name}`"></p>
                            <div class="space-y-1.5 pl-2">
                                <template x-for="lvl in uniqueById(dept.job_levels || [])" :key="lvl.id">
                                    <label
                                        class="flex items-center justify-between gap-2 px-3 py-2 rounded-xl border text-xs"
                                        :class="levelOwnerRole(lvl.id)
                                            ? 'border-amber-200 bg-amber-50/70 opacity-75 cursor-not-allowed'
                                            : 'border-slate-200/80 hover:bg-cyan-50/50 cursor-pointer'"
                                    >
                                        <div class="flex items-center gap-2.5">
                                            <input
                                                type="checkbox"
                                                :disabled="Boolean(levelOwnerRole(lvl.id))"
                                                :checked="levelLinkModal.selectedIds.includes(Number(lvl.id))"
                                                @change="toggleLevel(lvl.id)"
                                                class="rounded border-slate-300 text-cyan-600 disabled:opacity-50"
                                            >
                                            <span class="font-mono font-bold text-slate-800" x-text="`T${lvl.tier_rank} · ${lvl.code}`"></span>
                                            <span class="text-slate-700" x-text="lvl.name"></span>
                                        </div>
                                        <div class="flex items-center gap-1.5">
                                            <template x-if="levelOwnerRole(lvl.id)">
                                                <span class="text-[10px] px-2 py-0.5 rounded-md bg-amber-100 text-amber-800 font-mono" x-text="`Dipakai ${levelOwnerRole(lvl.id).code}`"></span>
                                            </template>
                                            <span class="text-[10px] px-2 py-0.5 rounded-md bg-slate-100 text-slate-600 font-mono" x-text="`${lvl.employees_count ?? 0} karyawan`"></span>
                                        </div>
                                    </label>
                                </template>
                            </div>
                        </div>
                    </template>
                </div>
                <div class="px-5 py-3.5 border-t border-slate-100 bg-white flex items-center justify-between text-xs shrink-0">
                    <span class="font-semibold text-slate-600 tabular-nums" x-text="`${levelLinkModal.selectedIds.length} level dipilih`"></span>
                    <div class="flex gap-2">
                        <button type="button" @click="levelLinkModal.open = false" class="px-4 py-2 rounded-xl border border-slate-200 text-slate-600 font-semibold">Batal</button>
                        <button type="button" :disabled="levelLinkModal.saving" @click="saveJobLevels()" class="px-4 py-2 rounded-xl bg-cyan-600 text-white font-semibold disabled:opacity-60" x-text="levelLinkModal.saving ? 'Menyimpan...' : 'Simpan Tautan'"></button>
                    </div>
                </div>
            </div>
        </div>
    </template>

    {{-- Modal Tautkan Role ke Gudang --}}
    <template x-teleport="body">
        <div x-cloak x-show="warehouseModal.open" @keydown.escape.window="warehouseModal.open = false" class="inv-modal-backdrop flex items-center justify-center p-4 overflow-y-auto overscroll-contain">
            <div @click.outside="warehouseModal.open = false" class="bg-white rounded-2xl max-w-xl w-full max-h-[88dvh] flex flex-col overflow-hidden shadow-2xl border border-slate-200">
                <div class="px-6 py-4 bg-slate-950 text-white flex items-center justify-between shrink-0">
                    <div>
                        <h3 class="text-sm font-bold" x-text="`Akses Gudang · ${warehouseModal.roleCode}`"></h3>
                        <p class="text-[11px] text-slate-400">Pilih 1 atau lebih gudang yang boleh diakses role ini (mis. WH-IT untuk Admin Gudang IT).</p>
                    </div>
                    <button type="button" @click="warehouseModal.open = false" class="text-slate-400 hover:text-white text-xs">✕</button>
                </div>

                <div class="px-5 py-3 border-b border-slate-100 bg-slate-50 shrink-0 flex items-center gap-2 text-xs">
                    <input type="text" x-model="warehouseModal.query" placeholder="Cari kode atau nama gudang..." class="flex-1 rounded-xl border border-slate-200 bg-white px-3 py-2 focus:outline-none focus:border-emerald-500">
                    <button type="button" @click="setAllWarehouses(true)" class="px-2.5 py-2 rounded-xl border border-slate-200 bg-white hover:bg-slate-100 font-semibold text-slate-700">Pilih Semua</button>
                    <button type="button" @click="warehouseModal.selectedIds = []" class="px-2.5 py-2 rounded-xl border border-slate-200 bg-white hover:bg-slate-100 font-semibold text-slate-600">Kosongkan</button>
                </div>

                <div class="flex-1 min-h-0 overflow-y-auto overscroll-contain p-4 space-y-1.5 text-xs">
                    <template x-for="wh in filteredWarehouses" :key="wh.id">
                        <label
                            class="flex items-center justify-between gap-3 px-3.5 py-2.5 rounded-xl border cursor-pointer transition"
                            :class="warehouseModal.selectedIds.includes(Number(wh.id))
                                ? 'border-emerald-300 bg-emerald-50/70 text-slate-900'
                                : 'border-slate-200/80 bg-white hover:bg-slate-50 text-slate-700'"
                        >
                            <div class="flex items-center gap-3 min-w-0">
                                <input
                                    type="checkbox"
                                    :checked="warehouseModal.selectedIds.includes(Number(wh.id))"
                                    @change="toggleWarehouse(wh.id)"
                                    class="h-4 w-4 rounded border-slate-300 text-emerald-600 shrink-0"
                                >
                                <div class="min-w-0">
                                    <p class="font-mono font-bold text-slate-900" x-text="wh.code"></p>
                                    <p class="text-[11px] text-slate-500 truncate" x-text="wh.name"></p>
                                </div>
                            </div>
                            <span
                                class="px-2 py-0.5 rounded-md text-[10px] font-mono font-bold shrink-0"
                                :class="wh.is_mrp_included ? 'bg-cyan-100 text-cyan-800' : 'bg-slate-100 text-slate-600'"
                                x-text="wh.is_mrp_included ? 'MRP' : 'NON-MRP'"
                            ></span>
                        </label>
                    </template>
                </div>

                <div class="px-5 py-3.5 border-t border-slate-100 bg-white flex items-center justify-between text-xs shrink-0">
                    <span class="font-semibold text-slate-600 tabular-nums" x-text="`${warehouseModal.selectedIds.length} gudang dipilih`"></span>
                    <div class="flex gap-2">
                        <button type="button" @click="warehouseModal.open = false" class="px-4 py-2 rounded-xl border border-slate-200 text-slate-600 font-semibold">Batal</button>
                        <button type="button" :disabled="warehouseModal.saving" @click="saveWarehouses()" class="px-4 py-2 rounded-xl bg-emerald-600 hover:bg-emerald-700 text-white font-semibold disabled:opacity-60" x-text="warehouseModal.saving ? 'Menyimpan...' : 'Simpan Gudang'"></button>
                    </div>
                </div>
            </div>
        </div>
    </template>

    {{-- Modal Tautkan Role ke Work Center / Lini WIP --}}
    <template x-teleport="body">
        <div x-cloak x-show="workCenterModal.open" @keydown.escape.window="workCenterModal.open = false" class="inv-modal-backdrop flex items-center justify-center p-4 overflow-y-auto overscroll-contain">
            <div @click.outside="workCenterModal.open = false" class="bg-white rounded-2xl max-w-xl w-full max-h-[88dvh] flex flex-col overflow-hidden shadow-2xl border border-slate-200">
                <div class="px-6 py-4 bg-slate-950 text-white flex items-center justify-between shrink-0">
                    <div>
                        <h3 class="text-sm font-bold" x-text="`Mapping Lini / WIP · ${workCenterModal.roleCode}`"></h3>
                        <p class="text-[11px] text-slate-400">Menentukan lini yang tampil di /production/wip dan hak Input WIP per lini.</p>
                    </div>
                    <button type="button" @click="workCenterModal.open = false" class="text-slate-400 hover:text-white text-xs">✕</button>
                </div>

                <div class="px-5 py-3 border-b border-slate-100 bg-slate-50 shrink-0 flex items-center gap-2 text-xs">
                    <input type="text" x-model="workCenterModal.query" placeholder="Cari kode atau nama work center..." class="flex-1 rounded-xl border border-slate-200 bg-white px-3 py-2 focus:outline-none focus:border-amber-500">
                    <button type="button" @click="setAllWorkCenters(true)" class="px-2.5 py-2 rounded-xl border border-slate-200 bg-white hover:bg-slate-100 font-semibold text-slate-700">Pilih Semua</button>
                    <button type="button" @click="workCenterModal.selectedIds = []; workCenterModal.recordIds = []" class="px-2.5 py-2 rounded-xl border border-slate-200 bg-white hover:bg-slate-100 font-semibold text-slate-600">Kosongkan</button>
                </div>

                <div class="flex-1 min-h-0 overflow-y-auto overscroll-contain p-4 space-y-1.5 text-xs">
                    <template x-if="filteredWorkCenters.length === 0">
                        <p class="py-6 text-center text-slate-400">Tidak ada work center aktif yang tersedia.</p>
                    </template>
                    <template x-for="wc in filteredWorkCenters" :key="wc.id">
                        <div
                            class="flex items-center justify-between gap-3 px-3.5 py-2.5 rounded-xl border transition"
                            :class="workCenterModal.selectedIds.includes(Number(wc.id))
                                ? 'border-amber-300 bg-amber-50/70 text-slate-900'
                                : 'border-slate-200/80 bg-white text-slate-700'"
                        >
                            <label class="flex items-center gap-3 min-w-0 cursor-pointer flex-1">
                                <input
                                    type="checkbox"
                                    :checked="workCenterModal.selectedIds.includes(Number(wc.id))"
                                    @change="toggleWorkCenter(wc.id)"
                                    class="h-4 w-4 rounded border-slate-300 text-amber-600 shrink-0"
                                >
                                <div class="min-w-0">
                                    <p class="font-mono font-bold text-slate-900" x-text="wc.code"></p>
                                    <p class="text-[11px] text-slate-500 truncate" x-text="wc.name"></p>
                                </div>
                            </label>
                            <label class="inline-flex items-center gap-1.5 text-[11px] font-semibold text-slate-700 shrink-0 cursor-pointer">
                                <input
                                    type="checkbox"
                                    :disabled="!workCenterModal.selectedIds.includes(Number(wc.id))"
                                    :checked="workCenterModal.recordIds.includes(Number(wc.id))"
                                    @change="toggleWorkCenterRecord(wc.id)"
                                    class="h-4 w-4 rounded border-slate-300 text-emerald-600 disabled:opacity-40"
                                >
                                <span>Input WIP</span>
                            </label>
                        </div>
                    </template>
                </div>

                <div class="px-5 py-3.5 border-t border-slate-100 bg-white flex items-center justify-between text-xs shrink-0">
                    <span class="font-semibold text-slate-600 tabular-nums" x-text="`${workCenterModal.selectedIds.length} lini dipilih · ${workCenterModal.recordIds.length} input WIP`"></span>
                    <div class="flex gap-2">
                        <button type="button" @click="workCenterModal.open = false" class="px-4 py-2 rounded-xl border border-slate-200 text-slate-600 font-semibold">Batal</button>
                        <button type="button" :disabled="workCenterModal.saving" @click="saveWorkCenters()" class="px-4 py-2 rounded-xl bg-amber-600 hover:bg-amber-700 text-white font-semibold disabled:opacity-60" x-text="workCenterModal.saving ? 'Menyimpan...' : 'Simpan Lini WIP'"></button>
                    </div>
                </div>
            </div>
        </div>
    </template>

    {{-- Modal Tautkan Role ke Kategori Item PR --}}
    <template x-teleport="body">
        <div x-cloak x-show="itemCategoryModal.open" @keydown.escape.window="itemCategoryModal.open = false" class="inv-modal-backdrop flex items-center justify-center p-4 overflow-y-auto overscroll-contain">
            <div @click.outside="itemCategoryModal.open = false" class="bg-white rounded-2xl max-w-xl w-full max-h-[88dvh] flex flex-col overflow-hidden shadow-2xl border border-slate-200">
                <div class="px-6 py-4 bg-slate-950 text-white flex items-center justify-between shrink-0">
                    <div>
                        <h3 class="text-sm font-bold" x-text="`Akses Kategori Item PR · ${itemCategoryModal.roleCode}`"></h3>
                        <p class="text-[11px] text-slate-400">Pilih kategori barang yang boleh dibuatkan PR oleh role ini (mis. IT untuk role IT_PR).</p>
                    </div>
                    <button type="button" @click="itemCategoryModal.open = false" class="text-slate-400 hover:text-white text-xs">✕</button>
                </div>

                <div class="px-5 py-3 border-b border-slate-100 bg-slate-50 shrink-0 flex items-center gap-2 text-xs">
                    <input type="text" x-model="itemCategoryModal.query" placeholder="Cari kode atau nama kategori item..." class="flex-1 rounded-xl border border-slate-200 bg-white px-3 py-2 focus:outline-none focus:border-violet-500">
                    <button type="button" @click="setAllItemCategories(true)" class="px-2.5 py-2 rounded-xl border border-slate-200 bg-white hover:bg-slate-100 font-semibold text-slate-700">Pilih Semua</button>
                    <button type="button" @click="itemCategoryModal.selectedIds = []" class="px-2.5 py-2 rounded-xl border border-slate-200 bg-white hover:bg-slate-100 font-semibold text-slate-600">Kosongkan</button>
                </div>

                <div class="flex-1 min-h-0 overflow-y-auto overscroll-contain p-4 space-y-1.5 text-xs">
                    <template x-if="filteredItemCategories.length === 0">
                        <p class="py-6 text-center text-slate-400">Tidak ada kategori item yang tersedia.</p>
                    </template>
                    <template x-for="cat in filteredItemCategories" :key="cat.id">
                        <label
                            class="flex items-center justify-between gap-3 px-3.5 py-2.5 rounded-xl border cursor-pointer transition"
                            :class="itemCategoryModal.selectedIds.includes(Number(cat.id))
                                ? 'border-violet-300 bg-violet-50/70 text-slate-900'
                                : 'border-slate-200/80 bg-white hover:bg-slate-50 text-slate-700'"
                        >
                            <div class="flex items-center gap-3 min-w-0">
                                <input
                                    type="checkbox"
                                    :checked="itemCategoryModal.selectedIds.includes(Number(cat.id))"
                                    @change="toggleItemCategory(cat.id)"
                                    class="h-4 w-4 rounded border-slate-300 text-violet-600 shrink-0"
                                >
                                <div class="min-w-0">
                                    <p class="font-mono font-bold text-slate-900" x-text="cat.code || '-'"></p>
                                    <p class="text-[11px] text-slate-500 truncate" x-text="cat.name"></p>
                                </div>
                            </div>
                            <span class="px-2 py-0.5 rounded-md text-[10px] font-mono font-bold bg-violet-100 text-violet-800 shrink-0">PR</span>
                        </label>
                    </template>
                </div>

                <div class="px-5 py-3.5 border-t border-slate-100 bg-white flex items-center justify-between text-xs shrink-0">
                    <span class="font-semibold text-slate-600 tabular-nums" x-text="`${itemCategoryModal.selectedIds.length} kategori dipilih`"></span>
                    <div class="flex gap-2">
                        <button type="button" @click="itemCategoryModal.open = false" class="px-4 py-2 rounded-xl border border-slate-200 text-slate-600 font-semibold">Batal</button>
                        <button type="button" :disabled="itemCategoryModal.saving" @click="saveItemCategories()" class="px-4 py-2 rounded-xl bg-violet-600 hover:bg-violet-700 text-white font-semibold disabled:opacity-60" x-text="itemCategoryModal.saving ? 'Menyimpan...' : 'Simpan Kategori PR'"></button>
                    </div>
                </div>
            </div>
        </div>
    </template>
    @endif
</div>

<script>
    function roleAccessManager(cfg) {
        const menuOrder = [
            'menu.dashboard.view',
            'menu.sales_order.view',
            'menu.pr.view',
            'menu.po.view',
            'menu.purchasing.view',
            'menu.ppic.view',
            'menu.production_wip.view',
            'menu.warehouse.view',
            'menu.warehouse_stocks.view',
            'menu.qc.view',
            'menu.master.view',
            'menu.departments.view',
            'menu.employees.view',
            'menu.roles.view',
            'menu.currencies.view',
            'menu.items.view',
            'menu.units.view',
            'menu.boms.view',
            'menu.work_centers.view',
            'menu.qc_parameters.view',
        ];

        const moduleLabels = {
            sales_order: 'Sales Order (SO)',
            pr: 'Purchase Requisition',
            purchase_requisitions: 'Purchase Requisition',
            po: 'Purchase Order & GRN',
            purchasing: 'Purchasing',
            ppic: 'PPIC & Produksi',
            production_wip: 'WIP per Line',
            warehouse: 'Gudang & Material Issue',
            warehouse_stocks: 'Stok Gudang & BC',
            qc: 'Quality Control',
            departments: 'Departemen & Level',
            employees: 'Karyawan',
            roles: 'Hak Akses Role',
            currencies: 'Currency',
            items: 'Master Item / SKU',
            units: 'Satuan (UOM)',
            boms: 'Bill of Materials (BOM)',
            work_centers: 'Work Center / Lini',
            qc_parameters: 'Standar QC',
            master: 'Master Data',
        };

        const uniqueIds = (arr) => Array.from(new Set((arr || []).map(v => Number(v)).filter(v => Number.isFinite(v) && v > 0)));
        const uniqueById = (arr) => {
            const seen = new Set();
            return (arr || []).filter(item => {
                const id = Number(item?.id);
                if (!id || seen.has(id)) return false;
                seen.add(id);
                return true;
            });
        };

        return {
            search: '',
            roles: cfg.roles || [],
            permissions: uniqueById(cfg.permissions || []),
            departments: uniqueById(cfg.departments || []),
            warehouses: uniqueById(cfg.warehouses || []),
            workCenters: uniqueById(cfg.workCenters || []),
            itemCategories: uniqueById(cfg.itemCategories || []),
            linkedLevelsCount: cfg.linkedLevelsCount || 0,
            csrfToken: cfg.csrfToken,
            canCreate: Boolean(cfg.canCreate),
            canUpdate: Boolean(cfg.canUpdate),
            canDelete: Boolean(cfg.canDelete),
            urls: cfg.urls,
            uniqueIds,
            uniqueById,
            roleModal: { open: false, isEdit: false, action: '', form: { code: '', name: '', description: '', is_active: true } },
            permModal: {
                open: false,
                saving: false,
                tab: 'modules',
                roleId: null,
                roleCode: '',
                roleName: '',
                query: '',
                selectedIds: [],
            },
            levelLinkModal: { open: false, saving: false, roleId: null, roleCode: '', query: '', selectedIds: [] },
            warehouseModal: { open: false, saving: false, roleId: null, roleCode: '', query: '', selectedIds: [] },
            workCenterModal: { open: false, saving: false, roleId: null, roleCode: '', query: '', selectedIds: [], recordIds: [] },
            itemCategoryModal: { open: false, saving: false, roleId: null, roleCode: '', query: '', selectedIds: [] },
            init() {
                const shell = document.body._x_dataStack?.[0];
                if (cfg.flashToast && shell?.notify) {
                    shell.notify(cfg.flashToast.title, cfg.flashToast.message);
                }

                const syncLock = () => {
                    const anyOpen = Boolean(
                        this.roleModal.open
                        || this.permModal.open
                        || this.levelLinkModal.open
                        || this.warehouseModal.open
                        || this.workCenterModal.open
                        || this.itemCategoryModal.open
                    );
                    window.dispatchEvent(new CustomEvent('inv-modal-toggle', { detail: { open: anyOpen } }));
                };
                this.$watch('roleModal.open', syncLock);
                this.$watch('permModal.open', syncLock);
                this.$watch('levelLinkModal.open', syncLock);
                this.$watch('warehouseModal.open', syncLock);
                this.$watch('workCenterModal.open', syncLock);
                this.$watch('itemCategoryModal.open', syncLock);
            },
            get filteredRoles() {
                const q = this.search.trim().toLowerCase();
                if (!q) return this.roles;
                return this.roles.filter(r =>
                    [r.code, r.name, r.description].some(v => (v || '').toLowerCase().includes(q))
                    || (r.permissions || []).some(p => (p.code || '').toLowerCase().includes(q))
                    || (r.job_levels || []).some(l => [l.code, l.name, l.department?.code].some(v => (v || '').toLowerCase().includes(q)))
                    || (r.warehouses || []).some(w => [w.code, w.name].some(v => (v || '').toLowerCase().includes(q)))
                    || (r.work_centers || []).some(wc => [wc.code, wc.name].some(v => (v || '').toLowerCase().includes(q)))
                    || (r.item_categories || []).some(c => [c.code, c.name].some(v => (v || '').toLowerCase().includes(q)))
                );
            },
            isMenuPermission(p) {
                const mod = (p.module || '').toLowerCase();
                const code = (p.code || '').toLowerCase();
                return mod.startsWith('menu_') || code.startsWith('menu.');
            },
            resolveModuleKey(p) {
                const code = (p.code || '').toLowerCase();
                const mod = (p.module || 'general').toLowerCase();
                if (mod === 'master' && code.includes('.')) {
                    return code.split('.')[0];
                }
                return mod;
            },
            get menuPermissions() {
                return [...this.permissions]
                    .filter(p => this.isMenuPermission(p))
                    .sort((a, b) => {
                        const ia = menuOrder.indexOf((a.code || '').toLowerCase());
                        const ib = menuOrder.indexOf((b.code || '').toLowerCase());
                        if (ia !== -1 && ib !== -1) return ia - ib;
                        if (ia !== -1) return -1;
                        if (ib !== -1) return 1;
                        return (a.code || '').localeCompare(b.code || '');
                    });
            },
            get filteredMenuPermissions() {
                const q = this.permModal.query.trim().toLowerCase();
                if (!q) return this.menuPermissions;
                return this.menuPermissions.filter(p => [p.module, p.code, p.name].some(v => (v || '').toLowerCase().includes(q)));
            },
            get menuSelectedCount() {
                const selected = new Set(this.permModal.selectedIds);
                return this.menuPermissions.filter(p => selected.has(Number(p.id))).length;
            },
            get moduleSelectedTotal() {
                const selected = new Set(this.permModal.selectedIds);
                return this.permissions.filter(p => !this.isMenuPermission(p) && selected.has(Number(p.id))).length;
            },
            detectAction(p) {
                const raw = (p.action || '').trim().toUpperCase();
                if (raw === 'ALL') return 'ALL';
                if (raw === 'APPROVAL' || raw === 'CREATE_APPROVE') return 'APPROVE';
                if (raw) return raw;
                const code = (p.code || '').toLowerCase();
                if (code.endsWith('.all')) return 'ALL';
                if (code.includes('approve')) return 'APPROVE';
                if (code.includes('delete') || code.includes('destroy')) return 'DELETE';
                if (code.includes('update') || code.includes('edit')) return 'UPDATE';
                if (code.includes('create') || code.includes('store')) return 'CREATE';
                return 'VIEW';
            },
            get allMatrixRows() {
                const groups = new Map();

                for (const p of this.permissions) {
                    if (this.isMenuPermission(p)) continue;
                    const mod = this.resolveModuleKey(p);
                    if (!groups.has(mod)) groups.set(mod, []);
                    groups.get(mod).push(p);
                }

                const rows = [];
                for (const [module, rawItems] of groups.entries()) {
                    const items = uniqueById(rawItems);
                    const label = moduleLabels[module] ? `${moduleLabels[module]} (${module})` : module;
                    const slots = { ALL: null, VIEW: null, CREATE: null, UPDATE: null, DELETE: null, APPROVE: null };
                    const slotIds = new Set();
                    const extra = [];

                    for (const p of items) {
                        const act = this.detectAction(p);
                        const code = (p.code || '').toLowerCase();
                        if (act === 'ALL' || code.endsWith('.all')) {
                            if (!slots.ALL) {
                                slots.ALL = p;
                                slotIds.add(Number(p.id));
                            }
                        } else if (Object.prototype.hasOwnProperty.call(slots, act) && slots[act] === null) {
                            slots[act] = p;
                            slotIds.add(Number(p.id));
                        }
                    }

                    for (const p of items) {
                        if (!slotIds.has(Number(p.id))) {
                            extra.push(p);
                        }
                    }

                    const selected = new Set(this.permModal.selectedIds);
                    const selectedCount = items.filter(p => selected.has(Number(p.id))).length;
                    rows.push({ module, label, items, slots, extra, selectedCount, totalCount: items.length });
                }

                return rows.sort((a, b) => a.module.localeCompare(b.module));
            },
            get matrixRows() {
                const q = this.permModal.query.trim().toLowerCase();
                if (!q) return this.allMatrixRows;
                return this.allMatrixRows.filter(row =>
                    row.module.includes(q)
                    || row.label.toLowerCase().includes(q)
                    || row.items.some(p => [p.code, p.name, p.action].some(v => (v || '').toLowerCase().includes(q)))
                );
            },
            normalizePermissionIds(ids, { changedId = null, row = null, isAllSlot = false } = {}) {
                const next = new Set(uniqueIds(ids));

                for (const r of this.allMatrixRows) {
                    const allId = r.slots.ALL ? Number(r.slots.ALL.id) : null;
                    const standardIds = ['VIEW', 'CREATE', 'UPDATE', 'DELETE', 'APPROVE']
                        .map(k => r.slots[k] ? Number(r.slots[k].id) : null)
                        .filter(Boolean);

                    if (row && r.module === row.module && changedId !== null) {
                        if (isAllSlot && next.has(allId)) {
                            standardIds.forEach(id => next.delete(id));
                        } else if (!isAllSlot && standardIds.includes(changedId) && next.has(changedId)) {
                            if (allId) next.delete(allId);
                        }
                    } else if (allId && next.has(allId)) {
                        standardIds.forEach(id => next.delete(id));
                    }
                }

                return Array.from(next);
            },
            setListPerms(items, checked) {
                const ids = uniqueIds((items || []).map(p => p.id));
                const next = new Set(this.permModal.selectedIds);
                if (checked) {
                    ids.forEach(id => next.add(id));
                } else {
                    ids.forEach(id => next.delete(id));
                }
                this.permModal.selectedIds = this.normalizePermissionIds(Array.from(next));
            },
            setModulePerms(row, checked) {
                if (!row) return;
                const next = new Set(this.permModal.selectedIds);
                const allId = row.slots.ALL ? Number(row.slots.ALL.id) : null;
                const standardIds = ['VIEW', 'CREATE', 'UPDATE', 'DELETE', 'APPROVE']
                    .map(k => row.slots[k] ? Number(row.slots[k].id) : null)
                    .filter(Boolean);
                const extraIds = uniqueIds((row.extra || []).map(p => p.id));

                if (checked) {
                    if (allId) {
                        next.add(allId);
                        standardIds.forEach(id => next.delete(id));
                    } else {
                        standardIds.forEach(id => next.add(id));
                    }
                    extraIds.forEach(id => next.add(id));
                } else {
                    if (allId) next.delete(allId);
                    standardIds.forEach(id => next.delete(id));
                    extraIds.forEach(id => next.delete(id));
                }

                this.permModal.selectedIds = this.normalizePermissionIds(Array.from(next));
            },
            toggleMatrixSlot(row, col) {
                const perm = row.slots[col];
                if (!perm) return;
                const id = Number(perm.id);
                const next = new Set(this.permModal.selectedIds);
                const willCheck = !next.has(id);

                if (willCheck) {
                    next.add(id);
                } else {
                    next.delete(id);
                }

                this.permModal.selectedIds = this.normalizePermissionIds(Array.from(next), {
                    changedId: id,
                    row,
                    isAllSlot: col === 'ALL',
                });
            },
            applyPreset(action) {
                const targetIds = uniqueIds(
                    this.permissions
                        .filter(p => !this.isMenuPermission(p) && this.detectAction(p) === action)
                        .map(p => p.id)
                );
                const next = new Set([...this.permModal.selectedIds, ...targetIds]);
                this.permModal.selectedIds = this.normalizePermissionIds(Array.from(next));
            },
            get filteredLinkDepartments() {
                const q = this.levelLinkModal.query.trim().toLowerCase();
                if (!q) return this.departments;
                return this.departments.filter(d =>
                    [d.code, d.name].some(v => (v || '').toLowerCase().includes(q))
                    || (d.job_levels || []).some(l => [l.code, l.name].some(v => (v || '').toLowerCase().includes(q)))
                );
            },
            levelOwnerRole(levelId) {
                const targetId = Number(levelId);
                const currentRoleId = Number(this.levelLinkModal.roleId);
                return this.roles.find(r =>
                    Number(r.id) !== currentRoleId
                    && (r.job_levels || []).some(l => Number(l.id) === targetId)
                ) || null;
            },
            openRoleModal(role = null) {
                if (role && !this.canUpdate) return;
                if (!role && !this.canCreate) return;
                this.roleModal.isEdit = !!role;
                this.roleModal.action = role ? `${this.urls.roleUpdateBase}/${role.id}` : this.urls.roleStore;
                this.roleModal.form = role
                    ? { code: role.code, name: role.name, description: role.description || '', is_active: !!role.is_active }
                    : { code: '', name: '', description: '', is_active: true };
                this.roleModal.open = true;
            },
            openPermModal(role) {
                if (!this.canUpdate) return;
                const rawIds = uniqueIds((role.permissions || []).map(p => p.id));
                this.permModal = {
                    open: true,
                    saving: false,
                    tab: 'modules',
                    roleId: Number(role.id),
                    roleCode: role.code,
                    roleName: role.name,
                    query: '',
                    selectedIds: this.normalizePermissionIds(rawIds),
                };
            },
            togglePerm(id, row = null) {
                const num = Number(id);
                const next = new Set(this.permModal.selectedIds);
                if (next.has(num)) {
                    next.delete(num);
                } else {
                    next.add(num);
                }
                this.permModal.selectedIds = this.normalizePermissionIds(Array.from(next), {
                    changedId: num,
                    row,
                    isAllSlot: false,
                });
            },
            async savePermissions() {
                this.permModal.saving = true;
                try {
                    const cleanIds = this.normalizePermissionIds(this.permModal.selectedIds);
                    this.permModal.selectedIds = cleanIds;

                    const url = this.urls.permSyncTemplate.replace('__ROLE__', String(this.permModal.roleId));
                    const res = await fetch(url, {
                        method: 'POST',
                        headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': this.csrfToken },
                        body: JSON.stringify({ permission_ids: cleanIds }),
                    });
                    const data = await res.json();
                    if (!res.ok) throw new Error(data.message || 'Gagal menyimpan hak akses.');
                    if (Array.isArray(data.roles)) {
                        this.roles = data.roles;
                    } else if (data.role) {
                        data.role.permissions = uniqueById(data.role.permissions || []);
                        this.roles = this.roles.map(r => Number(r.id) === Number(data.role.id) ? data.role : r);
                    }
                    document.body._x_dataStack?.[0]?.notify?.('Berhasil', data.message);
                    this.permModal.open = false;
                } catch (e) {
                    document.body._x_dataStack?.[0]?.notify?.('Gagal', e.message);
                } finally {
                    this.permModal.saving = false;
                }
            },
            openLevelLinkModal(role) {
                if (!this.canUpdate) return;
                const ownIds = uniqueIds((role.job_levels || []).map(l => l.id)).filter(id => !this.levelOwnerRole(id));
                this.levelLinkModal = {
                    open: true,
                    saving: false,
                    roleId: Number(role.id),
                    roleCode: role.code,
                    query: '',
                    selectedIds: ownIds,
                };
            },
            toggleLevel(id) {
                const num = Number(id);
                const owner = this.levelOwnerRole(num);
                if (owner) {
                    document.body._x_dataStack?.[0]?.notify?.(
                        'Tautan Diblokir',
                        `Level ini sudah ditautkan ke role ${owner.code}.`
                    );
                    return;
                }
                const next = new Set(this.levelLinkModal.selectedIds);
                if (next.has(num)) {
                    next.delete(num);
                } else {
                    next.add(num);
                }
                this.levelLinkModal.selectedIds = Array.from(next);
            },
            async saveJobLevels() {
                this.levelLinkModal.saving = true;
                try {
                    const cleanIds = uniqueIds(this.levelLinkModal.selectedIds).filter(id => !this.levelOwnerRole(id));
                    this.levelLinkModal.selectedIds = cleanIds;

                    const url = this.urls.levelSyncTemplate.replace('__ROLE__', String(this.levelLinkModal.roleId));
                    const res = await fetch(url, {
                        method: 'POST',
                        headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': this.csrfToken },
                        body: JSON.stringify({ job_level_ids: cleanIds }),
                    });
                    const data = await res.json();
                    if (!res.ok) throw new Error(data.message || 'Gagal menyimpan tautan level.');
                    if (Array.isArray(data.roles)) {
                        this.roles = data.roles;
                    } else if (data.role) {
                        data.role.job_levels = uniqueById(data.role.job_levels || []);
                        this.roles = this.roles.map(r => Number(r.id) === Number(data.role.id) ? data.role : r);
                    }
                    if (typeof data.linked_levels_count === 'number') this.linkedLevelsCount = data.linked_levels_count;
                    document.body._x_dataStack?.[0]?.notify?.('Berhasil', data.message);
                    this.levelLinkModal.open = false;
                } catch (e) {
                    document.body._x_dataStack?.[0]?.notify?.('Gagal', e.message);
                } finally {
                    this.levelLinkModal.saving = false;
                }
            },
            get filteredWarehouses() {
                const q = this.warehouseModal.query.trim().toLowerCase();
                if (!q) return this.warehouses;
                return this.warehouses.filter(w => [w.code, w.name].some(v => (v || '').toLowerCase().includes(q)));
            },
            openWarehouseModal(role) {
                if (!this.canUpdate) return;
                this.warehouseModal = {
                    open: true,
                    saving: false,
                    roleId: Number(role.id),
                    roleCode: role.code,
                    query: '',
                    selectedIds: uniqueIds((role.warehouses || []).map(w => w.id)),
                };
            },
            toggleWarehouse(id) {
                const num = Number(id);
                const next = new Set(this.warehouseModal.selectedIds);
                if (next.has(num)) {
                    next.delete(num);
                } else {
                    next.add(num);
                }
                this.warehouseModal.selectedIds = Array.from(next);
            },
            setAllWarehouses(checked) {
                this.warehouseModal.selectedIds = checked ? uniqueIds(this.warehouses.map(w => w.id)) : [];
            },
            async saveWarehouses() {
                this.warehouseModal.saving = true;
                try {
                    const cleanIds = uniqueIds(this.warehouseModal.selectedIds);
                    this.warehouseModal.selectedIds = cleanIds;

                    const url = this.urls.warehouseSyncTemplate.replace('__ROLE__', String(this.warehouseModal.roleId));
                    const res = await fetch(url, {
                        method: 'POST',
                        headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': this.csrfToken },
                        body: JSON.stringify({ warehouse_ids: cleanIds }),
                    });
                    const data = await res.json();
                    if (!res.ok) throw new Error(data.message || 'Gagal menyimpan akses gudang.');
                    if (Array.isArray(data.roles)) {
                        this.roles = data.roles;
                    } else if (data.role) {
                        data.role.warehouses = uniqueById(data.role.warehouses || []);
                        this.roles = this.roles.map(r => Number(r.id) === Number(data.role.id) ? data.role : r);
                    }
                    document.body._x_dataStack?.[0]?.notify?.('Berhasil', data.message);
                    this.warehouseModal.open = false;
                } catch (e) {
                    document.body._x_dataStack?.[0]?.notify?.('Gagal', e.message);
                } finally {
                    this.warehouseModal.saving = false;
                }
            },
            get filteredWorkCenters() {
                const q = this.workCenterModal.query.trim().toLowerCase();
                if (!q) return this.workCenters;
                return this.workCenters.filter(wc => [wc.code, wc.name].some(v => (v || '').toLowerCase().includes(q)));
            },
            openWorkCenterModal(role) {
                if (!this.canUpdate) return;
                const assigned = uniqueById(role.work_centers || []);
                this.workCenterModal = {
                    open: true,
                    saving: false,
                    roleId: Number(role.id),
                    roleCode: role.code,
                    query: '',
                    selectedIds: assigned.map(wc => Number(wc.id)),
                    recordIds: assigned.filter(wc => Boolean(wc.can_record_wip)).map(wc => Number(wc.id)),
                };
            },
            toggleWorkCenter(id) {
                const num = Number(id);
                const next = new Set(this.workCenterModal.selectedIds);
                const rec = new Set(this.workCenterModal.recordIds);
                if (next.has(num)) {
                    next.delete(num);
                    rec.delete(num);
                } else {
                    next.add(num);
                    rec.add(num);
                }
                this.workCenterModal.selectedIds = Array.from(next);
                this.workCenterModal.recordIds = Array.from(rec);
            },
            toggleWorkCenterRecord(id) {
                const num = Number(id);
                if (!this.workCenterModal.selectedIds.includes(num)) return;
                const rec = new Set(this.workCenterModal.recordIds);
                if (rec.has(num)) {
                    rec.delete(num);
                } else {
                    rec.add(num);
                }
                this.workCenterModal.recordIds = Array.from(rec);
            },
            setAllWorkCenters(checked) {
                if (!checked) {
                    this.workCenterModal.selectedIds = [];
                    this.workCenterModal.recordIds = [];
                    return;
                }
                const allIds = uniqueIds(this.workCenters.map(wc => wc.id));
                this.workCenterModal.selectedIds = allIds;
                this.workCenterModal.recordIds = allIds;
            },
            async saveWorkCenters() {
                this.workCenterModal.saving = true;
                try {
                    const cleanIds = uniqueIds(this.workCenterModal.selectedIds);
                    const cleanRecordIds = uniqueIds(this.workCenterModal.recordIds).filter(id => cleanIds.includes(id));
                    this.workCenterModal.selectedIds = cleanIds;
                    this.workCenterModal.recordIds = cleanRecordIds;

                    const url = this.urls.workCenterSyncTemplate.replace('__ROLE__', String(this.workCenterModal.roleId));
                    const res = await fetch(url, {
                        method: 'POST',
                        headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': this.csrfToken },
                        body: JSON.stringify({
                            work_center_ids: cleanIds,
                            can_record_wip_ids: cleanRecordIds,
                        }),
                    });
                    const data = await res.json();
                    if (!res.ok) throw new Error(data.message || 'Gagal menyimpan mapping lini WIP.');
                    if (Array.isArray(data.roles)) {
                        this.roles = data.roles;
                    } else if (data.role) {
                        data.role.work_centers = uniqueById(data.role.work_centers || []);
                        this.roles = this.roles.map(r => Number(r.id) === Number(data.role.id) ? data.role : r);
                    }
                    document.body._x_dataStack?.[0]?.notify?.('Berhasil', data.message);
                    this.workCenterModal.open = false;
                } catch (e) {
                    document.body._x_dataStack?.[0]?.notify?.('Gagal', e.message);
                } finally {
                    this.workCenterModal.saving = false;
                }
            },
            get filteredItemCategories() {
                const q = this.itemCategoryModal.query.trim().toLowerCase();
                if (!q) return this.itemCategories;
                return this.itemCategories.filter(c => [c.code, c.name].some(v => (v || '').toLowerCase().includes(q)));
            },
            openItemCategoryModal(role) {
                if (!this.canUpdate) return;
                this.itemCategoryModal = {
                    open: true,
                    saving: false,
                    roleId: Number(role.id),
                    roleCode: role.code,
                    query: '',
                    selectedIds: uniqueIds((role.item_categories || []).map(c => c.id)),
                };
            },
            toggleItemCategory(id) {
                const num = Number(id);
                const next = new Set(this.itemCategoryModal.selectedIds);
                if (next.has(num)) {
                    next.delete(num);
                } else {
                    next.add(num);
                }
                this.itemCategoryModal.selectedIds = Array.from(next);
            },
            setAllItemCategories(checked) {
                this.itemCategoryModal.selectedIds = checked ? uniqueIds(this.itemCategories.map(c => c.id)) : [];
            },
            async saveItemCategories() {
                this.itemCategoryModal.saving = true;
                try {
                    const cleanIds = uniqueIds(this.itemCategoryModal.selectedIds);
                    this.itemCategoryModal.selectedIds = cleanIds;

                    const url = this.urls.itemCategorySyncTemplate.replace('__ROLE__', String(this.itemCategoryModal.roleId));
                    const res = await fetch(url, {
                        method: 'POST',
                        headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': this.csrfToken },
                        body: JSON.stringify({ item_category_ids: cleanIds }),
                    });
                    const data = await res.json();
                    if (!res.ok) throw new Error(data.message || 'Gagal menyimpan kategori item PR.');
                    if (Array.isArray(data.roles)) {
                        this.roles = data.roles;
                    } else if (data.role) {
                        data.role.item_categories = uniqueById(data.role.item_categories || []);
                        this.roles = this.roles.map(r => Number(r.id) === Number(data.role.id) ? data.role : r);
                    }
                    document.body._x_dataStack?.[0]?.notify?.('Berhasil', data.message);
                    this.itemCategoryModal.open = false;
                } catch (e) {
                    document.body._x_dataStack?.[0]?.notify?.('Gagal', e.message);
                } finally {
                    this.itemCategoryModal.saving = false;
                }
            },
        };
    }
</script>
@endsection