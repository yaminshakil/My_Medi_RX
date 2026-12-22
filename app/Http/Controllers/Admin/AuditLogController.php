<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Services\Admin\SiteMaintenance;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Errors, sign-ins, prescriptions, server tasks and everything staff changed, in one place.
 */
class AuditLogController extends Controller
{
    public const SCHEDULE_KEY = 'schedule-last-run';

    public function __invoke(Request $request, SiteMaintenance $maintenance): Response
    {
        $filters = $request->validate([
            'category' => ['nullable', Rule::in(AuditLog::CATEGORIES)],
            'level'    => ['nullable', Rule::in(['info', 'warning', 'error'])],
            'search'   => ['nullable', 'string', 'max:100'],
            'from'     => ['nullable', 'date'],
            'to'       => ['nullable', 'date'],
        ]);

        return Inertia::render('Admin/SystemLogs', [
            'logs' => AuditLog::query()
                ->when($filters['category'] ?? null, fn (Builder $query, string $category) => $query->where('category', $category))
                ->when($filters['level'] ?? null, fn (Builder $query, string $level) => $query->where('level', $level))
                ->when($filters['search'] ?? null, fn (Builder $query, string $search) => $query->where(fn (Builder $query) => $query
                    ->where('description', 'like', "%{$search}%")->orWhere('user_name', 'like', "%{$search}%")->orWhere('action', 'like', "%{$search}%")->orWhere('ip_address', $search)))
                ->when($filters['from'] ?? null, fn (Builder $query, string $from) => $query->whereDate('created_at', '>=', $from))
                ->when($filters['to'] ?? null, fn (Builder $query, string $to) => $query->whereDate('created_at', '<=', $to))
                ->latest('id')->paginate(30)->withQueryString(),
            'filters'    => $filters,
            'categories' => AuditLog::CATEGORIES,
            'server'     => fn (): array => [
                'php'           => PHP_VERSION,
                'laravel'       => app()->version(),
                'debug'         => (bool) config('app.debug'),
                'maintenance'   => $maintenance->status()['on'],
                'diskFree'      => rescue(fn () => round(disk_free_space(base_path()) / 1073741824, 1), null, false),
                'failedJobs'    => rescue(fn () => DB::table('failed_jobs')->count(), null, false),
                'waitingJobs'   => rescue(fn () => DB::table('jobs')->count(), null, false),
                'scheduleRanAt' => Cache::get(self::SCHEDULE_KEY),
                'errorsToday'   => AuditLog::query()->where('category', 'error')->where('created_at', '>=', today())->count(),
                'failedSignIns' => AuditLog::query()->where('action', 'Failed sign-in')->where('created_at', '>=', today())->count(),
            ],
        ]);
    }
}
