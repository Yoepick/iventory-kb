<?php

namespace App\Services\Alerts;

use App\Models\Employee;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

class UserAlertService
{
    private const ALLOWED_SEVERITIES = ['info', 'success', 'warning', 'danger'];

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
        if ($employeeId <= 0 || ! Schema::hasTable('user_alerts')) {
            return;
        }

        $now = now();
        $columns = Schema::getColumnListing('user_alerts');
        $hasCol = fn (string $col): bool => in_array($col, $columns, true);

        $normalizedSeverity = strtolower(trim($severity));
        if ($normalizedSeverity === 'error') {
            $normalizedSeverity = 'danger';
        }
        if (! in_array($normalizedSeverity, self::ALLOWED_SEVERITIES, true)) {
            $normalizedSeverity = 'info';
        }

        $candidate = [
            'recipient_employee_id'   => $employeeId,
            'recipient_role_code'     => null,
            'recipient_department_id' => null,
            'module'                  => $module,
            'event_type'              => $eventType,
            'title'                   => $title,
            'message'                 => $message,
            'severity'                => $normalizedSeverity,
            'action_url'              => $actionUrl,
            'dedupe_key'              => $dedupeKey,
            'meta_json'               => empty($meta) ? null : json_encode($meta),
            'read_at'                 => null,
            'toast_shown_at'          => null,
            'created_at'              => $now,
            'updated_at'              => $now,
        ];

        $row = array_intersect_key($candidate, array_flip($columns));

        try {
            if ($dedupeKey && $hasCol('recipient_employee_id') && $hasCol('dedupe_key')) {
                $updateCols = array_values(array_intersect([
                    'module',
                    'event_type',
                    'title',
                    'message',
                    'severity',
                    'action_url',
                    'meta_json',
                    'read_at',
                    'toast_shown_at',
                    'updated_at',
                ], $columns));

                DB::table('user_alerts')->upsert(
                    [$row],
                    ['recipient_employee_id', 'dedupe_key'],
                    $updateCols
                );

                return;
            }

            DB::table('user_alerts')->insert($row);
        } catch (\Throwable $e) {
            Log::warning('UserAlertService::notifyEmployee gagal', [
                'employee_id' => $employeeId,
                'event_type'  => $eventType,
                'error'       => $e->getMessage(),
            ]);
        }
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

        $activeEmployeesQuery = Employee::query();
        if (Schema::hasColumn('employees', 'is_active')) {
            $activeEmployeesQuery->where('is_active', true);
        }

        // 1. Cek via Eloquent (jobLevel -> roles -> permissions)
        $activeEmployeesQuery
            ->select(['id', 'job_level_id'])
            ->with(['jobLevel:id', 'jobLevel.roles:id,code', 'jobLevel.roles.permissions:id,code'])
            ->chunkById(200, function ($chunk) use ($codes, &$recipientIds) {
                foreach ($chunk as $emp) {
                    if (method_exists($emp, 'hasRole') && $emp->hasRole('SUPER_ADMIN')) {
                        $recipientIds->push($emp->id);
                        continue;
                    }

                    if (method_exists($emp, 'hasPermission')) {
                        $matched = false;
                        foreach ($codes as $code) {
                            if ($emp->hasPermission($code)) {
                                $matched = true;
                                break;
                            }
                        }
                        if ($matched) {
                            $recipientIds->push($emp->id);
                            continue;
                        }
                    }

                    $rolePerms = collect($emp->jobLevel?->roles ?? [])
                        ->flatMap(fn ($r) => $r->permissions ?? collect())
                        ->map(fn ($p) => strtolower(trim((string) ($p->code ?? ''))));

                    if ($rolePerms->intersect($codes)->isNotEmpty()) {
                        $recipientIds->push($emp->id);
                    }
                }
            });

        // 2. Fallback langsung via employees.role_id -> role_permission -> permissions
        if (
            Schema::hasColumn('employees', 'role_id')
            && Schema::hasTable('role_permission')
            && Schema::hasTable('permissions')
            && ! empty($codes)
        ) {
            $q = DB::table('employees as e')
                ->join('role_permission as rp', 'rp.role_id', '=', 'e.role_id')
                ->join('permissions as p', 'p.id', '=', 'rp.permission_id')
                ->whereNotNull('e.role_id')
                ->whereIn(DB::raw('LOWER(p.code)'), $codes);

            if (Schema::hasColumn('employees', 'is_active')) {
                $q->where('e.is_active', true);
            }

            $recipientIds = $recipientIds->merge($q->pluck('e.id'));
        }

        // 3. Fallback via pivot employee_role / role_employee jika ada
        foreach (['employee_role', 'role_employee'] as $pivot) {
            if (
                Schema::hasTable($pivot)
                && Schema::hasTable('role_permission')
                && Schema::hasTable('permissions')
                && ! empty($codes)
            ) {
                $q = DB::table('employees as e')
                    ->join("{$pivot} as er", 'er.employee_id', '=', 'e.id')
                    ->join('role_permission as rp', 'rp.role_id', '=', 'er.role_id')
                    ->join('permissions as p', 'p.id', '=', 'rp.permission_id')
                    ->whereIn(DB::raw('LOWER(p.code)'), $codes);

                if (Schema::hasColumn('employees', 'is_active')) {
                    $q->where('e.is_active', true);
                }

                $recipientIds = $recipientIds->merge($q->pluck('e.id'));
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
            'sales_order'      => 'sales_orders',
            'sales_orders'     => 'sales_order',
            'qc_parameter'     => 'qc_parameters',
            'qc_parameters'    => 'qc_parameter',
            'qc'               => 'qc',
            'warehouse'        => 'warehouses',
            'warehouses'       => 'warehouse',
            'warehouse_stock'  => 'warehouse_stocks',
            'warehouse_stocks' => 'warehouse_stock',
            'work_center'      => 'work_centers',
            'work_centers'     => 'work_center',
            'production_wip'   => 'production_wip',
        ];

        $expanded = [];
        foreach ($codes as $code) {
            $c = strtolower(trim((string) $code));
            if ($c === '') {
                continue;
            }

            $normalized = str_replace('-', '_', $c);
            $expanded[] = $c;
            $expanded[] = $normalized;

            if (str_contains($normalized, '.')) {
                [$prefix, $rest] = explode('.', $normalized, 2);

                if ($prefix === 'menu' && str_contains($rest, '.')) {
                    [$mod, $act] = explode('.', $rest, 2);
                    $expanded[] = "{$mod}.{$act}";
                    $expanded[] = "{$mod}.all";

                    if (isset($aliases[$mod])) {
                        $alt = $aliases[$mod];
                        $expanded[] = "menu.{$alt}.{$act}";
                        $expanded[] = "{$alt}.{$act}";
                        $expanded[] = "{$alt}.all";
                    }
                } else {
                    $expanded[] = "menu.{$prefix}.view";
                    $expanded[] = "{$prefix}.all";

                    if (isset($aliases[$prefix])) {
                        $alt = $aliases[$prefix];
                        $expanded[] = "{$alt}.{$rest}";
                        $expanded[] = "{$alt}.all";
                        $expanded[] = "menu.{$alt}.view";
                    }
                }
            }
        }

        return array_values(array_unique($expanded));
    }
}