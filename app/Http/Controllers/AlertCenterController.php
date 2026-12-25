<?php

namespace App\Http\Controllers;

use App\Models\Employee;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\View\View;

class AlertCenterController extends Controller
{
    private ?string $cachedRecipientCol = null;
    private bool $schemaResolved = false;
    private ?bool $hasReadAtCol = null;
    private ?bool $hasIsReadCol = null;
    private ?bool $hasUpdatedAtCol = null;

    private function resolveAlertSchema(): void
    {
        if ($this->schemaResolved) {
            return;
        }

        $this->schemaResolved = true;

        if (! Schema::hasTable('user_alerts')) {
            $this->cachedRecipientCol = null;
            $this->hasReadAtCol = false;
            $this->hasIsReadCol = false;
            $this->hasUpdatedAtCol = false;
            return;
        }

        foreach (['recipient_employee_id', 'employee_id', 'user_id'] as $col) {
            if (Schema::hasColumn('user_alerts', $col)) {
                $this->cachedRecipientCol = $col;
                break;
            }
        }

        $this->hasReadAtCol = Schema::hasColumn('user_alerts', 'read_at');
        $this->hasIsReadCol = Schema::hasColumn('user_alerts', 'is_read');
        $this->hasUpdatedAtCol = Schema::hasColumn('user_alerts', 'updated_at');
    }

    private function currentEmployeeId(): ?int
    {
        $user = auth()->user();
        if (! $user) {
            return null;
        }

        if ($user instanceof Employee) {
            return (int) $user->id;
        }

        $empId = data_get($user, 'employee_id') ?? data_get($user, 'employee.id');
        if ($empId) {
            return (int) $empId;
        }

        if (Schema::hasTable('employees')) {
            $hasUserId = Schema::hasColumn('employees', 'user_id');
            $hasEmail = Schema::hasColumn('employees', 'email') && ! empty($user->email);

            if ($hasUserId || $hasEmail) {
                $emp = DB::table('employees')
                    ->where(function ($q) use ($user, $hasUserId, $hasEmail) {
                        if ($hasUserId) {
                            $q->where('user_id', $user->id);
                        }
                        if ($hasEmail) {
                            $method = $hasUserId ? 'orWhere' : 'where';
                            $q->{$method}('email', $user->email);
                        }
                    })
                    ->first();

                if ($emp) {
                    return (int) $emp->id;
                }
            }
        }

        $this->resolveAlertSchema();
        if ($this->cachedRecipientCol === 'user_id') {
            return (int) $user->id;
        }

        return null;
    }

    private function baseQuery(int $employeeId)
    {
        $this->resolveAlertSchema();
        $col = $this->cachedRecipientCol ?? 'recipient_employee_id';

        return DB::table('user_alerts')->where($col, $employeeId);
    }

    private function applyUnreadScope($query)
    {
        $this->resolveAlertSchema();

        if ($this->hasReadAtCol) {
            return $query->whereNull('read_at');
        }
        if ($this->hasIsReadCol) {
            return $query->where('is_read', 0);
        }

        return $query;
    }

    private function applyReadScope($query)
    {
        $this->resolveAlertSchema();

        if ($this->hasReadAtCol) {
            return $query->whereNotNull('read_at');
        }
        if ($this->hasIsReadCol) {
            return $query->where('is_read', 1);
        }

        return $query->whereRaw('1 = 0');
    }

    public function index(Request $request): View
    {
        $employeeId = $this->currentEmployeeId();
        abort_unless($employeeId !== null, 403, 'Sesi karyawan tidak ditemukan.');

        $this->resolveAlertSchema();

        $state = strtolower((string) $request->input('state', 'all')); // all | unread | read
        $module = strtoupper(trim((string) $request->input('module', '')));
        $severity = strtolower(trim((string) $request->input('severity', '')));
        $search = trim((string) $request->input('q', ''));

        if (! Schema::hasTable('user_alerts')) {
            $empty = new \Illuminate\Pagination\LengthAwarePaginator([], 0, 20);
            $counts = ['all' => 0, 'unread' => 0, 'read' => 0, 'warning' => 0, 'danger' => 0];
            $modules = collect();

            return view('pages.alerts.index', [
                'alerts'   => $empty,
                'counts'   => $counts,
                'modules'  => $modules,
                'state'    => $state,
                'module'   => $module,
                'severity' => $severity,
                'search'   => $search,
            ]);
        }

        $baseQuery = $this->baseQuery($employeeId);

        $counts = [
            'all'     => (clone $baseQuery)->count(),
            'unread'  => $this->applyUnreadScope(clone $baseQuery)->count(),
            'read'    => $this->applyReadScope(clone $baseQuery)->count(),
            'warning' => $this->applyUnreadScope(clone $baseQuery)->whereRaw("LOWER(COALESCE(severity, '')) = 'warning'")->count(),
            'danger'  => $this->applyUnreadScope(clone $baseQuery)->whereRaw("LOWER(COALESCE(severity, '')) IN ('danger', 'error')")->count(),
        ];

        $modules = (clone $baseQuery)
            ->whereNotNull('module')
            ->where('module', '!=', '')
            ->distinct()
            ->orderBy('module')
            ->pluck('module')
            ->map(fn ($m) => strtoupper((string) $m))
            ->unique()
            ->values();

        $query = (clone $baseQuery)
            ->when($state === 'unread', fn ($q) => $this->applyUnreadScope($q))
            ->when($state === 'read', fn ($q) => $this->applyReadScope($q))
            ->when($module !== '' && $module !== 'ALL', fn ($q) => $q->whereRaw('UPPER(module) = ?', [$module]))
            ->when($severity !== '' && $severity !== 'all', fn ($q) => $q->whereRaw('LOWER(severity) = ?', [$severity]))
            ->when($search !== '', function ($q) use ($search) {
                $q->where(function ($sub) use ($search) {
                    $sub->where('title', 'like', "%{$search}%")
                        ->orWhere('message', 'like', "%{$search}%")
                        ->orWhere('event_type', 'like', "%{$search}%");
                });
            });

        if ($this->hasReadAtCol) {
            $query->orderByRaw('CASE WHEN read_at IS NULL THEN 0 ELSE 1 END');
        } elseif ($this->hasIsReadCol) {
            $query->orderBy('is_read');
        }

        $alerts = $query
            ->orderByDesc('id')
            ->paginate(20)
            ->withQueryString();

        return view('pages.alerts.index', compact(
            'alerts',
            'counts',
            'modules',
            'state',
            'module',
            'severity',
            'search'
        ));
    }

    public function markRead(Request $request, int $id): JsonResponse|RedirectResponse
    {
        $employeeId = $this->currentEmployeeId();
        abort_unless($employeeId !== null, 403);

        if (! Schema::hasTable('user_alerts')) {
            abort(404);
        }

        $this->resolveAlertSchema();

        $alert = $this->baseQuery($employeeId)->where('id', $id)->first();
        abort_unless($alert !== null, 404);

        $isAlreadyRead = $this->hasReadAtCol
            ? ($alert->read_at !== null)
            : ($this->hasIsReadCol ? ((int) ($alert->is_read ?? 0) === 1) : false);

        if (! $isAlreadyRead) {
            $update = [];
            if ($this->hasReadAtCol) {
                $update['read_at'] = now();
            }
            if ($this->hasIsReadCol) {
                $update['is_read'] = 1;
            }
            if ($this->hasUpdatedAtCol) {
                $update['updated_at'] = now();
            }

            if (! empty($update)) {
                $this->baseQuery($employeeId)->where('id', $id)->update($update);
            }
        }

        $unreadCount = $this->applyUnreadScope($this->baseQuery($employeeId))->count();

        if ($request->expectsJson() || $request->ajax()) {
            return response()->json([
                'ok'           => true,
                'id'           => $id,
                'unread_count' => $unreadCount,
            ]);
        }

        $targetUrl = (string) ($alert->action_url ?? '');
        if ($targetUrl !== '' && (str_starts_with($targetUrl, '/') || str_starts_with($targetUrl, url('/')))) {
            return redirect()->to($targetUrl);
        }

        return back()->with('toast', [
            'title'    => 'Notifikasi Dibaca',
            'message'  => 'Status notifikasi diperbarui.',
            'severity' => 'info',
        ]);
    }

    public function markAllRead(Request $request): JsonResponse|RedirectResponse
    {
        $employeeId = $this->currentEmployeeId();
        abort_unless($employeeId !== null, 403);

        if (Schema::hasTable('user_alerts')) {
            $this->resolveAlertSchema();

            $update = [];
            if ($this->hasReadAtCol) {
                $update['read_at'] = now();
            }
            if ($this->hasIsReadCol) {
                $update['is_read'] = 1;
            }
            if ($this->hasUpdatedAtCol) {
                $update['updated_at'] = now();
            }

            if (! empty($update)) {
                $this->applyUnreadScope($this->baseQuery($employeeId))->update($update);
            }
        }

        if ($request->expectsJson() || $request->ajax()) {
            return response()->json([
                'ok'           => true,
                'unread_count' => 0,
            ]);
        }

        return back()->with('toast', [
            'title'    => 'Semua Dibaca',
            'message'  => 'Seluruh notifikasi Anda telah ditandai dibaca.',
            'severity' => 'success',
        ]);
    }
}