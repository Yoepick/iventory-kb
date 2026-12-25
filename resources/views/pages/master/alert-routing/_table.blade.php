<div class="bg-white rounded-2xl border border-slate-200/80 shadow-sm overflow-hidden">
    <div class="overflow-x-auto">
        <table class="w-full text-left text-xs">
            <thead class="bg-slate-50 border-b border-slate-200 text-slate-500 uppercase tracking-wider text-[10px]">
                <tr>
                    <th class="px-4 py-3">Modul / Event</th>
                    <th class="px-4 py-3">Tipe Target</th>
                    <th class="px-4 py-3">Penerima</th>
                    <th class="px-4 py-3">Work Center</th>
                    <th class="px-4 py-3">Actor</th>
                    <th class="px-4 py-3">Status</th>
                    <th class="px-4 py-3 text-right">Aksi</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-slate-100">
                @forelse ($rules as $rule)
                    <tr class="hover:bg-slate-50/80 transition">
                        <td class="px-4 py-3">
                            <span class="inline-block px-2 py-0.5 rounded bg-indigo-50 text-indigo-700 font-mono text-[10px] font-bold">{{ $rule->module }}</span>
                            <p class="font-semibold text-slate-800 font-mono mt-1">{{ $rule->event_type }}</p>
                            @if ($rule->notes)
                                <p class="text-[11px] text-slate-400 mt-0.5">{{ $rule->notes }}</p>
                            @endif
                        </td>
                        <td class="px-4 py-3 font-mono text-[11px]">{{ $rule->target_type }}</td>
                        <td class="px-4 py-3">
                            @if ($rule->target_type === 'ROLE')
                                <span class="font-semibold text-slate-800">{{ $rule->role?->code ?? "Role #{$rule->role_id}" }}</span>
                            @elseif ($rule->target_type === 'PERMISSION')
                                <span class="font-mono text-emerald-700 bg-emerald-50 px-2 py-0.5 rounded">{{ $rule->permission_code }}</span>
                            @else
                                <span class="font-semibold text-slate-800">{{ $rule->employee?->name ?? "Emp #{$rule->employee_id}" }}</span>
                                @if ($rule->employee?->email)
                                    <p class="text-[10px] text-slate-400">{{ $rule->employee->email }}</p>
                                @endif
                            @endif
                        </td>
                        <td class="px-4 py-3">
                            {{ $rule->workCenter ? $rule->workCenter->code . ' — ' . $rule->workCenter->name : 'Semua Line' }}
                        </td>
                        <td class="px-4 py-3">
                            @if ($rule->notify_actor)
                                <span class="px-2 py-0.5 rounded-full text-[10px] font-semibold bg-cyan-50 text-cyan-700">Ya</span>
                            @else
                                <span class="text-slate-400 text-[11px]">—</span>
                            @endif
                        </td>
                        <td class="px-4 py-3">
                            <span class="px-2 py-0.5 rounded-full text-[10px] font-semibold {{ $rule->is_active ? 'bg-emerald-100 text-emerald-700' : 'bg-slate-100 text-slate-500' }}">
                                {{ $rule->is_active ? 'Aktif' : 'Nonaktif' }}
                            </span>
                        </td>
                        <td class="px-4 py-3 text-right">
                            <div class="inline-flex items-center gap-1.5">
                                <button
                                    type="button"
                                    @click="$dispatch('open-edit-routing', {
                                        id: {{ $rule->id }},
                                        url: @js(route('master.alert-routing.update', $rule)),
                                        module: @js($rule->module),
                                        event_type: @js($rule->event_type),
                                        target_type: @js($rule->target_type),
                                        role_id: @js($rule->role_id),
                                        permission_code: @js($rule->permission_code),
                                        employee_id: @js($rule->employee_id),
                                        work_center_id: @js($rule->work_center_id),
                                        notify_actor: {{ $rule->notify_actor ? 'true' : 'false' }},
                                        is_active: {{ $rule->is_active ? 'true' : 'false' }},
                                        notes: @js($rule->notes ?? '')
                                    })"
                                    class="px-2.5 py-1 rounded-lg border border-indigo-200 text-indigo-700 hover:bg-indigo-50 text-[11px] font-medium"
                                >
                                    Edit
                                </button>
                                <form method="POST" action="{{ route('master.alert-routing.toggle', $rule) }}">
                                    @csrf
                                    @method('PATCH')
                                    <button type="submit" class="px-2.5 py-1 rounded-lg border border-slate-200 hover:bg-slate-100 text-[11px] font-medium">
                                        {{ $rule->is_active ? 'Matikan' : 'Aktifkan' }}
                                    </button>
                                </form>
                                <form method="POST" action="{{ route('master.alert-routing.destroy', $rule) }}" onsubmit="return confirm('Hapus aturan routing ini?')">
                                    @csrf
                                    @method('DELETE')
                                    <button type="submit" class="px-2.5 py-1 rounded-lg border border-rose-200 text-rose-600 hover:bg-rose-50 text-[11px] font-medium">Hapus</button>
                                </form>
                            </div>
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="7" class="px-4 py-8 text-center text-slate-400">Belum ada aturan routing notifikasi.</td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>

    <div class="px-4 py-3 border-t border-slate-100 bg-slate-50/60 flex flex-col lg:flex-row lg:items-center lg:justify-between gap-3 text-xs text-slate-600">
        <div class="flex flex-wrap items-center gap-3">
            <span>
                Menampilkan
                <strong class="text-slate-800">{{ $rules->firstItem() ?? 0 }}</strong>–<strong class="text-slate-800">{{ $rules->lastItem() ?? 0 }}</strong>
                dari <strong class="text-slate-800">{{ $rules->total() }}</strong> aturan
            </span>

            <label class="inline-flex items-center gap-1.5">
                <span class="text-slate-500">Baris:</span>
                <select
                    data-per-page-select
                    class="h-8 px-2 rounded-lg border border-slate-200 bg-white text-slate-700 font-medium focus:outline-none focus:ring-2 focus:ring-indigo-500/20"
                >
                    @foreach ($allowedPerPage as $size)
                        <option value="{{ $size }}" @selected((int) $perPage === $size)>{{ $size }}</option>
                    @endforeach
                </select>
            </label>
        </div>

        @if ($rules->hasPages())
            <div class="flex flex-wrap items-center justify-between lg:justify-end gap-2">
                <div class="inline-flex items-center rounded-xl border border-slate-200 bg-white overflow-hidden">
                    @if ($rules->onFirstPage())
                        <span class="px-3 py-1.5 text-slate-300 cursor-not-allowed select-none">‹ Prev</span>
                    @else
                        <a href="{{ $rules->previousPageUrl() }}" data-page-link class="px-3 py-1.5 text-slate-700 hover:bg-slate-50 font-medium transition">‹ Prev</a>
                    @endif

                    @foreach ($rules->getUrlRange(max(1, $rules->currentPage() - 2), min($rules->lastPage(), $rules->currentPage() + 2)) as $page => $url)
                        @if ($page == $rules->currentPage())
                            <span class="px-3 py-1.5 bg-indigo-600 text-white font-semibold">{{ $page }}</span>
                        @else
                            <a href="{{ $url }}" data-page-link class="px-3 py-1.5 text-slate-700 hover:bg-slate-50 transition">{{ $page }}</a>
                        @endif
                    @endforeach

                    @if ($rules->hasMorePages())
                        <a href="{{ $rules->nextPageUrl() }}" data-page-link class="px-3 py-1.5 text-slate-700 hover:bg-slate-50 font-medium transition">Next ›</a>
                    @else
                        <span class="px-3 py-1.5 text-slate-300 cursor-not-allowed select-none">Next ›</span>
                    @endif
                </div>

                @if ($rules->lastPage() > 1)
                    <form method="GET" action="{{ route('master.alert-routing.index') }}" data-jump-page-form class="inline-flex items-center gap-1.5">
                        @foreach (request()->except(['page']) as $k => $v)
                            @if (is_scalar($v) && $v !== '')
                                <input type="hidden" name="{{ $k }}" value="{{ $v }}">
                            @endif
                        @endforeach
                        <span class="text-slate-500">Hal</span>
                        <input
                            type="number"
                            name="page"
                            min="1"
                            max="{{ $rules->lastPage() }}"
                            value="{{ $rules->currentPage() }}"
                            class="w-14 h-8 px-2 rounded-lg border border-slate-200 bg-white text-center text-slate-800 font-mono"
                        >
                        <button type="submit" class="h-8 px-2.5 rounded-lg border border-slate-200 bg-white hover:bg-slate-100 text-slate-700 font-semibold">Go</button>
                    </form>
                @endif
            </div>
        @endif
    </div>
</div>