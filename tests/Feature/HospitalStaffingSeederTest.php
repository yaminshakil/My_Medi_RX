<?php

namespace Tests\Feature;

use App\Models\Department;
use App\Models\Hospital;
use App\Models\Menu;
use App\Models\User;
use Database\Seeders\HospitalStaffingSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class HospitalStaffingSeederTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Role::findOrCreate('Admin', 'web');
    }

    public function test_after_seeding_a_hospital_can_run_its_departments_and_roster(): void
    {
        $this->seed(HospitalStaffingSeeder::class);

        $owner = User::factory()->create();
        $owner->assignRole('Hospital');
        $hospital = Hospital::factory()->ownedBy($owner)->create();

        $this->actingAs($owner)
            ->get('/admin/departments')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('can.create', true)
                ->where('can.edit', true)
                ->where('can.delete', true)
                ->where('can.assignDoctors', true)
            );

        $this->actingAs($owner)
            ->post('/admin/departments', ['hospital_id' => $hospital->id, 'name' => 'Cardiology', 'status' => true])
            ->assertRedirect(route('department.index'));
        $this->assertTrue(Department::query()->where('hospital_id', $hospital->id)->where('name', 'Cardiology')->exists());

        $this->actingAs($owner)->get('/admin/doctor-roster')->assertOk();
    }

    public function test_seeding_adds_the_sidebar_links_for_admins_and_hospitals_and_can_run_twice(): void
    {
        $this->seed(HospitalStaffingSeeder::class);
        $this->seed(HospitalStaffingSeeder::class);

        foreach (['/admin/departments', '/admin/doctor-roster'] as $slug) {
            $menus = Menu::query()->where('slug', $slug)->get();

            $this->assertCount(1, $menus);
            $this->assertEqualsCanonicalizing(['Admin', 'Hospital'], $menus->first()->roles->pluck('name')->all());
        }
    }

    public function test_seeding_gives_nothing_to_patients_or_doctors(): void
    {
        $this->seed(HospitalStaffingSeeder::class);

        foreach (['Patient', 'Doctor'] as $roleName) {
            $user = User::factory()->create();
            $user->assignRole(Role::findOrCreate($roleName, 'web'));

            $this->assertFalse($user->can('manage departments'));
            $this->actingAs($user)->get('/admin/departments')->assertForbidden();
        }
    }
}
