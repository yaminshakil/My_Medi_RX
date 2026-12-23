<?php

namespace Database\Seeders;

use App\Models\Menu;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * The staff permissions, the ready-made staff roles and the admin menu links
 * to the pages they open. Safe to run more than once: a role that already
 * exists keeps the permissions an administrator gave it.
 */
class AdminPanelSeeder extends Seeder
{
    use WithoutModelEvents;

    /**
     * @var array<string, array{0: string, 1: string, 2: string, 3: int}>
     */
    private const MENUS = [
        '/admin/users'                => ['Users', 'ব্যবহারকারী', 'Users', 8],
        '/admin/doctors'              => ['Doctors', 'ডাক্তার', 'Stethoscope', 5],
        '/admin/patients'             => ['Patients', 'রোগী', 'Users', 6],
        '/admin/settings/system'      => ['System Settings', 'সিস্টেম সেটিংস', 'Settings', 17],
        '/admin/pharmacies'           => ['Pharmacies', 'ফার্মেসি', 'Pill', 8],
        '/admin/hospitals'            => ['Hospitals', 'হাসপাতাল', 'Building2', 7],
        '/admin/doctor-verifications' => ['Account Approval', 'অ্যাকাউন্ট অনুমোদন', 'BadgeCheck', 5],
        '/admin/prescription-monitor' => ['Prescription Monitoring', 'প্রেসক্রিপশন পর্যবেক্ষণ', 'ShieldAlert', 6],
        '/admin/announcements'        => ['Announcements', 'ঘোষণা ও নোটিফিকেশন', 'Megaphone', 10],
        '/admin/chatbot-knowledge'    => ['Chatbot Knowledge', 'চ্যাটবটের তথ্যভান্ডার', 'Bot', 11],
        '/admin/reviews'              => ['Reviews', 'রিভিউ', 'Star', 12],
        '/admin/analytics'            => ['Analytics', 'পরিসংখ্যান', 'ChartColumn', 13],
        '/admin/platform-reports'     => ['PDF & CSV Reports', 'PDF ও CSV রিপোর্ট', 'FileDown', 14],
        '/admin/system-logs'          => ['System Logs', 'সিস্টেম লগ', 'ScrollText', 15],
        '/admin/maintenance'          => ['Maintenance Mode', 'রক্ষণাবেক্ষণ মোড', 'Wrench', 16],
    ];

    public function run(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        foreach (array_keys(config('staff.permissions')) as $name) {
            Permission::findOrCreate($name, 'web');
        }

        // Model events are off here, so the permission list must be reloaded by hand.
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $admin = Role::findOrCreate('Admin', 'web');
        $admin->givePermissionTo(array_keys(config('staff.permissions')));

        foreach (config('staff.roles') as $name => $permissions) {
            $role = Role::query()->firstOrCreate(['name' => $name, 'guard_name' => 'web']);

            if ($role->wasRecentlyCreated) {
                $role->syncPermissions($permissions);
            }
        }

        foreach (self::MENUS as $slug => [$name, $bangla, $icon, $order]) {
            // An admin's own link keeps the name, icon and place it was given. Another role's
            // link to the same page, such as "Hospital Profile", is not the admin's.
            $menu = Menu::query()->where('slug', $slug)->whereHas('roles', fn ($query) => $query->whereKey($admin->id))->orderBy('id')->first()
                ?? Menu::query()->create(['slug' => $slug, 'name' => $name, 'menu_method' => 'get', 'menu_icon' => $icon, 'order_by' => $order]);

            if ($menu->wasRecentlyCreated) {
                $menu->setTranslation('name', 'bn', $bangla);
            }

            $menu->roles()->syncWithoutDetaching([$admin->id]);
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
}
