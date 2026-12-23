<?php

namespace Tests\Feature\Admin\Panel;

use App\Models\Hospital;
use App\Models\Pharmacy;
use Inertia\Testing\AssertableInertia;
use PHPUnit\Framework\Attributes\DataProvider;
use Spatie\Permission\Models\Role;

class StaffAccessTest extends AdminPanelTestCase
{
    /**
     * @return array<string, array{0: string, 1: string}>
     */
    public static function pages(): array
    {
        return [
            'users'         => ['staff.users.view', '/admin/users'],
            'doctors'       => ['staff.doctors.verify', '/admin/doctor-verifications'],
            'pharmacies'    => ['staff.facilities.verify', '/admin/pharmacies'],
            'hospitals'     => ['staff.facilities.verify', '/admin/hospitals'],
            'prescriptions' => ['staff.prescriptions.monitor', '/admin/prescription-monitor'],
            'announcements' => ['staff.announcements.manage', '/admin/announcements'],
            'chatbot'       => ['staff.knowledge.manage', '/admin/chatbot-knowledge'],
            'reviews'       => ['staff.reviews.manage', '/admin/reviews'],
            'analytics'     => ['staff.analytics.view', '/admin/analytics'],
            'reports'       => ['staff.reports.export', '/admin/platform-reports'],
            'logs'          => ['staff.logs.view', '/admin/system-logs'],
            'directory'     => ['staff.doctors.view', '/admin/doctors'],
            'patients'      => ['staff.patients.view', '/admin/patients'],
            'settings'      => ['staff.settings.manage', '/admin/settings/system'],
            'maintenance'   => ['staff.maintenance.manage', '/admin/maintenance'],
        ];
    }

    #[DataProvider('pages')]
    public function test_a_permission_opens_its_page_and_only_that(string $permission, string $page): void
    {
        $this->actingAs($this->staff([$permission]))->get($page)->assertOk()
            ->assertInertia(fn (AssertableInertia $inertia) => $inertia->where('menus', fn ($menus): bool => collect($menus)->pluck('href')->contains($page)));

        $others = collect(self::pages())->filter(fn (array $other): bool => $other[0] !== $permission);

        foreach ($others as [, $other]) {
            $this->assertNotSame(200, $this->get($other)->getStatusCode(), $other);
        }

        $this->actingAs($this->admin)->get($page)->assertOk();
    }

    #[DataProvider('pages')]
    public function test_ordinary_accounts_cannot_open_staff_pages(string $permission, string $page): void
    {
        $this->assertNotSame(200, $this->actingAs($this->person('Patient'))->get($page)->getStatusCode());

        // Doctors have a patient list of their own at the same address.
        if ($permission !== 'staff.patients.view') {
            $this->assertNotSame(200, $this->actingAs($this->doctor())->get($page)->getStatusCode());
        }
    }

    public function test_staff_cannot_give_themselves_more(): void
    {
        $staff = $this->staff(array_diff(array_keys(config('staff.permissions')), ['staff.users.manage']));
        $this->actingAs($staff);
        $target = $this->person('Patient');

        $this->put(route('users.update', $this->admin->uuid), ['name' => 'X', 'email' => 'x@example.com', 'roles' => ['Admin']]);
        $this->delete(route('users.destroy', $target->id));
        $this->post(route('roles.store'), ['name' => 'Boss', 'permissions' => ['users.menu']]);
        $this->get(route('settings.system.systemconfig.index'))->assertForbidden();
        $this->patch(route('admin.users.status', $this->admin->id), ['status' => 'suspended', 'reason' => 'x'])->assertForbidden();

        $this->assertNotSame('x@example.com', $this->admin->fresh()->email);
        $this->assertModelExists($target);
        $this->assertFalse(Role::query()->where('name', 'Boss')->exists());
        $this->assertSame('active', $this->admin->fresh()->status);
        $this->assertFalse($staff->fresh()->hasRole('Admin'));
    }

    public function test_staff_can_approve_a_pharmacy_and_a_hospital_but_not_delete_them(): void
    {
        $this->actingAs($this->staff(['staff.facilities.verify']));
        $pharmacy = Pharmacy::factory()->create();
        $hospital = Hospital::factory()->create(['verification_status' => 'pending']);

        $this->get(route('admin.pharmacies.show', $pharmacy))->assertOk();
        $this->get(route('hospital.verification', $hospital->uuid))->assertOk()->assertInertia(fn (AssertableInertia $page) => $page->where('canReview', true));
        $this->post(route('hospital.verification.reject', $hospital->uuid), ['verification_note' => 'Licence is not readable'])->assertSessionHasNoErrors();
        $this->assertSame('rejected', $hospital->fresh()->verification_status);

        $this->delete(route('admin.pharmacies.destroy', $pharmacy));
        $this->delete(route('hospital.delete', $hospital->id));
        $this->assertModelExists($pharmacy);
        $this->assertModelExists($hospital);
    }

    public function test_staff_land_on_a_page_with_their_tasks(): void
    {
        $this->actingAs($this->staff(['staff.logs.view', 'staff.users.suspend']))->get(route('dashboard'))->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page->component('Dashboard/StaffDashboard')->has('tasks', 1)->where('tasks.0.href', '/admin/system-logs'));
    }

    public function test_the_admin_creates_a_role_with_chosen_permissions(): void
    {
        $this->actingAs($this->admin)->post(route('roles.store'), ['name' => 'Night Support', 'permissions' => ['staff.users.view']])->assertSessionHasNoErrors();
        $this->assertTrue(Role::findByName('Night Support', 'web')->hasPermissionTo('staff.users.view'));

        $this->post(route('roles.store'), ['name' => 'Night Support', 'permissions' => ['staff.users.view']])->assertSessionHasErrors('name');
        $this->post(route('roles.store'), ['name' => 'Other', 'permissions' => ['no.such.thing']])->assertSessionHasErrors('permissions.0');
    }

    public function test_roles_the_site_needs_stay(): void
    {
        $this->actingAs($this->admin);
        $doctorRole = Role::findByName('Doctor', 'web');
        $used = Role::findByName('Moderator', 'web');
        $this->person('Moderator');

        $this->delete(route('roles.destroy', $doctorRole->id));
        $this->delete(route('roles.destroy', $used->id));
        $this->put(route('roles.update', $doctorRole->id), ['name' => 'Physician', 'permissions' => ['staff.users.view']])->assertSessionHasErrors('name');

        $this->assertModelExists($doctorRole);
        $this->assertModelExists($used);
        $this->delete(route('roles.destroy', Role::findByName('Support Agent', 'web')->id));
        $this->assertFalse(Role::query()->where('name', 'Support Agent')->exists());
    }

    public function test_an_administrator_can_open_the_page_for_a_new_user(): void
    {
        $this->actingAs($this->person('Admin'))->get(route('users.create'))->assertOk();
        $this->actingAs($this->staff(['staff.users.view']))->get(route('users.create'))->assertRedirect(route('dashboard'));
    }
}
