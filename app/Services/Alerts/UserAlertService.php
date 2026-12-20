<?php

namespace App\Services\Alerts;

use App\Models\Employee;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class UserAlertService
{
    public function notifyEmployee(
        int $employeeId,
        string $module,
        string $eventType,
        string $title,
        string $message,
        string $severity = 'info',
        ?string $actionUrl = null,
        ?string $dedupeKey = null,
        array $meta = []
    ): void {
        if (! Schema::hasTable('user_alerts')) {
            return;
        }

        $now = now();
        $row = [
            'recipient_employee_id' => $employeeId,
            'recipient_role_code' => null,
            'recipient_department_id' => null,
            'module' => $module,
            'event_type' => $eventType,
            'title' => $title,
            'message' => $message,
            'severity' => in_array($severity, ['info', 'success', 'warning', 'danger'], true) ? $severity : 'info',
            'action_url' => $actionUrl,
            'dedupe_key' => $dedupeKey,
            'meta_json' => empty($meta) ? null : json_encode($meta),
            'read_at' => null,
            'toast_shown_at' => null,
            'created_at' => $now,
            'updated_at' => $now,
        ];

        if ($dedupeKey) {
            DB::table('user_alerts')->upsert(
                [$row],
                ['recipient_employee_id', 'dedupe_key'],
                ['title', 'message', 'severity', 'action_url', 'meta_json', 'read_at', 'toast_shown_at', 'updated_at']
            );
            return;
        }

        DB::table('user_alerts')->insert($row);
    }

    /**
     * Kirim alert ke semua karyawan aktif yang memiliki salah satu permission code.
     */
    public function notifyPermissionHolders(
        array $permissionCodes,
        string $module,
        string $eventType,
        string $title,
        string $message,
        string $severity = 'warning',
        ?string $actionUrl = null,
        ?string $dedupePrefix = null,
        array $meta = []
    ): void {
        if (! Schema::hasTable('employees')) {
            return;
        }

        $codes = $this->expandPermissionCodes($permissionCodes);
        $recipientIds = collect();

        // 1. Cek via Eloquent (hasRole / hasPermission / jobLevel.roles.permissions)
        $eloquentIds = Employee::query()
            ->where('is_active', true)
            ->with('jobLevel.roles.permissions')
            ->get()
            ->filter(function ($emp) use ($codes) {
                if (method_exists($emp, 'hasRole') && $emp->hasRole('SUPER_ADMIN')) {
                    return true;
                }
                if (method_exists($emp, 'hasPermission')) {
                    foreach ($codes as $code) {
                        if ($emp->hasPermission($code)) {
                            return true;
                        }
                    }
                }
                $rolePerms = collect($emp->jobLevel?->roles ?? [])
                    ->flatMap(fn ($r) => $r->permissions ?? collect())
                    ->map(fn ($p) => strtolower(trim((string) ($p->code ?? ''))));

                return $rolePerms->intersect($codes)->isNotEmpty();
            })
            ->pluck('id');

        $recipientIds = $recipientIds->merge($eloquentIds);

        // 2. Fallback langsung via employees.role_id -> role_permission -> permissions
        if (
            Schema::hasColumn('employees', 'role_id')
            && Schema::hasTable('role_permission')
            && Schema::hasTable('permissions')
            && ! empty($codes)
        ) {
            $directRoleEmpIds = DB::table('employees as e')
                ->join('role_permission as rp', 'rp.role_id', '=', 'e.role_id')
                ->join('permissions as p', 'p.id', '=', 'rp.permission_id')
                ->where('e.is_active', true)
                ->whereNotNull('e.role_id')
                ->whereIn(DB::raw('LOWER(p.code)'), $codes)
                ->pluck('e.id');

            $recipientIds = $recipientIds->merge($directRoleEmpIds);
        }

        // 3. Fallback via pivot employee_role / role_employee jika ada
        foreach (['employee_role', 'role_employee'] as $pivot) {
            if (Schema::hasTable($pivot) && Schema::hasTable('role_permission') && Schema::hasTable('permissions') && ! empty($codes)) {
                $pivotEmpIds = DB::table('employees as e')
                    ->join("{$pivot} as er", 'er.employee_id', '=', 'e.id')
                    ->join('role_permission as rp', 'rp.role_id', '=', 'er.role_id')
                    ->join('permissions as p', 'p.id', '=', 'rp.permission_id')
                    ->where('e.is_active', true)
                    ->whereIn(DB::raw('LOWER(p.code)'), $codes)
                    ->pluck('e.id');

                $recipientIds = $recipientIds->merge($pivotEmpIds);
            }
        }

        $finalIds = $recipientIds
            ->map(fn ($id) => (int) $id)
            ->filter(fn ($id) => $id > 0)
            ->unique()
            ->values();

        foreach ($finalIds as $empId) {
            $this->notifyEmployee(
                employeeId: $empId,
                module: $module,
                eventType: $eventType,
                title: $title,
                message: $message,
                severity: $severity,
                actionUrl: $actionUrl,
                dedupeKey: $dedupePrefix ? "{$dedupePrefix}:emp:{$empId}" : null,
                meta: $meta
            );
        }
    }

    private function expandPermissionCodes(array $codes): array
    {
        $aliases = [
            'sales_order' => 'sales_orders',
            'sales_orders' => 'sales_order',
        ];

        $expanded = [];
        foreach ($codes as $code) {
            $c = strtolower(trim((string) $code));
            if ($c === '') {
                continue;
            }
            $expanded[] = $c;

            if (str_contains($c, '.')) {
                [$prefix, $rest] = explode('.', $c, 2);
                if (isset($aliases[$prefix])) {
                    $expanded[] = "{$aliases[$prefix]}.{$rest}";
                }
            }
        }

        return array_values(array_unique($expanded));
    }
}