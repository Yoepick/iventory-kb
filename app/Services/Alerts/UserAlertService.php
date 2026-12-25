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
     * Kirim alert berdasarkan aturan DB (alert_routing_rules) jika tersedia;
     * jika belum ada aturan aktif atau hasil routing kosong, fallback ke pemegang permission.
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

        $routed = $this->resolveRoutingRecipients($module, $eventType, $meta);
        $finalIds = collect();

        if ($routed !== null) {
            $recipientIds = collect($routed['recipient_ids']);

            if (! empty($routed['notify_actor'])) {
                $actorId = $this->resolveActorEmployeeId($meta);
                if ($actorId > 0) {
                    $recipientIds->push($actorId);
                }
            }

            $finalIds = $recipientIds
                ->map(fn ($id) => (int) $id)
                ->filter(fn ($id) => $id > 0)
                ->unique()
                ->values();
        }

        if ($finalIds->isEmpty()) {
            $codes = $this->expandPermissionCodes($permissionCodes);
            $recipientIds = collect($this->employeeIdsByPermissionCodes($codes));

            $activeEmployeesQuery = Employee::query();
            if (Schema::hasColumn('employees', 'is_active')) {
                $activeEmployeesQuery->where('is_active', true);
            }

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

            $finalIds = $recipientIds
                ->map(fn ($id) => (int) $id)
                ->filter(fn ($id) => $id > 0)
                ->unique()
                ->values();
        }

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

    /**
     * @return array{recipient_ids: array<int, int>, notify_actor: bool}|null
     */
    private function resolveRoutingRecipients(string $module, string $eventType, array $meta): ?array
    {
        if (! Schema::hasTable('alert_routing_rules')) {
            return null;
        }

        $workCenterId = isset($meta['work_center_id']) ? (int) $meta['work_center_id'] : 0;

        $rules = DB::table('alert_routing_rules')
            ->where('is_active', 1)
            ->whereRaw('UPPER(module) = ?', [strtoupper(trim($module))])
            ->whereRaw('UPPER(event_type) = ?', [strtoupper(trim($eventType))])
            ->where(function ($q) use ($workCenterId) {
                $q->whereNull('work_center_id');
                if ($workCenterId > 0) {
                    $q->orWhere('work_center_id', $workCenterId);
                }
            })
            ->get();

        if ($rules->isEmpty()) {
            return null;
        }

        $recipientIds = collect();
        $notifyActor = false;

        foreach ($rules as $rule) {
            if (! empty($rule->notify_actor)) {
                $notifyActor = true;
            }

            $targetType = strtoupper(trim((string) ($rule->target_type ?? '')));

            if ($targetType === 'EMPLOYEE' && ! empty($rule->employee_id)) {
                $recipientIds->push((int) $rule->employee_id);
                continue;
            }

            if ($targetType === 'ROLE' && ! empty($rule->role_id)) {
                $recipientIds = $recipientIds->merge($this->employeeIdsByRoleId((int) $rule->role_id));
                continue;
            }

            if ($targetType === 'PERMISSION' && ! empty($rule->permission_code)) {
                $codes = $this->expandPermissionCodes([(string) $rule->permission_code]);
                if (! empty($codes)) {
                    $recipientIds = $recipientIds->merge($this->employeeIdsByPermissionCodes($codes));
                }
            }
        }

        return [
            'recipient_ids' => $recipientIds
                ->map(fn ($id) => (int) $id)
                ->filter(fn ($id) => $id > 0)
                ->unique()
                ->values()
                ->all(),
            'notify_actor'  => $notifyActor,
        ];
    }

    /**
     * @return array<int, int>
     */
    private function employeeIdsByRoleId(int $roleId): array
    {
        if ($roleId <= 0 || ! Schema::hasTable('employees')) {
            return [];
        }

        $ids = collect();
        $hasActive = Schema::hasColumn('employees', 'is_active');

        foreach (['job_level_roles', 'role_job_levels'] as $pivot) {
            if (Schema::hasTable($pivot) && Schema::hasColumn('employees', 'job_level_id')) {
                $q = DB::table('employees as e')
                    ->join("{$pivot} as jlr", 'jlr.job_level_id', '=', 'e.job_level_id')
                    ->where('jlr.role_id', $roleId);
                if ($hasActive) {
                    $q->where('e.is_active', true);
                }
                $ids = $ids->merge($q->pluck('e.id'));
            }
        }

        if (Schema::hasColumn('employees', 'role_id')) {
            $q = DB::table('employees')->where('role_id', $roleId);
            if ($hasActive) {
                $q->where('is_active', true);
            }
            $ids = $ids->merge($q->pluck('id'));
        }

        foreach (['employee_role', 'role_employee'] as $pivot) {
            if (Schema::hasTable($pivot)) {
                $q = DB::table('employees as e')
                    ->join("{$pivot} as er", 'er.employee_id', '=', 'e.id')
                    ->where('er.role_id', $roleId);
                if ($hasActive) {
                    $q->where('e.is_active', true);
                }
                $ids = $ids->merge($q->pluck('e.id'));
            }
        }

        return $ids->map(fn ($id) => (int) $id)->filter(fn ($id) => $id > 0)->unique()->values()->all();
    }

    /**
     * @param array<int, string> $codes
     * @return array<int, int>
     */
    private function employeeIdsByPermissionCodes(array $codes): array
    {
        if (empty($codes) || ! Schema::hasTable('employees') || ! Schema::hasTable('permissions')) {
            return [];
        }

        $permPivot = Schema::hasTable('role_permission')
            ? 'role_permission'
            : (Schema::hasTable('role_permissions') ? 'role_permissions' : null);

        if (! $permPivot) {
            return [];
        }

        $ids = collect();
        $hasActive = Schema::hasColumn('employees', 'is_active');

        foreach (['job_level_roles', 'role_job_levels'] as $pivot) {
            if (Schema::hasTable($pivot) && Schema::hasColumn('employees', 'job_level_id')) {
                $q = DB::table('employees as e')
                    ->join("{$pivot} as jlr", 'jlr.job_level_id', '=', 'e.job_level_id')
                    ->join("{$permPivot} as rp", 'rp.role_id', '=', 'jlr.role_id')
                    ->join('permissions as p', 'p.id', '=', 'rp.permission_id')
                    ->whereIn(DB::raw('LOWER(p.code)'), $codes);
                if ($hasActive) {
                    $q->where('e.is_active', true);
                }
                $ids = $ids->merge($q->pluck('e.id'));
            }
        }

        if (Schema::hasColumn('employees', 'role_id')) {
            $q = DB::table('employees as e')
                ->join("{$permPivot} as rp", 'rp.role_id', '=', 'e.role_id')
                ->join('permissions as p', 'p.id', '=', 'rp.permission_id')
                ->whereNotNull('e.role_id')
                ->whereIn(DB::raw('LOWER(p.code)'), $codes);
            if ($hasActive) {
                $q->where('e.is_active', true);
            }
            $ids = $ids->merge($q->pluck('e.id'));
        }

        foreach (['employee_role', 'role_employee'] as $pivot) {
            if (Schema::hasTable($pivot)) {
                $q = DB::table('employees as e')
                    ->join("{$pivot} as er", 'er.employee_id', '=', 'e.id')
                    ->join("{$permPivot} as rp", 'rp.role_id', '=', 'er.role_id')
                    ->join('permissions as p', 'p.id', '=', 'rp.permission_id')
                    ->whereIn(DB::raw('LOWER(p.code)'), $codes);
                if ($hasActive) {
                    $q->where('e.is_active', true);
                }
                $ids = $ids->merge($q->pluck('e.id'));
            }
        }

        return $ids->map(fn ($id) => (int) $id)->filter(fn ($id) => $id > 0)->unique()->values()->all();
    }

    private function resolveActorEmployeeId(array $meta): int
    {
        foreach (['actor_employee_id', 'employee_id'] as $key) {
            if (! empty($meta[$key]) && (int) $meta[$key] > 0) {
                return (int) $meta[$key];
            }
        }

        $user = auth()->user();
        if (! $user) {
            return 0;
        }

        if ($user instanceof Employee) {
            return (int) $user->id;
        }

        if (isset($user->employee) && $user->employee instanceof Employee) {
            return (int) $user->employee->id;
        }

        if (Schema::hasTable('employees') && Schema::hasColumn('employees', 'user_id')) {
            $empId = DB::table('employees')->where('user_id', $user->id)->value('id');
            if ($empId) {
                return (int) $empId;
            }
        }

        return isset($user->employee_id) ? (int) $user->employee_id : 0;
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