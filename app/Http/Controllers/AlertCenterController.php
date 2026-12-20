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
            $emp = DB::table('employees')
                ->when(Schema::hasColumn('employees', 'user_id'), fn ($q) => $q->orWhere('user_id', $user->id))
                ->when(Schema::hasColumn('employees', 'email') && ! empty($user->email), fn ($q) => $q->orWhere('email', $user->email))
                ->first();
            if ($emp) {
                return (int) $emp->id;
            }
        }

        return (int) $user->id;
    }

    public function index(Request $request): View
    {
        $employeeId = $this->currentEmployeeId();
        abort_unless($employeeId !== null, 403, 'Sesi karyawan tidak ditemukan.');

        $state = strtolower((string) $request->input('state', 'all')); // all | unread | read
        $module = strtoupper(trim((string) $request->input('module', '')));
        $severity = strtolower(trim((string) $request->input('severity', '')));
        $search = trim((string) $request->input('q', ''));

        $baseQuery = DB::table('user_alerts')
            ->where('recipient_employee_id', $employeeId);

        $counts = [
            'all'     => (clone $baseQuery)->count(),
            'unread'  => (clone $baseQuery)->whereNull('read_at')->count(),
            'read'    => (clone $baseQuery)->whereNotNull('read_at')->count(),
            'warning' => (clone $baseQuery)->whereNull('read_at')->where('severity', 'warning')->count(),
            'danger'  => (clone $baseQuery)->whereNull('read_at')->where('severity', 'danger')->count(),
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

        $alerts = (clone $baseQuery)
            ->when($state === 'unread', fn ($q) => $q->whereNull('read_at'))
            ->when($state === 'read', fn ($q) => $q->whereNotNull('read_at'))
            ->when($module !== '' && $module !== 'ALL', fn ($q) => $q->whereRaw('UPPER(module) = ?', [$module]))
            ->when($severity !== '' && $severity !== 'all', fn ($q) => $q->whereRaw('LOWER(severity) = ?', [$severity]))
            ->when($search !== '', function ($q) use ($search) {
                $q->where(function ($sub) use ($search) {
                    $sub->where('title', 'like', "%{$search}%")
                        ->orWhere('message', 'like', "%{$search}%")
                        ->orWhere('event_type', 'like', "%{$search}%");
                });
            })
            ->orderByRaw('CASE WHEN read_at IS NULL THEN 0 ELSE 1 END')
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

        $alert = DB::table('user_alerts')
            ->where('id', $id)
            ->where('recipient_employee_id', $employeeId)
            ->first();

        abort_unless($alert !== null, 404);

        if ($alert->read_at === null) {
            DB::table('user_alerts')
                ->where('id', $id)
                ->where('recipient_employee_id', $employeeId)
                ->update([
                    'read_at'    => now(),
                    'updated_at' => now(),
                ]);
        }

        $unreadCount = DB::table('user_alerts')
            ->where('recipient_employee_id', $employeeId)
            ->whereNull('read_at')
            ->count();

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

        DB::table('user_alerts')
            ->where('recipient_employee_id', $employeeId)
            ->whereNull('read_at')
            ->update([
                'read_at'    => now(),
                'updated_at' => now(),
            ]);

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