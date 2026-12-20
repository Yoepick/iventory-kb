<?php

namespace App\Providers;

use App\Models\Employee;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        View::composer('layouts.app', function ($view) {
            if (app()->runningInConsole() || ! auth()->check() || ! Schema::hasTable('user_alerts')) {
                $view->with([
                    'unreadNotificationsCount' => 0,
                    'headerNotifications' => [],
                ]);
                return;
            }

            $user = auth()->user();
            $empId = $user instanceof Employee
                ? (int) $user->id
                : (int) ($user->employee?->id ?? $user->id);

            $emp = Employee::with('jobLevel.roles')->find($empId);
            $roleCodes = collect($emp?->jobLevel?->roles ?? [])
                ->pluck('code')
                ->filter()
                ->map(fn ($c) => strtoupper(trim((string) $c)))
                ->unique()
                ->values()
                ->all();

            $deptId = $emp?->department_id ? (int) $emp->department_id : null;
            $hasExpiresAt = Schema::hasColumn('user_alerts', 'expires_at');

            $baseQuery = DB::table('user_alerts')
                ->where(function ($q) use ($empId, $roleCodes, $deptId) {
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
                })
                ->when($hasExpiresAt, function ($q) {
                    $q->where(function ($sub) {
                        $sub->whereNull('expires_at')
                            ->orWhere('expires_at', '>', now());
                    });
                });

            $unreadCount = (clone $baseQuery)->whereNull('read_at')->count();

            $items = (clone $baseQuery)
                ->orderByDesc('id')
                ->limit(15)
                ->get()
                ->map(function ($row) {
                    return [
                        'id'         => (int) $row->id,
                        'module'     => $row->module ?? null,
                        'event_type' => $row->event_type ?? null,
                        'title'      => $row->title ?? 'Notifikasi',
                        'message'    => $row->message ?? '',
                        'severity'   => $row->severity ?? 'info',
                        'action_url' => $row->action_url ?? null,
                        'read_at'    => $row->read_at ?? null,
                        'created_at' => $row->created_at ? (string) $row->created_at : '',
                    ];
                })
                ->values()
                ->all();

            $view->with([
                'unreadNotificationsCount' => $unreadCount,
                'headerNotifications' => $items,
            ]);
        });
    }
}