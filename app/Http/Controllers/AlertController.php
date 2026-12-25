<?php

namespace App\Http\Controllers;

use App\Models\Employee;
use App\Models\QcInspection;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class AlertController extends Controller
{
    private ?string $cachedRecipientCol = null;
    private bool $recipientColResolved = false;
    private ?bool $hasReadAtCol = null;
    private ?bool $hasIsReadCol = null;
    private ?bool $hasUpdatedAtCol = null;

    private function currentEmployee(): ?Employee
    {
        $user = auth()->user();
        if (! $user) {
            return null;
        }

        if ($user instanceof Employee) {
            return $user;
        }

        if (isset($user->employee) && $user->employee instanceof Employee) {
            return $user->employee;
        }

        if (Schema::hasTable('employees')) {
            if (Schema::hasColumn('employees', 'user_id')) {
                $emp = Employee::where('user_id', $user->id)->first();
                if ($emp) {
                    return $emp;
                }
            }

            if (isset($user->employee_id) && (int) $user->employee_id > 0) {
                return Employee::find((int) $user->employee_id);
            }
        }

        return null;
    }

    private function resolveAlertSchema(): void
    {
        if ($this->recipientColResolved) {
            return;
        }

        $this->recipientColResolved = true;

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

    private function recipientColumn(): ?string
    {
        $this->resolveAlertSchema();
        return $this->cachedRecipientCol;
    }

    private function recipientId(?Employee $emp): int|string|null
    {
        $col = $this->recipientColumn();
        if (! $col) {
            return null;
        }

        if ($col === 'user_id') {
            return auth()->id();
        }

        return $emp?->id;
    }

    private function baseQuery()
    {
        $emp = $this->currentEmployee();
        $col = $this->recipientColumn();
        $recipientId = $this->recipientId($emp);

        $query = DB::table('user_alerts');

        if ($col && $recipientId !== null) {
            $query->where($col, $recipientId);
        } elseif ($col) {
            $query->whereRaw('1 = 0');
        }

        return $query;
    }

    private function isUnread(object $row): bool
    {
        $this->resolveAlertSchema();

        if ($this->hasReadAtCol) {
            return empty($row->read_at);
        }

        if ($this->hasIsReadCol) {
            return (int) ($row->is_read ?? 0) === 0;
        }

        return true;
    }

    public function feed(Request $request): JsonResponse
    {
        if (! Schema::hasTable('user_alerts')) {
            return response()->json([
                'items' => [],
                'unread_count' => 0,
                'toasts' => [],
            ]);
        }

        $this->resolveAlertSchema();

        $includeRead = $request->boolean('include_read', true);
        $limit = min(max((int) $request->query('limit', 20), 1), 50);

        $allRows = (clone $this->baseQuery())
            ->orderByDesc('id')
            ->limit(max($limit, 30))
            ->get();

        $unreadCount = $allRows->filter(fn ($r) => $this->isUnread($r))->count();

        $rows = $includeRead
            ? $allRows->take($limit)
            : $allRows->filter(fn ($r) => $this->isUnread($r))->take($limit);

        $items = $rows->map(function ($row) {
            $readAt = $this->hasReadAtCol
                ? $row->read_at
                : (($this->hasIsReadCol && (int) ($row->is_read ?? 0) === 1)
                    ? ($row->updated_at ?? now()->toIso8601String())
                    : null);

            $createdAt = $row->created_at
                ? Carbon::parse($row->created_at)->format('Y-m-d H:i:s')
                : '';

            return [
                'id'         => (int) $row->id,
                'module'     => (string) ($row->module ?? 'SYSTEM'),
                'event_type' => (string) ($row->event_type ?? ''),
                'title'      => (string) ($row->title ?? 'Notifikasi'),
                'message'    => (string) ($row->message ?? ''),
                'severity'   => (string) ($row->severity ?? 'info'),
                'action_url' => $row->action_url ?? null,
                'read_at'    => $readAt,
                'created_at' => $createdAt,
            ];
        })->values();

        // Kirim toast hanya untuk alert unread terbaru (maks 3) agar tidak spamming
        $toasts = $items
            ->filter(fn ($item) => empty($item['read_at']))
            ->take(3)
            ->map(fn ($item) => [
                'id'       => $item['id'],
                'title'    => $item['title'],
                'message'  => $item['message'],
                'severity' => $item['severity'],
            ])
            ->values();

        $pendingQcCount = Schema::hasTable('qc_inspections')
            ? (int) QcInspection::whereIn('status', ['PENDING', 'HOLD'])->count()
            : 0;

        $pendingFgPutawayCount = 0;
        if (Schema::hasTable('qc_inspections')) {
            $putawayQuery = QcInspection::whereIn('status', ['PASSED', 'PARTIAL']);
            if (Schema::hasColumn('qc_inspections', 'qty_putaway')) {
                $putawayQuery->whereRaw('(qty_pass - COALESCE(qty_putaway, 0)) > 0');
            } else {
                $putawayQuery->where('qty_pass', '>', 0);
            }
            $pendingFgPutawayCount = (int) $putawayQuery->count();
        }

        return response()->json([
            'items'                    => $items,
            'unread_count'             => (int) $unreadCount,
            'pending_qc_count'         => $pendingQcCount,
            'pending_fg_putaway_count' => $pendingFgPutawayCount,
            'toasts'                   => $toasts,
            'checked_at'               => now()->toIso8601String(),
        ]);
    }

    public function markRead(int $alert): JsonResponse
    {
        if (! Schema::hasTable('user_alerts')) {
            return response()->json(['unread_count' => 0]);
        }

        $this->resolveAlertSchema();

        $query = (clone $this->baseQuery())->where('id', $alert);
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
            $query->update($update);
        }

        $unreadCount = (clone $this->baseQuery())
            ->get()
            ->filter(fn ($r) => $this->isUnread($r))
            ->count();

        return response()->json([
            'ok'           => true,
            'id'           => $alert,
            'unread_count' => (int) $unreadCount,
        ]);
    }

    public function markAllRead(): JsonResponse
    {
        if (! Schema::hasTable('user_alerts')) {
            return response()->json(['unread_count' => 0]);
        }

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

        $query = $this->baseQuery();
        if ($this->hasReadAtCol) {
            $query->whereNull('read_at');
        } elseif ($this->hasIsReadCol) {
            $query->where('is_read', 0);
        }

        if (! empty($update)) {
            $query->update($update);
        }

        return response()->json([
            'ok'           => true,
            'unread_count' => 0,
        ]);
    }
}