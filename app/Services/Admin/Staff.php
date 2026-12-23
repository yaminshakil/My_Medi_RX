<?php

namespace App\Services\Admin;

use App\Models\Menu;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;

/**
 * Sub-admins, moderators and support agents: accounts that hold one or more of
 * the "staff." permissions without being an Admin.
 */
class Staff
{
    /**
     * The staff permissions this account holds by its roles.
     *
     * @return Collection<int, string>
     */
    public static function permissions(User $user): Collection
    {
        return $user->getAllPermissions()->pluck('name')->intersect(array_keys(config('staff.permissions')))->values();
    }

    public static function isAdmin(User $user): bool
    {
        // By role name, whatever the guard: the app and the website use the same accounts.
        return $user->roles->contains('name', 'Admin');
    }

    public static function isStaff(User $user): bool
    {
        return self::isAdmin($user) || self::permissions($user)->isNotEmpty();
    }

    public static function can(User $user, string $permission): bool
    {
        return self::isAdmin($user) || self::permissions($user)->contains($permission);
    }

    /**
     * Who should hear that something waits for them: administrators and the staff allowed to do it.
     *
     * @return EloquentCollection<int, User>
     */
    public static function whoCan(string $permission): EloquentCollection
    {
        return User::query()->whereHas('roles', fn (Builder $query) => $query
            ->where('name', 'Admin')
            ->orWhereHas('permissions', fn (Builder $query) => $query->where('name', $permission)))->get();
    }

    /** Without this account nobody could manage the site any more. */
    public static function isLastAdmin(User $user): bool
    {
        return self::isAdmin($user) && User::query()
            ->whereKeyNot($user->id)
            ->where('status', 'active')
            ->whereHas('roles', fn (Builder $query) => $query->where('name', 'Admin'))
            ->doesntExist();
    }

    /** Staff may work on ordinary accounts; an administrator's or colleague's is for administrators. */
    public static function mayManage(User $actor, User $target): bool
    {
        return self::isAdmin($actor) || ! self::isStaff($target);
    }

    /** Whether a permission opens this older, role-guarded admin page. */
    public static function mayOpen(User $user, Request $request): bool
    {
        foreach (config('staff.routes') as $route => $permission) {
            if ($request->routeIs($route)) {
                return self::permissions($user)->intersect((array) $permission)->isNotEmpty();
            }
        }

        return false;
    }

    /**
     * The side menu of someone who is not an Admin: only what they may open.
     *
     * @return Collection<int, Menu>
     */
    public static function menus(User $user): Collection
    {
        if (self::isAdmin($user)) {
            return collect();
        }

        $slugs = self::permissions($user)->map(fn (string $name): ?string => config('staff.permissions')[$name]['menu'])->filter();

        if (self::permissions($user)->contains('staff.facilities.verify')) {
            $slugs->push(config('staff.hospital_menu'));
        }

        return $slugs->isEmpty()
            ? collect()
            : Menu::query()->whereIn('slug', $slugs)->orderBy('order_by')->get()->unique('slug')->values();
    }
}
