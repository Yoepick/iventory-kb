@extends('layouts.app')

@section('title', 'Master Karyawan')
@section('page_title', 'Master Karyawan')
@section('page_subtitle', 'Kelola data karyawan, kredensial login, foto profil, serta relasi departemen & jabatan')

@section('content')
@php
    $authUser = auth()->user();
    $authEmp = $authUser instanceof \App\Models\Employee
        ? $authUser
        : ($authUser?->employee ?? $authUser);

    if ($authEmp && method_exists($authEmp, 'loadMissing')) {
        $authEmp->loadMissing('jobLevel.roles.permissions');
    }

    $hasEmployeePerm = function (string $action) use ($authEmp): bool {
        if (
            \App\Support\PermissionGate::allows('employee', $action)
            || \App\Support\PermissionGate::allows('employees', $action)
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
            'view'   => ['menu.employees.view', 'employees.view', 'employee.view', 'employees.all', 'employee.all', 'menu.master.view'],
            'create' => ['employees.create', 'employee.create', 'employees.all', 'employee.all'],
            'update' => ['employees.update', 'employee.update', 'employees.all', 'employee.all'],
            'delete' => ['employees.delete', 'employee.delete', 'employees.all', 'employee.all'],
            default  => ["employees.{$action}", "employee.{$action}", 'employees.all', 'employee.all'],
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

    $canCreateEmployee = $hasEmployeePerm('create');
    $canUpdateEmployee = $hasEmployeePerm('update');
    $canDeleteEmployee = $hasEmployeePerm('delete');

    $employeePayload = $employees->getCollection()->map(function ($e) {
        return [
            'id' => $e->id,
            'nik' => $e->nik,
            'name' => $e->name,
            'username' => $e->username,
            'email' => $e->email,
            'phone' => $e->phone,
            'birth_date' => optional($e->birth_date)->format('Y-m-d'),
            'default_password' => $e->defaultPasswordPlain(),
            'joined_at' => optional($e->joined_at)->format('Y-m-d'),
            'department_id' => $e->department_id,
            'job_level_id' => $e->job_level_id,
            'photo_url' => $e->photo_url,
            'is_active' => (bool) $e->is_active,
            'password_reset_at' => optional($e->password_reset_at)->format('d/m/Y H:i'),
        ];
    })->values();
@endphp

<div
    x-data="employeeMaster({
        departments: @js($departments),
        employees: @js($employeePayload),
        canCreate: @js($canCreateEmployee),
        canUpdate: @js($canUpdateEmployee),
        canDelete: @js($canDeleteEmployee),
        urls: {
            store: @js(route('master.employees.store')),
            updateBase: @js(url('/master/employees')),
        },
        flashToast: @js(session('toast')),
    })"
    x-init="init()"
    :class="modal.open ? 'space-y-5 pointer-events-none select-none transition-opacity duration-200' : 'space-y-5 transition-opacity duration-200'"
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
            <p class="text-[11px] font-bold uppercase tracking-wider text-slate-500">Total Karyawan</p>
            <p class="text-2xl font-extrabold text-slate-900 mt-2">{{ $stats['total'] }}</p>
        </div>
        <div class="relative overflow-hidden bg-white rounded-2xl border border-slate-200/90 p-4 shadow-sm">
            <div class="absolute inset-x-0 top-0 h-1 bg-emerald-500"></div>
            <p class="text-[11px] font-bold uppercase tracking-wider text-emerald-700">Aktif</p>
            <p class="text-2xl font-extrabold text-slate-900 mt-2">{{ $stats['active'] }}</p>
        </div>
        <div class="relative overflow-hidden bg-white rounded-2xl border border-slate-200/90 p-4 shadow-sm">
            <div class="absolute inset-x-0 top-0 h-1 bg-slate-400"></div>
            <p class="text-[11px] font-bold uppercase tracking-wider text-slate-600">Nonaktif</p>
            <p class="text-2xl font-extrabold text-slate-900 mt-2">{{ $stats['inactive'] }}</p>
        </div>
        <div class="relative overflow-hidden bg-white rounded-2xl border border-slate-200/90 p-4 shadow-sm">
            <div class="absolute inset-x-0 top-0 h-1 bg-indigo-600"></div>
            <p class="text-[11px] font-bold uppercase tracking-wider text-indigo-700">Ada Foto Profil</p>
            <p class="text-2xl font-extrabold text-slate-900 mt-2">{{ $stats['with_photo'] }}</p>
        </div>
    </div>

    {{-- Filter & Action Bar --}}
    <form method="GET" action="{{ route('master.employees.index') }}" class="bg-white rounded-2xl border border-slate-200/90 p-4 shadow-sm flex flex-wrap items-center justify-between gap-3">
        <input type="hidden" name="per_page" value="{{ $perPage }}">
        <div class="flex flex-wrap items-center gap-2">
            @foreach (['ALL' => 'Semua', 'ACTIVE' => 'Aktif', 'INACTIVE' => 'Nonaktif'] as $val => $label)
                <button
                    type="submit"
                    name="status"
                    value="{{ $val }}"
                    class="px-3.5 py-1.5 rounded-xl text-xs font-semibold transition {{ $status === $val ? 'bg-slate-950 text-white shadow-sm' : 'bg-slate-100 text-slate-600 hover:bg-slate-200' }}"
                >{{ $label }}</button>
            @endforeach

            <select name="department_id" onchange="this.form.submit()" class="text-xs rounded-xl border border-slate-200 bg-slate-50/70 px-3 py-1.5 text-slate-700 focus:outline-none focus:border-indigo-500">
                <option value="">Semua Departemen</option>
                @foreach ($departments as $dept)
                    <option value="{{ $dept->id }}" @selected((string) $departmentId === (string) $dept->id)>{{ $dept->code }} - {{ $dept->name }}</option>
                @endforeach
            </select>
        </div>

        <div class="flex flex-wrap items-center gap-2.5 flex-1 sm:flex-initial justify-end">
            <input
                type="text"
                name="q"
                value="{{ $search }}"
                placeholder="Cari NIK, nama, username, jabatan..."
                class="text-xs rounded-xl border border-slate-200 bg-slate-50/60 focus:bg-white px-3.5 py-2 w-full sm:w-64 focus:outline-none focus:border-indigo-500 focus:ring-2 focus:ring-indigo-500/20"
            >
            <button type="submit" class="px-3.5 py-2 rounded-xl border border-slate-200 bg-white hover:bg-slate-50 text-slate-700 text-xs font-semibold">
                Filter
            </button>

            @if ($canCreateEmployee)
                <button
                    type="button"
                    @click="openModal()"
                    class="px-4 py-2 rounded-xl bg-gradient-to-r from-indigo-600 to-cyan-600 hover:from-indigo-500 hover:to-cyan-500 text-white text-xs font-semibold shadow-md shadow-indigo-600/20 transition"
                >
                    + Karyawan
                </button>
            @endif
        </div>
    </form>

    {{-- Table --}}
    <div class="bg-white rounded-2xl border border-slate-200/90 shadow-sm overflow-hidden">
        <div class="overflow-x-auto">
            <table class="w-full text-left border-collapse text-xs">
                <thead>
                    <tr class="bg-slate-950 text-slate-200 uppercase text-[10px] tracking-wider">
                        <th class="px-4 py-3">Karyawan</th>
                        <th class="px-4 py-3">Username</th>
                        <th class="px-4 py-3">Departemen & Jabatan</th>
                        <th class="px-4 py-3">Tgl Lahir (Reset)</th>
                        <th class="px-4 py-3">Status</th>
                        <th class="px-4 py-3 text-right">Aksi</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @forelse ($employees as $emp)
                        <tr class="hover:bg-indigo-50/40 transition-colors">
                            <td class="px-4 py-3">
                                <div class="flex items-center gap-3">
                                    @if ($emp->photo_url)
                                        <img src="{{ $emp->photo_url }}" alt="{{ $emp->name }}" class="h-10 w-10 rounded-xl object-cover border border-slate-200 shrink-0">
                                    @else
                                        <div class="h-10 w-10 rounded-xl bg-slate-900 text-cyan-300 font-bold flex items-center justify-center shrink-0">
                                            {{ strtoupper(substr($emp->name, 0, 2)) }}
                                        </div>
                                    @endif
                                    <div class="min-w-0">
                                        <p class="font-bold text-slate-900 truncate">{{ $emp->name }}</p>
                                        <p class="font-mono text-[11px] text-slate-500">{{ $emp->nik }}</p>
                                    </div>
                                </div>
                            </td>
                            <td class="px-4 py-3">
                                <span class="px-2 py-0.5 rounded-md bg-slate-100 font-mono font-semibold text-slate-800">{{ $emp->username }}</span>
                            </td>
                            <td class="px-4 py-3">
                                <p class="font-semibold text-slate-800">{{ $emp->department?->code }} · {{ $emp->department?->name }}</p>
                                <p class="text-[11px] text-indigo-700 font-medium">
                                    T{{ $emp->jobLevel?->tier_rank }} · {{ $emp->jobLevel?->name }}
                                </p>
                            </td>
                            <td class="px-4 py-3 font-mono text-[11px]">
                                <span class="text-slate-700">{{ optional($emp->birth_date)->format('d/m/Y') ?: '-' }}</span>
                                <span class="block text-[10px] text-slate-400">Default: {{ $emp->defaultPasswordPlain() }}</span>
                            </td>
                            <td class="px-4 py-3">
                                <span class="px-2 py-0.5 rounded-full text-[10px] font-semibold border {{ $emp->is_active ? 'bg-emerald-50 text-emerald-700 border-emerald-200' : 'bg-slate-100 text-slate-500 border-slate-200' }}">
                                    {{ $emp->is_active ? 'Aktif' : 'Nonaktif' }}
                                </span>
                            </td>
                            <td class="px-4 py-3 text-right whitespace-nowrap space-x-2">
                                @if ($canUpdateEmployee)
                                    <button type="button" @click="openModalById({{ $emp->id }})" class="text-indigo-600 hover:underline font-semibold">Edit</button>
                                    <form action="{{ route('master.employees.reset-password', $emp) }}" method="POST" class="inline" onsubmit="return confirm('Reset password {{ $emp->username }} ke default {{ $emp->defaultPasswordPlain() }} (DDMMYYYY)?')">
                                        @csrf
                                        <button type="submit" class="text-amber-600 hover:underline font-semibold">Reset Pass</button>
                                    </form>
                                @endif

                                @if ($canDeleteEmployee)
                                    <form action="{{ route('master.employees.destroy', $emp) }}" method="POST" class="inline" onsubmit="return confirm('Hapus karyawan ini?')">
                                        @csrf
                                        @method('DELETE')
                                        <button type="submit" class="text-rose-600 hover:underline font-semibold">Hapus</button>
                                    </form>
                                @endif

                                @unless ($canUpdateEmployee || $canDeleteEmployee)
                                    <span class="text-slate-400">—</span>
                                @endunless
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="6" class="px-4 py-8 text-center text-slate-400">Belum ada data karyawan.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        @include('partials.pagination', ['paginator' => $employees, 'showPerPage' => true])
    </div>

    {{-- Modal Tambah / Edit Karyawan --}}
    @if ($canCreateEmployee || $canUpdateEmployee)
    <template x-teleport="body">
        <div
            x-cloak
            x-show="modal.open"
            x-transition:enter="transition ease-out duration-200"
            x-transition:enter-start="opacity-0"
            x-transition:enter-end="opacity-100"
            x-transition:leave="transition ease-in duration-150"
            x-transition:leave-start="opacity-100"
            x-transition:leave-end="opacity-0"
            @keydown.escape.window="modal.open = false"
            class="inv-modal-backdrop flex items-center justify-center p-4 overflow-y-auto"
            role="dialog"
            aria-modal="true"
        >
            <div
                @click.outside="modal.open = false"
                x-show="modal.open"
                x-transition:enter="transition ease-out duration-200"
                x-transition:enter-start="opacity-0 scale-95 translate-y-2"
                x-transition:enter-end="opacity-100 scale-100 translate-y-0"
                x-transition:leave="transition ease-in duration-150"
                x-transition:leave-start="opacity-100 scale-100 translate-y-0"
                x-transition:leave-end="opacity-0 scale-95 translate-y-2"
                class="bg-white rounded-2xl max-w-xl w-full overflow-hidden shadow-2xl border border-slate-200 my-auto"
            >
                <div class="px-6 py-4 bg-slate-950 text-white flex items-center justify-between">
                    <h3 class="text-sm font-bold" x-text="modal.isEdit ? 'Edit Karyawan' : 'Tambah Karyawan'"></h3>
                    <button type="button" @click="modal.open = false" class="text-slate-400 hover:text-white text-xs">✕</button>
                </div>

                <form :action="modal.action" method="POST" enctype="multipart/form-data" class="p-6 space-y-3 text-xs">
                    @csrf
                    <template x-if="modal.isEdit"><input type="hidden" name="_method" value="PUT"></template>

                    <div class="flex items-center gap-4 pb-2">
                        <template x-if="photoPreview || modal.form.photo_url">
                            <img :src="photoPreview || modal.form.photo_url" alt="Preview" class="h-16 w-16 rounded-2xl object-cover border border-slate-200 shrink-0">
                        </template>
                        <template x-if="!photoPreview && !modal.form.photo_url">
                            <div class="h-16 w-16 rounded-2xl bg-slate-100 text-slate-400 flex items-center justify-center font-bold shrink-0">FOTO</div>
                        </template>
                        <div class="flex-1">
                            <label class="font-semibold text-slate-700">Foto Karyawan (JPG/PNG/WEBP, max 2MB)</label>
                            <input type="file" name="photo" accept="image/jpeg,image/png,image/webp" @change="onPhotoChange($event)" class="mt-1 block w-full text-[11px] text-slate-600 file:mr-3 file:py-1.5 file:px-3 file:rounded-lg file:border-0 file:bg-slate-900 file:text-white file:font-semibold hover:file:bg-slate-800">
                        </div>
                    </div>

                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                        <div>
                            <label class="font-semibold text-slate-700">NIK</label>
                            <input type="text" name="nik" x-model="modal.form.nik" required class="mt-1 w-full rounded-xl border border-slate-200 px-3 py-2 uppercase focus:outline-none focus:border-indigo-500">
                        </div>
                        <div>
                            <label class="font-semibold text-slate-700">Nama Lengkap</label>
                            <input type="text" name="name" x-model="modal.form.name" required class="mt-1 w-full rounded-xl border border-slate-200 px-3 py-2 focus:outline-none focus:border-indigo-500">
                        </div>
                    </div>

                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                        <div>
                            <label class="font-semibold text-slate-700">Username</label>
                            <input type="text" name="username" x-model="modal.form.username" required class="mt-1 w-full rounded-xl border border-slate-200 px-3 py-2 lowercase focus:outline-none focus:border-indigo-500">
                        </div>
                        <div>
                            <label class="font-semibold text-slate-700">
                                Password <span class="text-slate-400 font-normal" x-text="modal.isEdit ? '(kosongkan jika tidak diubah)' : ''"></span>
                            </label>
                            <input type="password" name="password" x-model="modal.form.password" :required="!modal.isEdit" class="mt-1 w-full rounded-xl border border-slate-200 px-3 py-2 focus:outline-none focus:border-indigo-500">
                        </div>
                    </div>

                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                        <div>
                            <label class="font-semibold text-slate-700">Departemen</label>
                            <select name="department_id" x-model="modal.form.department_id" @change="onDeptChange()" required class="mt-1 w-full rounded-xl border border-slate-200 px-3 py-2 bg-white focus:outline-none focus:border-indigo-500">
                                <option value="" disabled>Pilih Departemen</option>
                                <template x-for="d in departments" :key="d.id">
                                    <option :value="String(d.id)" x-text="`${d.code} - ${d.name}`"></option>
                                </template>
                            </select>
                        </div>
                        <div>
                            <label class="font-semibold text-slate-700">Level Jabatan</label>
                            <select name="job_level_id" x-model="modal.form.job_level_id" required class="mt-1 w-full rounded-xl border border-slate-200 px-3 py-2 bg-white focus:outline-none focus:border-indigo-500">
                                <option value="" disabled>Pilih Level Jabatan</option>
                                <template x-for="lvl in availableLevels" :key="lvl.id">
                                    <option :value="String(lvl.id)" x-text="`T${lvl.tier_rank} · ${lvl.code} - ${lvl.name}`"></option>
                                </template>
                            </select>
                        </div>
                    </div>

                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                        <div>
                            <label class="font-semibold text-slate-700">Tanggal Lahir (Default Reset DDMMYYYY)</label>
                            <input type="date" name="birth_date" x-model="modal.form.birth_date" class="mt-1 w-full rounded-xl border border-slate-200 px-3 py-2 focus:outline-none focus:border-indigo-500">
                        </div>
                        <div>
                            <label class="font-semibold text-slate-700">Tanggal Masuk</label>
                            <input type="date" name="joined_at" x-model="modal.form.joined_at" class="mt-1 w-full rounded-xl border border-slate-200 px-3 py-2 focus:outline-none focus:border-indigo-500">
                        </div>
                    </div>

                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                        <div>
                            <label class="font-semibold text-slate-700">Email</label>
                            <input type="email" name="email" x-model="modal.form.email" class="mt-1 w-full rounded-xl border border-slate-200 px-3 py-2 focus:outline-none focus:border-indigo-500">
                        </div>
                        <div>
                            <label class="font-semibold text-slate-700">No. HP</label>
                            <input type="text" name="phone" x-model="modal.form.phone" class="mt-1 w-full rounded-xl border border-slate-200 px-3 py-2 focus:outline-none focus:border-indigo-500">
                        </div>
                    </div>

                    <label class="flex items-center gap-2 pt-1">
                        <input type="checkbox" name="is_active" value="1" :checked="modal.form.is_active" class="rounded border-slate-300 text-indigo-600">
                        <span class="text-slate-700 font-medium">Aktif</span>
                    </label>

                    <div class="pt-3 flex justify-end gap-2">
                        <button type="button" @click="modal.open = false" class="px-4 py-2 rounded-xl border border-slate-200 text-slate-600 font-semibold hover:bg-slate-50">Batal</button>
                        <button type="submit" class="px-4 py-2 rounded-xl bg-gradient-to-r from-indigo-600 to-cyan-600 text-white font-semibold shadow-sm">Simpan</button>
                    </div>
                </form>
            </div>
        </div>
    </template>
    @endif
</div>

<script>
    function employeeMaster(cfg) {
        const departments = cfg.departments || [];
        const employees = cfg.employees || [];

        return {
            departments,
            employees,
            canCreate: Boolean(cfg.canCreate),
            canUpdate: Boolean(cfg.canUpdate),
            canDelete: Boolean(cfg.canDelete),
            urls: cfg.urls,
            photoPreview: null,
            modal: {
                open: false,
                isEdit: false,
                action: '',
                form: {
                    nik: '', name: '', username: '', password: '',
                    email: '', phone: '', birth_date: '', joined_at: '',
                    department_id: '', job_level_id: '', photo_url: null, is_active: true,
                },
            },
            init() {
                const shell = document.body._x_dataStack?.[0];
                if (cfg.flashToast && shell?.notify) {
                    shell.notify(cfg.flashToast.title, cfg.flashToast.message);
                }
                this.$watch('modal.open', (open) => {
                    window.dispatchEvent(new CustomEvent('inv-modal-toggle', { detail: { open: Boolean(open) } }));
                });
            },
            get availableLevels() {
                const dept = this.departments.find(d => String(d.id) === String(this.modal.form.department_id));
                return dept?.job_levels || [];
            },
            onDeptChange() {
                const levels = this.availableLevels;
                if (!levels.some(l => String(l.id) === String(this.modal.form.job_level_id))) {
                    this.modal.form.job_level_id = levels[0] ? String(levels[0].id) : '';
                }
            },
            onPhotoChange(e) {
                const file = e.target.files?.[0];
                if (!file) {
                    this.photoPreview = null;
                    return;
                }
                this.photoPreview = URL.createObjectURL(file);
            },
            openModal(emp = null) {
                if (emp ? !this.canUpdate : !this.canCreate) return;
                this.photoPreview = null;
                this.modal.isEdit = !!emp;
                this.modal.action = emp ? `${this.urls.updateBase}/${emp.id}` : this.urls.store;

                const firstDept = departments[0] || null;
                const deptId = emp ? String(emp.department_id) : (firstDept ? String(firstDept.id) : '');
                const deptObj = departments.find(d => String(d.id) === deptId);
                const levelId = emp
                    ? String(emp.job_level_id)
                    : (deptObj?.job_levels?.[0] ? String(deptObj.job_levels[0].id) : '');

                this.modal.form = emp
                    ? {
                        nik: emp.nik,
                        name: emp.name,
                        username: emp.username,
                        password: '',
                        email: emp.email || '',
                        phone: emp.phone || '',
                        birth_date: emp.birth_date || '',
                        joined_at: emp.joined_at || '',
                        department_id: deptId,
                        job_level_id: levelId,
                        photo_url: emp.photo_url || null,
                        is_active: !!emp.is_active,
                    }
                    : {
                        nik: '', name: '', username: '', password: '',
                        email: '', phone: '', birth_date: '', joined_at: '',
                        department_id: deptId, job_level_id: levelId, photo_url: null, is_active: true,
                    };

                this.modal.open = true;
            },
            openModalById(id) {
                if (!this.canUpdate) return;
                const found = this.employees.find(e => Number(e.id) === Number(id));
                if (found) this.openModal(found);
            },
        };
    }
</script>
@endsection