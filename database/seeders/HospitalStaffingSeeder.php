<?php

namespace Database\Seeders;

use App\Models\Menu;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * Lets hospital accounts run their own departments and doctor rosters:
 * creates the permissions those pages check, gives them to the Hospital
 * role, and adds the two sidebar links. Admins pass every permission check,
 * so they need no grant. Safe to run more than once.
 */
class HospitalStaffingSeeder extends Seeder
{
    /**
     * @var list<string>
     */
    public const HOSPITAL_PERMISSIONS = [
        'manage departments',
        'create departments',
        'edit departments',
        'delete departments',
        'assign department doctors',
        'view doctor availability',
        'manage doctor shifts',
        'manage doctor availability',
        'manage doctor rosters',
        'request doctor leave',
        'approve doctor leaves',
    ];

    /**
     * @var array<string, array{name: string, icon: string, order: int}>
     */
    private const MENUS = [
        '/admin/departments'   => ['name' => 'Departments', 'icon' => 'Building2', 'order' => 11],
        '/admin/doctor-roster' => ['name' => 'Doctor Roster', 'icon' => 'CalendarClock', 'order' => 12],
    ];

    public function run(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        // Grant the models themselves: looking them up by name would use the
        // permission cache, which does not yet know about newly created ones.
        $permissions = collect(self::HOSPITAL_PERMISSIONS)
            ->map(fn (string $name): Permission => Permission::findOrCreate($name, 'web'));

        Role::findOrCreate('Hospital', 'web')->givePermissionTo($permissions);

        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $roleIds = DB::table('roles')
            ->where('guard_name', 'web')
            ->whereIn('name', ['Admin', 'Hospital'])
            ->pluck('id');

        foreach (self::MENUS as $slug => $menu) {
            Menu::query()->updateOrCreate(
                ['slug' => $slug],
                [
                    'parent_id'   => null,
                    'name'        => $menu['name'],
                    'menu_method' => 'get',
                    'menu_icon'   => $menu['icon'],
                    'order_by'    => $menu['order'],
                ],
            )->roles()->syncWithoutDetaching($roleIds->all());
        }
    }
}
