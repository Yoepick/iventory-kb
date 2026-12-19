<?php

namespace App\Http\Middleware;

use App\Models\Employee;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsurePermission
{
    public function handle(Request $request, Closure $next, string ...$permissions): Response
    {
        $user = $request->user();

        if (! $user) {
            if ($request->expectsJson()) {
                return response()->json(['message' => 'Unauthenticated.'], 401);
            }

            return redirect()->guest(route('login'));
        }

        if (isset($user->is_active) && ! (bool) $user->is_active) {
            abort(403, 'Akun Anda sedang nonaktif.');
        }

        $employee = $user instanceof Employee
            ? $user->loadMissing('jobLevel.roles.permissions')
            : $user->employee?->loadMissing('jobLevel.roles.permissions');

        if (! $employee || ! method_exists($employee, 'hasPermission')) {
            return $this->deny($request, 'Akun belum terhubung dengan data karyawan / level jabatan.');
        }

        if (method_exists($employee, 'hasRole') && $employee->hasRole('SUPER_ADMIN')) {
            return $next($request);
        }

        $requiredCodes = [];
        foreach ($permissions as $item) {
            foreach (explode('|', $item) as $code) {
                $code = trim($code);
                if ($code !== '') {
                    $requiredCodes[] = $code;
                }
            }
        }

        if ($requiredCodes === []) {
            return $next($request);
        }

        foreach ($requiredCodes as $code) {
            if ($employee->hasPermission($code)) {
                return $next($request);
            }
        }

        return $this->deny(
            $request,
            'Anda tidak memiliki hak akses (' . implode(' / ', $requiredCodes) . ').'
        );
    }

    private function deny(Request $request, string $message): Response
    {
        if ($request->expectsJson()) {
            return response()->json(['message' => $message], 403);
        }

        if ($request->header('X-Requested-With') === 'XMLHttpRequest') {
            return response()->json(['message' => $message], 403);
        }

        return redirect()
            ->back()
            ->with('toast', [
                'title' => 'Akses Ditolak',
                'message' => $message,
            ]);
    }
}