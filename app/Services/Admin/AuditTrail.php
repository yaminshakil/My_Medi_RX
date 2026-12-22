<?php

namespace App\Services\Admin;

use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use Throwable;

/**
 * Writes the central log. Recording never stops the work being recorded, and
 * health details, passwords and typed values are never written to it.
 */
class AuditTrail
{
    private const DESCRIPTION = 'audit.description';

    /**
     * @param  array<string, mixed>  $details
     */
    public static function record(
        string $category,
        string $action,
        string $description,
        ?User $user = null,
        ?Model $subject = null,
        array $details = [],
        string $level = 'info',
    ): void {
        rescue(fn () => AuditLog::query()->create([
            'category'     => $category,
            'level'        => $level,
            'action'       => Str::limit($action, 117),
            'description'  => Str::limit($description, 490),
            'user_id'      => $user?->id,
            'user_name'    => $user?->name,
            'subject_type' => $subject ? class_basename($subject) : null,
            'subject_id'   => $subject?->getKey(),
            'details'      => $details ?: null,
            'ip_address'   => app()->runningInConsole() && ! app()->runningUnitTests() ? null : request()->ip(),
            'user_agent'   => Str::limit((string) request()->userAgent(), 250),
        ]), report: false);
    }

    /** Says in plain words what this admin request did; used in place of the page's technical name. */
    public static function describe(string $description, ?Model $subject = null): void
    {
        request()->attributes->set(self::DESCRIPTION, [$description, $subject]);
    }

    /**
     * @return array{0: string, 1: ?Model}|null
     */
    public static function description(Request $request): ?array
    {
        return $request->attributes->get(self::DESCRIPTION);
    }

    public static function error(Throwable $error): void
    {
        $place = Str::after($error->getFile(), base_path().DIRECTORY_SEPARATOR).':'.$error->getLine();

        // One broken page can fail many times a second; one entry a minute is enough.
        if (! rescue(fn () => Cache::add('audit-error:'.md5($error::class.$place), true, 60), true, false)) {
            return;
        }

        self::record(
            'error',
            class_basename($error),
            // A database error repeats the values of the failed query, which can be a patient's.
            $error instanceof QueryException ? 'Database error '.$error->getCode() : ($error->getMessage() ?: $error::class),
            rescue(fn () => request()->user(), null, false),
            details: ['place' => $place, 'page' => request()->method().' '.Str::limit(request()->path(), 150)],
            level: 'error',
        );
    }
}
