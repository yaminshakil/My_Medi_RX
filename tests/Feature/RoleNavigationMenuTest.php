<?php

namespace Tests\Feature;

use App\Models\Doctor;
use App\Models\Hospital;
use App\Models\Menu;
use App\Models\Patient;
use App\Models\Pharmacy;
use App\Models\User;
use Database\Seeders\RoleNavigationMenuSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class RoleNavigationMenuTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        // The dashboards group by month with functions SQLite does not have.
        if (DB::connection()->getDriverName() === 'sqlite') {
            DB::connection()->getPdo()->sqliteCreateFunction('MONTHNAME', fn (string $date): string => date('F', strtotime($date)));
            DB::connection()->getPdo()->sqliteCreateFunction('YEAR', fn (string $date): int => (int) date('Y', strtotime($date)));
        }

        foreach (['Admin', 'Doctor', 'Patient', 'Pharmacy', 'Hospital'] as $role) {
            Role::firstOrCreate(['name' => $role, 'guard_name' => 'web']);
        }

        // The menu as it is on the live site before the seeder runs.
        $doctors = $this->menu('Doctors', '', ['Admin', 'Doctor']);
        $this->menu('Doctors', '/admin/doctors', ['Admin', 'Doctor'], $doctors);
        $this->menu('MedicalSpecialties', '/admin/medical-specialties', ['Admin', 'Doctor'], $doctors);
        $patients = $this->menu('Patients', '', ['Admin', 'Doctor', 'Patient']);
        $this->menu('Patients', '/admin/patients', ['Admin', 'Doctor', 'Patient'], $patients);
        $this->menu('Dashboard', '/admin/dashboard', ['Admin']);

        $this->seed(RoleNavigationMenuSeeder::class);
    }

    /**
     * @return array<string, array{string, list<string>}>
     */
    public static function menus(): array
    {
        return [
            'doctor'   => ['Doctor', ['/admin/dashboard', '/admin/appointments', '/admin/prescriptions', '/admin/patients', '/admin/chambers', '/admin/medical-specialties', '/admin/doctor/profile', '/doctor/reports', '/doctor/attendance', '/admin/settings/devices']],
            'patient'  => ['Patient', ['/admin/dashboard', '/admin/appointments', '/admin/prescriptions', '/patient/medicines', '/patient/vaccinations', '/patient/blood-bank', '/patient/assistant', '/admin/pediatric-dose', '/patient/nearby', '/patient/records', '/patient/security', '/patient/family', '/admin/pateint/profile']],
            'pharmacy' => ['Pharmacy', ['/admin/dashboard', '/pharmacy/prescriptions', '/admin/inventory', '/pharmacy/stock-history', '/pharmacy/suppliers', '/pharmacy/profile']],
            'hospital' => ['Hospital', ['/admin/dashboard', '/admin/doctor-attendance', '/admin/hospitals', '/admin/hospital-appointments', '/admin/hospital-doctors', '/admin/hospital-prescriptions', '/admin/hospital-team', '/blood-bank']],
            'admin'    => ['Admin', ['/admin/dashboard', '/admin/doctors', '/admin/medical-specialties', '/admin/patients', '/vaccination-schedules', '/admin/doctor-attendance', '/admin/hospital-appointments', '/admin/hospital-doctors', '/admin/hospital-prescriptions', '/admin/hospital-team', '/blood-bank']],
        ];
    }

    /**
     * @param  list<string>  $expected
     */
    #[DataProvider('menus')]
    public function test_each_role_sees_its_own_links_and_every_one_opens(string $role, array $expected): void
    {
        $user = $this->userWithRole($role);

        if ($role === 'Hospital') {
            Hospital::factory()->ownedBy($user)->create();
        }

        $links = $this->linksFor($user);

        $this->assertEqualsCanonicalizing($expected, $links);

        foreach ($links as $link) {
            $this->assertSame(200, $this->actingAs($user)->get($link)->status(), "{$link} does not open for {$role}.");
        }
    }

    public function test_running_it_again_adds_nothing_and_keeps_an_admins_changes(): void
    {
        $count = Menu::query()->count();
        Menu::query()->where('slug', '/admin/chambers')->update(['name' => 'My Chambers']);

        $this->seed(RoleNavigationMenuSeeder::class);

        $this->assertSame($count, Menu::query()->count());
        $this->assertDatabaseHas('menus', ['slug' => '/admin/chambers', 'name' => 'My Chambers']);
    }

    /**
     * @return list<string>
     */
    private function linksFor(User $user): array
    {
        $menus = $this->actingAs($user)->get('/admin/settings/profile')->assertOk()->viewData('page')['props']['menus'];

        return collect($menus)
            ->flatMap(fn (array $menu) => $menu['href'] ? [$menu['href']] : collect($menu['submenu'])->pluck('href'))
            ->all();
    }

    private function userWithRole(string $role): User
    {
        $user = User::factory()->create()->refresh();
        $user->assignRole($role);

        match ($role) {
            'Doctor'   => Doctor::query()->create(['user_id' => $user->id, 'active' => true]),
            'Patient'  => Patient::factory()->create(['user_id' => $user->id]),
            'Pharmacy' => Pharmacy::query()->create(['user_id' => $user->id, 'name' => 'Test Pharmacy', 'slug' => 'test-pharmacy', 'phone' => '01700000000', 'status' => 'approved']),
            default    => null,
        };

        return $user;
    }

    /**
     * @param  list<string>  $roles
     */
    private function menu(string $name, string $slug, array $roles, ?Menu $parent = null): Menu
    {
        $menu = Menu::query()->create([
            'name'        => $name,
            'slug'        => $slug,
            'menu_method' => 'get',
            'menu_icon'   => 'Circle',
            'order_by'    => 5,
            'parent_id'   => $parent?->id,
        ]);
        $menu->roles()->sync(Role::query()->whereIn('name', $roles)->pluck('id'));

        return $menu;
    }
}
