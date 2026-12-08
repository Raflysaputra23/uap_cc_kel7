<?php

namespace App\Http\Controllers;

use App\Models\ActivityLog;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\View\View;

class ActivityLogController extends Controller
{
    public function index(Request $request): View
    {
        $userIdRaw = $this->safeQueryString($request, 'user_id');
        $userIdFilter = ctype_digit($userIdRaw) && (int) $userIdRaw > 0 && (int) $userIdRaw <= 2147483647
            ? (int) $userIdRaw
            : null;

        $activityFilter = $this->safeQueryString($request, 'activity');
        $search = $this->safeQueryString($request, 'search');
        $escapedSearch = str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $search);

        $startDate = $this->safeDate($this->safeQueryString($request, 'start_date'));
        $endDate = $this->safeDate($this->safeQueryString($request, 'end_date'));

        $logs = ActivityLog::query()
            ->with('user')
            ->when($userIdFilter !== null, fn ($query) => $query->where('user_id', $userIdFilter))
            ->when($activityFilter !== '', fn ($query) => $query->where('activity', $activityFilter))
            ->when($search !== '', function ($query) use ($escapedSearch): void {
                $query->where(function ($subQuery) use ($escapedSearch): void {
                    $subQuery->where('description', 'ilike', "%{$escapedSearch}%")
                        ->orWhere('activity', 'ilike', "%{$escapedSearch}%")
                        ->orWhere('ip_address', 'ilike', "%{$escapedSearch}%");
                });
            })
            ->when($startDate !== null, fn ($query) => $query->where('created_at', '>=', $startDate->copy()->startOfDay()))
            ->when($endDate !== null, fn ($query) => $query->where('created_at', '<=', $endDate->copy()->endOfDay()))
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->paginate(20)
            ->appends(array_filter([
                'user_id' => $userIdFilter !== null ? (string) $userIdFilter : null,
                'activity' => $activityFilter !== '' ? $activityFilter : null,
                'search' => $search !== '' ? $search : null,
                'start_date' => $startDate?->format('Y-m-d'),
                'end_date' => $endDate?->format('Y-m-d'),
            ], fn ($value): bool => $value !== null));

        $users = User::query()->orderBy('name')->get(['id', 'name', 'role']);
        $activityTypes = ActivityLog::query()
            ->select('activity')
            ->distinct()
            ->orderBy('activity')
            ->pluck('activity');

        $totalCount = ActivityLog::query()->count();
        $todayCount = ActivityLog::query()->whereBetween('created_at', [now()->startOfDay(), now()->endOfDay()])->count();

        return view('activity-logs.index', [
            'logs' => $logs,
            'users' => $users,
            'activityTypes' => $activityTypes,
            'stats' => [
                'total' => $totalCount,
                'today' => $todayCount,
            ],
            'filters' => [
                'user_id' => $userIdFilter !== null ? (string) $userIdFilter : '',
                'activity' => $activityFilter,
                'search' => $search,
                'start_date' => $startDate?->format('Y-m-d') ?? '',
                'end_date' => $endDate?->format('Y-m-d') ?? '',
            ],
        ]);
    }

    private function safeQueryString(Request $request, string $key): string
    {
        $value = $request->query($key);

        if (! is_scalar($value)) {
            return '';
        }

        return trim((string) $value);
    }

    private function safeDate(string $value): ?Carbon
    {
        if (! preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) || (int) substr($value, 0, 4) < 1) {
            return null;
        }

        try {
            $parsed = Carbon::createFromFormat('!Y-m-d', $value);

            return $parsed !== false && $parsed->format('Y-m-d') === $value ? $parsed : null;
        } catch (\Throwable) {
            return null;
        }
    }
}
