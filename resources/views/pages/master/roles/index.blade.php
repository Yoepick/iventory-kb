@extends('layouts.app')

@section('title', 'Hak Akses Role')
@section('page_title', 'Hak Akses Role')
@section('page_subtitle', 'Model relasi Role → Departemen & Level Jabatan ← Karyawan untuk kontrol tombol Approve & aksi')

@section('content')
<div
    x-data="roleAccessManager({
        roles: @js($roles),
        permissions: @js($permissions),
        departments: @js($departments),
        linkedLevelsCount: @js($stats['linked_levels']),
        csrfToken: @js(csrf_token()),
        urls: {
            roleStore: @js(route('master.roles.store')),
            roleUpdateBase: @js(url('/master/roles')),
            permSyncTemplate: @js(route('master.roles.permissions.sync', ['role' => '__ROLE__'])),
            levelSyncTemplate: @js(route('master.roles.levels.sync', ['role' => '__ROLE__'])),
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
            <p class="text-2xl font-extrabold text-slate-900 mt-2">{{ $stats['role_total'] }}</p>
        </div>
        <div class="relative overflow-hidden bg-white rounded-2xl border border-slate-200/90 p-4 shadow-sm">
            <div class="absolute inset-x-0 top-0 h-1 bg-emerald-500"></div>
            <p class="text-[11px] font-bold uppercase tracking-wider text-emerald-700">Role Aktif</p>
            <p class="text-2xl font-extrabold text-slate-900 mt-2">{{ $stats['role_active'] }}</p>
        </div>
        <div class="relative overflow-hidden bg-white rounded-2xl border border-slate-200/90 p-4 shadow-sm">
            <div class="absolute inset-x-0 top-0 h-1 bg-indigo-600"></div>
            <p class="text-[11px] font-bold uppercase tracking-wider text-indigo-700">Total Permission</p>
            <p class="text-2xl font-extrabold text-slate-900 mt-2">{{ $stats['permission_total'] }}</p>
        </div>
        <div class="relative overflow-hidden bg-white rounded-2xl border border-slate-200/90 p-4 shadow-sm">
            <div class="absolute inset-x-0 top-0 h-1 bg-cyan-500"></div>
            <p class="text-[11px] font-bold uppercase tracking-wider text-cyan-700">Level Tertaut</p>
            <p class="text-2xl font-extrabold text-slate-900 mt-2" x-text="linkedLevelsCount"></p>
        </div>
    </div>

    {{-- Filter & Action Bar --}}
    <div class="bg-white rounded-2xl border border-slate-200/90 p-4 shadow-sm flex flex-wrap items-center justify-between gap-3">
        <div class="relative w-full sm:w-72">
            <span class="pointer-events-none absolute inset-y-0 left-3 flex items-center text-slate-400 text-xs">⌕</span>
            <input type="text" x-model="search" placeholder="Cari role, permission, atau departemen..." class="w-full text-xs rounded-xl border border-slate-200 bg-slate-50/60 focus:bg-white pl-8 pr-3.5 py-2 focus:outline-none focus:border-indigo-500">
        </div>
        <button type="button" @click="openRoleModal()" class="px-4 py-2 rounded-xl bg-gradient-to-r from-indigo-600 to-cyan-600 text-white text-xs font-semibold shadow-sm">+ Tambah Role</button>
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
                        <button type="button" @click="openPermModal(role)" class="px-3 py-1.5 rounded-xl border border-indigo-200 bg-indigo-50 hover:bg-indigo-100 text-indigo-800 font-semibold transition inline-flex items-center gap-1.5">
                            <span>Hak Akses</span>
                            <span class="px-1.5 rounded-full bg-indigo-700 text-white text-[10px] font-mono" x-text="(role.permissions || []).length"></span>
                        </button>
                        <button type="button" @click="openLevelLinkModal(role)" class="px-3 py-1.5 rounded-xl border border-cyan-200 bg-cyan-50 hover:bg-cyan-100 text-cyan-800 font-semibold transition inline-flex items-center gap-1.5">
                            <span>Departemen / Level</span>
                            <span class="px-1.5 rounded-full bg-cyan-700 text-white text-[10px] font-mono" x-text="(role.job_levels || []).length"></span>
                        </button>
                        <button type="button" @click="openRoleModal(role)" class="px-3 py-1.5 rounded-xl border border-slate-200 bg-white hover:bg-slate-50 text-slate-700 font-semibold">Edit</button>
                        <form :action="`${urls.roleUpdateBase}/${role.id}`" method="POST" class="inline" onsubmit="return confirm('Hapus role ini?')">
                            @csrf
                            @method('DELETE')
                            <button type="submit" class="px-3 py-1.5 rounded-xl border border-rose-200 bg-rose-50 hover:bg-rose-100 text-rose-700 font-semibold">Hapus</button>
                        </form>
                    </div>
                </div>

                <div class="px-5 py-3 border-t border-slate-100 grid md:grid-cols-2 gap-3 text-[11px] bg-slate-50/40">
                    <div>
                        <p class="font-bold text-slate-500 uppercase tracking-wider text-[10px] mb-1.5">Permission Aktif</p>
                        <div class="flex flex-wrap gap-1">
                            <template x-if="!(role.permissions && role.permissions.length)">
                                <span class="text-slate-400 italic">Belum ada permission dipilih.</span>
                            </template>
                            <template x-for="p in (role.permissions || [])" :key="p.id">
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
                            <template x-for="lvl in (role.job_levels || [])" :key="lvl.id">
                                <span class="px-2 py-0.5 rounded-md bg-cyan-50 text-cyan-900 border border-cyan-200/80 font-mono text-[10px]" x-text="`${lvl.department?.code || '-'} / ${lvl.code} (${lvl.employees_count ?? 0} emp)`"></span>
                            </template>
                        </div>
                    </div>
                </div>
            </div>
        </template>
    </div>

    {{-- Modal Tambah/Edit Role --}}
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

    {{-- Modal Hak Akses (Permission) --}}
    <template x-teleport="body">
        <div x-cloak x-show="permModal.open" @keydown.escape.window="permModal.open = false" class="inv-modal-backdrop flex items-center justify-center p-4 overflow-y-auto overscroll-contain">
            <div @click.outside="permModal.open = false" class="bg-white rounded-2xl max-w-2xl w-full max-h-[90dvh] flex flex-col overflow-hidden shadow-2xl border border-slate-200">
                <div class="px-6 py-4 bg-slate-950 text-white flex items-center justify-between shrink-0">
                    <div>
                        <h3 class="text-sm font-bold" x-text="`Atur Hak Akses · ${permModal.roleCode}`"></h3>
                        <p class="text-[11px] text-slate-400" x-text="permModal.roleName"></p>
                    </div>
                    <button type="button" @click="permModal.open = false" class="text-slate-400 hover:text-white text-xs">✕</button>
                </div>
                <div class="px-5 py-3 border-b border-slate-100 bg-slate-50 shrink-0">
                    <input type="text" x-model="permModal.query" placeholder="Cari modul, kode (mis. approve), atau nama permission..." class="w-full text-xs rounded-xl border border-slate-200 bg-white px-3 py-2 focus:outline-none focus:border-indigo-500">
                </div>
                <div class="flex-1 min-h-0 overflow-y-auto overscroll-contain divide-y divide-slate-100">
                    <template x-for="p in filteredPermissions" :key="p.id">
                        <label class="flex items-center justify-between gap-3 px-5 py-2.5 hover:bg-indigo-50/50 cursor-pointer text-xs">
                            <div class="flex items-center gap-3">
                                <input type="checkbox" :checked="permModal.selectedIds.includes(Number(p.id))" @change="togglePerm(p.id)" class="rounded border-slate-300 text-indigo-600">
                                <div>
                                    <p class="font-semibold text-slate-900" x-text="p.name"></p>
                                    <p class="text-[10px] font-mono text-slate-500" x-text="p.code"></p>
                                </div>
                            </div>
                            <span class="px-2 py-0.5 rounded-md bg-slate-100 text-slate-600 font-mono text-[10px] uppercase" x-text="p.module"></span>
                        </label>
                    </template>
                </div>
                <div class="px-5 py-3.5 border-t border-slate-100 bg-white flex items-center justify-between text-xs shrink-0">
                    <span class="font-semibold text-slate-600" x-text="`${permModal.selectedIds.length} permission dipilih`"></span>
                    <div class="flex gap-2">
                        <button type="button" @click="permModal.open = false" class="px-4 py-2 rounded-xl border border-slate-200 text-slate-600 font-semibold">Batal</button>
                        <button type="button" :disabled="permModal.saving" @click="savePermissions()" class="px-4 py-2 rounded-xl bg-indigo-600 text-white font-semibold disabled:opacity-60" x-text="permModal.saving ? 'Menyimpan...' : 'Simpan Hak Akses'"></button>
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
                        <p class="text-[11px] text-slate-400">Karyawan pada level yang dicentang otomatis mewarisi hak akses role ini.</p>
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
                                <template x-for="lvl in (dept.job_levels || [])" :key="lvl.id">
                                    <label class="flex items-center justify-between gap-2 px-3 py-2 rounded-xl border border-slate-200/80 hover:bg-cyan-50/50 cursor-pointer text-xs">
                                        <div class="flex items-center gap-2.5">
                                            <input type="checkbox" :checked="levelLinkModal.selectedIds.includes(Number(lvl.id))" @change="toggleLevel(lvl.id)" class="rounded border-slate-300 text-cyan-600">
                                            <span class="font-mono font-bold text-slate-800" x-text="`T${lvl.tier_rank} · ${lvl.code}`"></span>
                                            <span class="text-slate-700" x-text="lvl.name"></span>
                                        </div>
                                        <span class="text-[10px] px-2 py-0.5 rounded-md bg-slate-100 text-slate-600 font-mono" x-text="`${lvl.employees_count ?? 0} karyawan`"></span>
                                    </label>
                                </template>
                            </div>
                        </div>
                    </template>
                </div>
                <div class="px-5 py-3.5 border-t border-slate-100 bg-white flex items-center justify-between text-xs shrink-0">
                    <span class="font-semibold text-slate-600" x-text="`${levelLinkModal.selectedIds.length} level dipilih`"></span>
                    <div class="flex gap-2">
                        <button type="button" @click="levelLinkModal.open = false" class="px-4 py-2 rounded-xl border border-slate-200 text-slate-600 font-semibold">Batal</button>
                        <button type="button" :disabled="levelLinkModal.saving" @click="saveJobLevels()" class="px-4 py-2 rounded-xl bg-cyan-600 text-white font-semibold disabled:opacity-60" x-text="levelLinkModal.saving ? 'Menyimpan...' : 'Simpan Tautan'"></button>
                    </div>
                </div>
            </div>
        </div>
    </template>
</div>

<script>
    function roleAccessManager(cfg) {
        return {
            search: '',
            roles: cfg.roles || [],
            permissions: cfg.permissions || [],
            departments: cfg.departments || [],
            linkedLevelsCount: cfg.linkedLevelsCount || 0,
            csrfToken: cfg.csrfToken,
            urls: cfg.urls,
            roleModal: { open: false, isEdit: false, action: '', form: { code: '', name: '', description: '', is_active: true } },
            permModal: { open: false, saving: false, roleId: null, roleCode: '', roleName: '', query: '', selectedIds: [] },
            levelLinkModal: { open: false, saving: false, roleId: null, roleCode: '', query: '', selectedIds: [] },
            init() {
                const shell = document.body._x_dataStack?.[0];
                if (cfg.flashToast && shell?.notify) {
                    shell.notify(cfg.flashToast.title, cfg.flashToast.message);
                }
            },
            get filteredRoles() {
                const q = this.search.trim().toLowerCase();
                if (!q) return this.roles;
                return this.roles.filter(r =>
                    [r.code, r.name, r.description].some(v => (v || '').toLowerCase().includes(q))
                    || (r.permissions || []).some(p => p.code.toLowerCase().includes(q))
                    || (r.job_levels || []).some(l => [l.code, l.name, l.department?.code].some(v => (v || '').toLowerCase().includes(q)))
                );
            },
            get filteredPermissions() {
                const q = this.permModal.query.trim().toLowerCase();
                if (!q) return this.permissions;
                return this.permissions.filter(p => [p.module, p.action, p.code, p.name].some(v => (v || '').toLowerCase().includes(q)));
            },
            get filteredLinkDepartments() {
                const q = this.levelLinkModal.query.trim().toLowerCase();
                if (!q) return this.departments;
                return this.departments.filter(d =>
                    [d.code, d.name].some(v => (v || '').toLowerCase().includes(q))
                    || (d.job_levels || []).some(l => [l.code, l.name].some(v => (v || '').toLowerCase().includes(q)))
                );
            },
            openRoleModal(role = null) {
                this.roleModal.isEdit = !!role;
                this.roleModal.action = role ? `${this.urls.roleUpdateBase}/${role.id}` : this.urls.roleStore;
                this.roleModal.form = role
                    ? { code: role.code, name: role.name, description: role.description || '', is_active: !!role.is_active }
                    : { code: '', name: '', description: '', is_active: true };
                this.roleModal.open = true;
            },
            openPermModal(role) {
                this.permModal = {
                    open: true,
                    saving: false,
                    roleId: Number(role.id),
                    roleCode: role.code,
                    roleName: role.name,
                    query: '',
                    selectedIds: (role.permissions || []).map(p => Number(p.id)),
                };
            },
            togglePerm(id) {
                const num = Number(id);
                this.permModal.selectedIds = this.permModal.selectedIds.includes(num)
                    ? this.permModal.selectedIds.filter(x => x !== num)
                    : [...this.permModal.selectedIds, num];
            },
            async savePermissions() {
                this.permModal.saving = true;
                try {
                    const url = this.urls.permSyncTemplate.replace('__ROLE__', String(this.permModal.roleId));
                    const res = await fetch(url, {
                        method: 'POST',
                        headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': this.csrfToken },
                        body: JSON.stringify({ permission_ids: this.permModal.selectedIds }),
                    });
                    const data = await res.json();
                    if (!res.ok) throw new Error(data.message || 'Gagal menyimpan hak akses.');
                    this.roles = this.roles.map(r => Number(r.id) === Number(data.role.id) ? data.role : r);
                    document.body._x_dataStack?.[0]?.notify?.('Berhasil', data.message);
                    this.permModal.open = false;
                } catch (e) {
                    document.body._x_dataStack?.[0]?.notify?.('Gagal', e.message);
                } finally {
                    this.permModal.saving = false;
                }
            },
            openLevelLinkModal(role) {
                this.levelLinkModal = {
                    open: true,
                    saving: false,
                    roleId: Number(role.id),
                    roleCode: role.code,
                    query: '',
                    selectedIds: (role.job_levels || []).map(l => Number(l.id)),
                };
            },
            toggleLevel(id) {
                const num = Number(id);
                this.levelLinkModal.selectedIds = this.levelLinkModal.selectedIds.includes(num)
                    ? this.levelLinkModal.selectedIds.filter(x => x !== num)
                    : [...this.levelLinkModal.selectedIds, num];
            },
            async saveJobLevels() {
                this.levelLinkModal.saving = true;
                try {
                    const url = this.urls.levelSyncTemplate.replace('__ROLE__', String(this.levelLinkModal.roleId));
                    const res = await fetch(url, {
                        method: 'POST',
                        headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': this.csrfToken },
                        body: JSON.stringify({ job_level_ids: this.levelLinkModal.selectedIds }),
                    });
                    const data = await res.json();
                    if (!res.ok) throw new Error(data.message || 'Gagal menyimpan tautan level.');
                    this.roles = this.roles.map(r => Number(r.id) === Number(data.role.id) ? data.role : r);
                    if (typeof data.linked_levels_count === 'number') this.linkedLevelsCount = data.linked_levels_count;
                    document.body._x_dataStack?.[0]?.notify?.('Berhasil', data.message);
                    this.levelLinkModal.open = false;
                } catch (e) {
                    document.body._x_dataStack?.[0]?.notify?.('Gagal', e.message);
                } finally {
                    this.levelLinkModal.saving = false;
                }
            },
        };
    }
</script>
@endsection