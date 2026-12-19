<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class LoginController extends Controller
{
    public function show(Request $request): View
    {
        $demoAccounts = [];
        if (app()->environment('local') && config('app.debug')) {
            $demoAccounts = [
                ['label' => 'IT Admin', 'login' => 'budi.it@kawasanberikat.local', 'role' => 'SUPER_ADMIN'],
                ['label' => 'PPIC Lead', 'login' => 'ppic.lead', 'role' => 'PPIC_LEAD'],
                ['label' => 'Dept Head', 'login' => 'dept.head', 'role' => 'DEPT_HEAD'],
            ];
        }

        return view('auth.login', [
            'demoAccounts' => $demoAccounts,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'login' => ['required', 'string', 'max:120'],
            'password' => ['required', 'string', 'min:4', 'max:255'],
            'remember' => ['nullable', 'boolean'],
        ], [
            'login.required' => 'Username, NIK, atau email wajib diisi.',
            'password.required' => 'Password wajib diisi.',
        ]);

        $loginInput = trim($validated['login']);
        $throttleKey = $this->throttleKey($loginInput, $request->ip());

        if (RateLimiter::tooManyAttempts($throttleKey, 5)) {
            $seconds = RateLimiter::availableIn($throttleKey);

            throw ValidationException::withMessages([
                'login' => "Terlalu banyak percobaan login. Coba lagi dalam {$seconds} detik.",
            ]);
        }

        $authenticated = false;
        foreach ($this->buildCredentials($loginInput, $validated['password']) as $credentials) {
            if (Auth::attempt($credentials, $request->boolean('remember'))) {
                $authenticated = true;
                break;
            }
        }

        if (! $authenticated) {
            RateLimiter::hit($throttleKey, 60);

            throw ValidationException::withMessages([
                'login' => 'Kredensial tidak valid atau akun tidak ditemukan.',
            ]);
        }

        RateLimiter::clear($throttleKey);
        $request->session()->regenerate();

        /** @var \App\Models\Employee $employee */
        $employee = $request->user();

        if (isset($employee->is_active) && ! (bool) $employee->is_active) {
            Auth::logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            throw ValidationException::withMessages([
                'login' => 'Akun karyawan sedang nonaktif. Hubungi administrator.',
            ]);
        }

        $employee->loadMissing('department', 'jobLevel.roles.permissions');

        $request->session()->put('auth_access_summary', [
            'employee_id' => $employee->id,
            'department_code' => $employee->department?->code,
            'job_level_code' => $employee->jobLevel?->code,
            'roles' => $employee->jobLevel?->roles?->where('is_active', true)->pluck('code')->values()->all() ?? [],
        ]);

        return redirect()
            ->intended($this->resolveLandingRoute($employee))
            ->with('toast', [
                'title' => 'Login Berhasil',
                'message' => 'Selamat datang kembali, ' . ($employee->name ?? $loginInput) . '.',
            ]);
    }

    public function destroy(Request $request): RedirectResponse
    {
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()
            ->route('login')
            ->with('toast', [
                'title' => 'Logout',
                'message' => 'Sesi Anda telah berakhir dengan aman.',
            ]);
    }

    private function throttleKey(string $login, string $ip): string
    {
        return Str::transliterate(Str::lower($login) . '|' . $ip);
    }

    /**
     * @return array<int, array<string, string>>
     */
    private function buildCredentials(string $login, string $password): array
    {
        $candidates = [];

        if (filter_var($login, FILTER_VALIDATE_EMAIL)) {
            $candidates[] = ['email' => Str::lower($login), 'password' => $password];
        }

        $candidates[] = ['username' => $login, 'password' => $password];
        $candidates[] = ['nik' => $login, 'password' => $password];

        return $candidates;
    }

    private function resolveLandingRoute($employee): string
    {
        if (Route::has('inventory.dashboard')) {
            return route('inventory.dashboard');
        }

        if ($employee && method_exists($employee, 'hasPermission')) {
            if ($employee->hasPermission('menu.sales_order.view') && Route::has('sales-orders.index')) {
                return route('sales-orders.index');
            }
            if ($employee->hasPermission('menu.roles.view') && Route::has('master.roles.index')) {
                return route('master.roles.index');
            }
        }

        return url('/');
    }
}