<?php

namespace Tests\Feature;

use App\Models\Doctor;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class DoctorManagementAccessTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_doctor_cannot_create_change_or_switch_off_another_doctor(): void
    {
        $other = $this->doctor();
        $email = $other->user->email;
        $this->actingAs($this->doctor()->user);

        $this->get(route('doctors.create'))->assertRedirect(route('dashboard'));
        $this->post(route('doctors.store'), [])->assertRedirect(route('dashboard'));
        $this->get(route('doctors.edit', $other))->assertRedirect(route('dashboard'));
        $this->post(route('doctors.update', $other), ['email' => 'taken@example.com', 'password' => 'NewPassword#2026'])
            ->assertRedirect(route('dashboard'));
        $this->post(route('doctors.toggleActive', $other))->assertRedirect(route('dashboard'));
        $this->post(route('doctors.toggleFeatured', $other))->assertRedirect(route('dashboard'));

        $this->assertDatabaseHas('users', ['id' => $other->user_id, 'email' => $email, 'status' => 'active']);
        $this->assertDatabaseHas('doctors', ['id' => $other->id, 'active' => true, 'featured' => false]);
    }

    public function test_a_doctor_can_delete_only_their_own_profile(): void
    {
        $doctor = $this->doctor();
        $other = $this->doctor();
        $this->actingAs($doctor->user);

        $this->delete(route('doctors.destroy', $other))->assertForbidden();
        $this->assertDatabaseHas('users', ['id' => $other->user_id]);

        $this->delete(route('doctors.destroy', $doctor))->assertRedirect();
        $this->assertNull(Doctor::find($doctor->id));
    }

    public function test_a_doctor_cannot_delete_another_doctor_through_the_api(): void
    {
        $other = $this->doctor();

        $this->actingAs($this->doctor()->user, 'api')
            ->deleteJson("/api/v1/doctors/{$other->user_id}")
            ->assertForbidden();

        $this->assertNotNull(Doctor::find($other->id));
    }

    public function test_only_an_admin_can_open_the_doctor_list(): void
    {
        $other = $this->doctor();

        $this->actingAs($this->doctor()->user);
        $this->get(route('doctors.index'))->assertRedirect(route('dashboard'));
        $this->get(route('doctors.show', $other))->assertRedirect(route('dashboard'));

        $this->actingAs($this->userWithRole('Admin'));
        $this->get(route('doctors.index'))->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page->where('canManage', true));
        $this->get(route('doctors.show', $other))->assertOk();
    }

    public function test_an_admin_can_switch_a_doctor_off_and_on_again(): void
    {
        $doctor = $this->doctor();
        $this->actingAs($this->userWithRole('Admin'));

        $this->post(route('doctors.toggleActive', $doctor))->assertSessionHas('success');
        $this->assertDatabaseHas('users', ['id' => $doctor->user_id, 'status' => 'inactive']);
        $this->assertDatabaseHas('doctors', ['id' => $doctor->id, 'active' => false]);

        $this->post(route('doctors.toggleActive', $doctor))->assertSessionHas('success');
        $this->assertDatabaseHas('users', ['id' => $doctor->user_id, 'status' => 'active']);
        $this->assertDatabaseHas('doctors', ['id' => $doctor->id, 'active' => true]);
    }

    public function test_only_an_admin_can_manage_menus(): void
    {
        $this->actingAs($this->doctor()->user)->get(route('menus.index'))->assertRedirect(route('dashboard'));
        $this->actingAs($this->userWithRole('Admin'))->get(route('menus.index'))->assertOk();
    }

    private function doctor(): Doctor
    {
        return Doctor::query()->create([
            'user_id'  => $this->userWithRole('Doctor')->id,
            'active'   => true,
            'featured' => false,
        ])->load('user');
    }

    private function userWithRole(string $role): User
    {
        Role::firstOrCreate(['name' => $role, 'guard_name' => 'web']);
        $user = User::factory()->create()->refresh();
        $user->assignRole($role);

        return $user;
    }
}
