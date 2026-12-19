@if ($paginator->total() > 0)
    <div class="px-4 py-3 border-t border-slate-100 bg-slate-50/70 flex flex-wrap items-center justify-between gap-3 text-xs text-slate-600">
        <div class="flex flex-wrap items-center gap-3">
            <span>
                Menampilkan
                <strong class="text-slate-900">{{ $paginator->firstItem() }}</strong>–<strong class="text-slate-900">{{ $paginator->lastItem() }}</strong>
                dari <strong class="text-slate-900">{{ $paginator->total() }}</strong> data
            </span>

            @if (!empty($showPerPage))
                <form method="GET" action="{{ request()->url() }}" class="inline-flex items-center gap-1.5">
                    @foreach (request()->except(['per_page', 'page']) as $k => $v)
                        @if (!is_null($v) && $v !== '')
                            <input type="hidden" name="{{ $k }}" value="{{ $v }}">
                        @endif
                    @endforeach
                    <label for="per_page" class="text-[11px] text-slate-500">Baris:</label>
                    <select
                        id="per_page"
                        name="per_page"
                        onchange="this.form.submit()"
                        class="rounded-lg border border-slate-200 bg-white px-2 py-1 text-xs font-semibold text-slate-700 focus:outline-none focus:border-indigo-500"
                    >
                        @foreach ([10, 25, 50, 100] as $size)
                            <option value="{{ $size }}" @selected((int) request('per_page', $paginator->perPage()) === $size)>{{ $size }}</option>
                        @endforeach
                    </select>
                </form>
            @endif
        </div>

        @if ($paginator->hasPages())
            <nav class="inline-flex items-center gap-1" aria-label="Pagination">
                @if ($paginator->onFirstPage())
                    <span class="px-2.5 py-1.5 rounded-lg border border-slate-200 bg-white text-slate-300 cursor-not-allowed">‹</span>
                @else
                    <a href="{{ $paginator->previousPageUrl() }}" class="px-2.5 py-1.5 rounded-lg border border-slate-200 bg-white text-slate-700 hover:bg-indigo-50 hover:border-indigo-200 hover:text-indigo-700 font-semibold transition">‹</a>
                @endif

                @foreach ($paginator->getUrlRange(max(1, $paginator->currentPage() - 2), min($paginator->lastPage(), $paginator->currentPage() + 2)) as $page => $url)
                    @if ($page == $paginator->currentPage())
                        <span class="px-3 py-1.5 rounded-lg bg-slate-950 text-white font-bold shadow-sm">{{ $page }}</span>
                    @else
                        <a href="{{ $url }}" class="px-3 py-1.5 rounded-lg border border-slate-200 bg-white text-slate-700 hover:bg-indigo-50 hover:border-indigo-200 hover:text-indigo-700 font-semibold transition">{{ $page }}</a>
                    @endif
                @endforeach

                @if ($paginator->hasMorePages())
                    <a href="{{ $paginator->nextPageUrl() }}" class="px-2.5 py-1.5 rounded-lg border border-slate-200 bg-white text-slate-700 hover:bg-indigo-50 hover:border-indigo-200 hover:text-indigo-700 font-semibold transition">›</a>
                @else
                    <span class="px-2.5 py-1.5 rounded-lg border border-slate-200 bg-white text-slate-300 cursor-not-allowed">›</span>
                @endif
            </nav>
        @endif
    </div>
@endif