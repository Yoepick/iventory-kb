<?php

namespace App\Http\Controllers;

use App\Models\Employee;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class AlertController extends Controller
{
    private function currentEmployeeId(): ?int
    {
        $user = auth()->user();
        if (! $user) {
            return null;
        }

        if ($user instanceof Employee) {
            return (int) $user->id;
        }

        if (! empty($user->employee_id)) {
            return (int) $user->employee_id;
        }

        if (method_exists($user, 'employee') && $user->employee) {
            return (int) $user->employee->id;
        }

        if (Schema::hasTable('employees') && Schema::hasColumn('employees', 'user_id')) {
            $empId = DB::table('employees')->where('user_id', $user->id)->value('id');
            if ($empId) {
                return (int) $empId;
            }
        }

        return null;
    }

    private function buildRecipientQuery(int $empId)
    {
        $emp = Employee::with('jobLevel.roles')->find($empId);

        $roleCodes = collect($emp?->jobLevel?->roles ?? [])
            ->pluck('code')
            ->filter()
            ->map(fn ($c) => strtoupper((string) $c))
            ->values()
            ->all();

        if (empty($roleCodes) && $emp && Schema::hasColumn('employees', 'role_id') && Schema::hasTable('roles')) {
            $directRoleCode = DB::table('roles')->where('id', $emp->role_id)->value('code');
            if ($directRoleCode) {
                $roleCodes = [strtoupper((string) $directRoleCode)];
            }
        }

        $deptId = $emp?->department_id;

        return DB::table('user_alerts')->where(function ($q) use ($empId, $roleCodes, $deptId) {
            $q->where('recipient_employee_id', $empId);

            if (! empty($roleCodes)) {
                $q->orWhere(function ($sub) use ($roleCodes) {
                    $sub->whereNull('recipient_employee_id')
                        ->whereIn(DB::raw('UPPER(recipient_role_code)'), $roleCodes);
                });
            }

            if ($deptId) {
                $q->orWhere(function ($sub) use ($deptId) {
                    $sub->whereNull('recipient_employee_id')
                        ->whereNull('recipient_role_code')
                        ->where('recipient_department_id', $deptId);
                });
            }
        });
    }

    public function feed(Request $request): JsonResponse
    {
        $empId = $this->currentEmployeeId();
        if (! $empId) {
            return response()->json(['unread_count' => 0, 'items' => [], 'toasts' => []]);
        }

        $baseQuery = $this->buildRecipientQuery($empId);

        $unreadCount = (clone $baseQuery)->whereNull('read_at')->count();
        $items = (clone $baseQuery)->orderByDesc('id')->limit(20)->get();

        $toasts = (clone $baseQuery)
            ->whereNull('read_at')
            ->whereNull('toast_shown_at')
            ->orderBy('id')
            ->limit(5)
            ->get();

        if ($toasts->isNotEmpty()) {
            DB::table('user_alerts')
                ->whereIn('id', $toasts->pluck('id'))
                ->update(['toast_shown_at' => now()]);
        }

        return response()->json([
            'unread_count' => $unreadCount,
            'items' => $items,
            'toasts' => $toasts,
        ]);
    }

    public function markRead(int $alert): JsonResponse
    {
        $empId = $this->currentEmployeeId();
        if (! $empId) {
            return response()->json(['ok' => false], 401);
        }

        $this->buildRecipientQuery($empId)
            ->where('id', $alert)
            ->update(['read_at' => now(), 'updated_at' => now()]);

        $unreadCount = $this->buildRecipientQuery($empId)->whereNull('read_at')->count();

        return response()->json(['ok' => true, 'unread_count' => $unreadCount]);
    }

    public function markAllRead(): JsonResponse
    {
        $empId = $this->currentEmployeeId();
        if (! $empId) {
            return response()->json(['ok' => false], 401);
        }

        $this->buildRecipientQuery($empId)
            ->whereNull('read_at')
            ->update(['read_at' => now(), 'updated_at' => now()]);

        return response()->json(['ok' => true, 'unread_count' => 0]);
    }
}