<?php

namespace App\Support;

use Illuminate\Support\Facades\Auth;

class PermissionGate
{
    public static function allows(string $module, string $action): bool
    {
        $user = Auth::user();
        $employee = $user instanceof \App\Models\Employee
            ? $user
            : (method_exists($user, 'getAttribute') ? $user?->employee : $user);

        if (! $employee) {
            return ! Auth::check();
        }

        if (method_exists($employee, 'hasRole') && $employee->hasRole('SUPER_ADMIN')) {
            return true;
        }

        if (! method_exists($employee, 'hasPermission')) {
            return false;
        }

        $module = strtolower(trim($module));
        $action = strtolower(trim($action));

        if ($action === 'approval') {
            $action = 'approve';
        }

        return $employee->hasPermission("{$module}.{$action}")
            || $employee->hasPermission("{$module}.all");
    }
}