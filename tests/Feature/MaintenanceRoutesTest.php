<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\TestWith;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class MaintenanceRoutesTest extends TestCase
{
    use RefreshDatabase;

    #[TestWith(['/install'])]
    #[TestWith(['/migrate'])]
    #[TestWith(['/clear'])]
    public function test_guest_is_redirected_to_login(string $path): void
    {
        $this->get($path)->assertRedirect('/login');
    }

    #[TestWith(['/install'])]
    #[TestWith(['/migrate'])]
    #[TestWith(['/clear'])]
    public function test_returns_403_for_a_signed_in_non_admin(string $path): void
    {
        $this->actingAs($this->userWithRole('Patient'))
            ->get($path)
            ->assertForbidden();
    }

    public function test_install_returns_403_for_an_admin_outside_local_and_keeps_the_data(): void
    {
        $admin = $this->userWithRole('Admin');

        $this->actingAs($admin)
            ->get('/install')
            ->assertForbidden();

        $this->assertDatabaseHas('users', ['id' => $admin->id]);
    }

    private function userWithRole(string $roleName): User
    {
        $user = User::factory()->create(['first_name' => $roleName, 'last_name' => 'User']);
        $user->roles()->attach(Role::firstOrCreate(['name' => $roleName, 'guard_name' => 'web']));

        return $user;
    }
}
