<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" class="h-full">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>Masuk — {{ config('app.name', 'Kawasan Berikat ERP') }}</title>

    @php
        $hasViteManifest = file_exists(public_path('build/manifest.json')) || file_exists(public_path('hot'));
    @endphp

    @if ($hasViteManifest)
        @vite(['resources/css/app.css', 'resources/js/app.js'])
    @else
        <script src="https://cdn.tailwindcss.com"></script>
        <script defer src="https://cdn.jsdelivr.net/npm/alpinejs@3.x.x/dist/cdn.min.js"></script>
    @endif

    <style>
        [x-cloak] { display: none !important; }
        @keyframes floatSlow {
            0%, 100% { transform: translateY(0px) scale(1); }
            50% { transform: translateY(-16px) scale(1.04); }
        }
        .animate-float-slow { animation: floatSlow 10s ease-in-out infinite; }
    </style>
</head>
<body class="min-h-dvh w-full bg-slate-950 text-slate-100 antialiased selection:bg-cyan-400 selection:text-slate-950 overflow-x-hidden">
    <div
        x-data="loginPortal({
            initialLogin: @js(old('login', '')),
            demoAccounts: @js($demoAccounts ?? []),
        })"
        class="relative min-h-dvh w-full grid lg:grid-cols-12"
    >
        {{-- Left Full-Height Brand Panel --}}
        <div class="relative lg:col-span-7 xl:col-span-7 flex flex-col justify-between p-6 sm:p-10 xl:p-14 bg-gradient-to-br from-slate-950 via-slate-900 to-indigo-950 overflow-hidden">
            {{-- Ambient Grid & Glow --}}
            <div class="pointer-events-none absolute inset-0 bg-[radial-gradient(circle_at_15%_20%,rgba(79,70,229,0.28),transparent_45%),radial-gradient(circle_at_85%_80%,rgba(6,182,212,0.22),transparent_45%)]"></div>
            <div class="pointer-events-none absolute inset-0 opacity-20 bg-[linear-gradient(to_right,rgba(148,163,184,0.14)_1px,transparent_1px),linear-gradient(to_bottom,rgba(148,163,184,0.14)_1px,transparent_1px)] bg-[size:36px_36px]"></div>
            <div class="pointer-events-none absolute -top-28 -left-28 h-96 w-96 rounded-full bg-indigo-600/20 blur-3xl animate-float-slow"></div>
            <div class="pointer-events-none absolute -bottom-28 right-0 h-96 w-96 rounded-full bg-cyan-500/20 blur-3xl animate-float-slow" style="animation-delay: -5s;"></div>

            <div class="relative z-10 flex items-center justify-between gap-4">
                <div class="inline-flex items-center gap-3.5">
                    <div class="h-12 w-12 rounded-2xl bg-gradient-to-br from-indigo-500 to-cyan-400 flex items-center justify-center font-extrabold text-slate-950 shadow-lg shadow-cyan-500/25">
                        KB
                    </div>
                    <div>
                        <p class="text-base font-bold tracking-wide text-white">IT Inventory ERP</p>
                        <p class="text-xs text-cyan-300/90 font-medium">Kawasan Berikat · Role &amp; Approval</p>
                    </div>
                </div>
                <span class="hidden sm:inline-flex items-center gap-1.5 px-3 py-1 rounded-full text-[11px] font-semibold bg-emerald-500/15 text-emerald-300 border border-emerald-500/30">
                    <span class="h-1.5 w-1.5 rounded-full bg-emerald-400 animate-pulse"></span>
                    RBAC Aktif
                </span>
            </div>

            <div class="relative z-10 my-10 lg:my-0 max-w-xl space-y-5">
                <h1 class="text-3xl sm:text-4xl xl:text-5xl font-extrabold tracking-tight text-white leading-[1.15]">
                    Pusat kendali stok, SO, &amp; approval terpadu.
                </h1>
                <p class="text-sm sm:text-base text-slate-300/90 leading-relaxed">
                    Hak akses menu dan tombol <span class="text-white font-semibold">Approve</span> (termasuk pembuatan Sales Order) diwariskan otomatis dari relasi <span class="font-mono text-cyan-300">Role → Departemen &amp; Level ← Karyawan</span>.
                </p>

                <div class="grid grid-cols-3 gap-3 sm:gap-4 pt-2 text-xs">
                    <div class="rounded-2xl bg-slate-900/75 border border-slate-800/90 p-4 backdrop-blur-md">
                        <p class="text-[10px] uppercase tracking-wider text-slate-400 font-semibold">Akses Menu</p>
                        <p class="text-base font-bold text-white mt-1">Dinamis</p>
                    </div>
                    <div class="rounded-2xl bg-slate-900/75 border border-slate-800/90 p-4 backdrop-blur-md">
                        <p class="text-[10px] uppercase tracking-wider text-slate-400 font-semibold">Approval SO</p>
                        <p class="text-base font-bold text-cyan-300 mt-1">Terkontrol</p>
                    </div>
                    <div class="rounded-2xl bg-slate-900/75 border border-slate-800/90 p-4 backdrop-blur-md">
                        <p class="text-[10px] uppercase tracking-wider text-slate-400 font-semibold">Proteksi</p>
                        <p class="text-base font-bold text-emerald-300 mt-1">Rate Limit</p>
                    </div>
                </div>
            </div>

            <div class="relative z-10 flex flex-wrap items-center justify-between gap-2 text-[11px] text-slate-400 border-t border-slate-800/70 pt-4">
                <span>{{ config('app.name', 'Kawasan Berikat ERP') }}</span>
                <span>HTTPS · CSRF · Session Protected</span>
            </div>
        </div>

        {{-- Right Full-Height Login Form --}}
        <div class="lg:col-span-5 xl:col-span-5 flex flex-col justify-between p-6 sm:p-10 xl:p-14 bg-white text-slate-800">
            <div class="flex items-center justify-between text-xs text-slate-400">
                <span class="font-semibold text-slate-500">Portal Autentikasi</span>
                <span>v1.0</span>
            </div>

            <div class="my-auto py-8 w-full max-w-md mx-auto">
                <div class="mb-7">
                    <h2 class="text-2xl sm:text-3xl font-extrabold text-slate-900 tracking-tight">Sign In</h2>
                    <p class="text-xs sm:text-sm text-slate-500 mt-1.5">Gunakan Username, NIK, atau email terdaftar.</p>
                </div>

                @if (session('toast'))
                    <div class="mb-5 rounded-2xl bg-slate-900 text-white px-4 py-3 text-xs flex items-start gap-2.5 shadow-sm">
                        <span class="mt-1 h-2 w-2 rounded-full bg-emerald-400 shrink-0"></span>
                        <div>
                            <p class="font-bold">{{ session('toast.title') }}</p>
                            <p class="text-slate-300">{{ session('toast.message') }}</p>
                        </div>
                    </div>
                @endif

                @if ($errors->any())
                    <div class="mb-5 rounded-2xl bg-rose-50 border border-rose-200 px-4 py-3 text-xs text-rose-700">
                        <p class="font-bold mb-1">Gagal masuk:</p>
                        <ul class="list-disc list-inside space-y-0.5">
                            @foreach ($errors->all() as $error)
                                <li>{{ $error }}</li>
                            @endforeach
                        </ul>
                    </div>
                @endif

                <form
                    method="POST"
                    action="{{ route('login.store') }}"
                    @submit="submitting = true"
                    class="space-y-4 text-xs sm:text-sm"
                >
                    @csrf

                    <div>
                        <label for="login" class="block font-semibold text-slate-700 mb-1.5">Username / NIK / Email</label>
                        <div class="relative">
                            <span class="pointer-events-none absolute inset-y-0 left-3.5 flex items-center text-slate-400">◈</span>
                            <input
                                id="login"
                                name="login"
                                type="text"
                                x-model="login"
                                required
                                autofocus
                                autocomplete="username"
                                placeholder="contoh: ppic.lead atau 2026001"
                                class="w-full rounded-xl border border-slate-200 bg-slate-50/70 focus:bg-white pl-10 pr-4 py-3 text-slate-900 placeholder-slate-400 focus:outline-none focus:border-indigo-500 focus:ring-2 focus:ring-indigo-500/20 transition"
                            >
                        </div>
                    </div>

                    <div>
                        <div class="flex items-center justify-between mb-1.5">
                            <label for="password" class="font-semibold text-slate-700">Password</label>
                            <span
                                x-cloak
                                x-show="capsLock"
                                class="text-[10px] font-semibold text-amber-700 bg-amber-50 border border-amber-200 px-2 py-0.5 rounded-md"
                            >
                                Caps Lock aktif
                            </span>
                        </div>
                        <div class="relative">
                            <span class="pointer-events-none absolute inset-y-0 left-3.5 flex items-center text-slate-400">🔒</span>
                            <input
                                id="password"
                                name="password"
                                :type="showPassword ? 'text' : 'password'"
                                required
                                autocomplete="current-password"
                                @keyup="detectCaps($event)"
                                @keydown="detectCaps($event)"
                                placeholder="••••••••"
                                class="w-full rounded-xl border border-slate-200 bg-slate-50/70 focus:bg-white pl-10 pr-14 py-3 text-slate-900 placeholder-slate-400 focus:outline-none focus:border-indigo-500 focus:ring-2 focus:ring-indigo-500/20 transition"
                            >
                            <button
                                type="button"
                                @click="showPassword = !showPassword"
                                class="absolute inset-y-0 right-2.5 px-2.5 text-slate-500 hover:text-slate-800 font-semibold text-xs"
                                :aria-label="showPassword ? 'Sembunyikan password' : 'Tampilkan password'"
                                x-text="showPassword ? 'Hide' : 'Show'"
                            ></button>
                        </div>
                    </div>

                    <div class="flex items-center justify-between pt-1 text-xs">
                        <label class="inline-flex items-center gap-2 cursor-pointer text-slate-600 font-medium">
                            <input type="checkbox" name="remember" value="1" {{ old('remember') ? 'checked' : '' }} class="rounded border-slate-300 text-indigo-600 focus:ring-indigo-500">
                            <span>Ingat sesi saya</span>
                        </label>
                        <span class="text-slate-400">CSRF Protected</span>
                    </div>

                    <button
                        type="submit"
                        :disabled="submitting"
                        class="w-full py-3 px-4 rounded-xl bg-gradient-to-r from-indigo-600 to-cyan-600 hover:from-indigo-500 hover:to-cyan-500 text-white font-bold shadow-lg shadow-indigo-600/25 transition disabled:opacity-60 inline-flex items-center justify-center gap-2"
                    >
                        <svg x-show="submitting" class="w-4 h-4 animate-spin" viewBox="0 0 24 24" fill="none">
                            <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                            <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8v4a4 4 0 00-4 4H4z"></path>
                        </svg>
                        <span x-text="submitting ? 'Memverifikasi...' : 'Masuk ke Sistem'"></span>
                    </button>
                </form>

                {{-- Quick Fill (Hanya Local + Debug) --}}
                <template x-if="demoAccounts.length > 0">
                    <div class="mt-7 pt-5 border-t border-slate-100">
                        <p class="text-[10px] font-bold uppercase tracking-wider text-slate-400 mb-2">Quick Fill (Local Debug)</p>
                        <div class="flex flex-wrap gap-1.5">
                            <template x-for="acc in demoAccounts" :key="acc.login">
                                <button
                                    type="button"
                                    @click="login = acc.login"
                                    class="px-2.5 py-1 rounded-lg bg-slate-100 hover:bg-indigo-50 text-slate-700 hover:text-indigo-700 border border-slate-200 text-[11px] font-semibold transition"
                                    x-text="`${acc.label} (${acc.role})`"
                                ></button>
                            </template>
                        </div>
                    </div>
                </template>
            </div>

            <p class="text-[11px] text-slate-400 text-center lg:text-left">
                Butuh reset akun atau penyesuaian role? Hubungi IT / HR Administrator.
            </p>
        </div>
    </div>

    <script>
        function loginPortal(cfg) {
            return {
                login: cfg.initialLogin || '',
                demoAccounts: cfg.demoAccounts || [],
                showPassword: false,
                capsLock: false,
                submitting: false,
                detectCaps(e) {
                    if (typeof e.getModifierState === 'function') {
                        this.capsLock = e.getModifierState('CapsLock');
                    }
                },
            };
        }
    </script>
</body>
</html>