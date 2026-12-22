<?php

namespace Tests\Feature\Admin\Panel;

use App\Models\Doctor;
use App\Models\User;
use Database\Seeders\AdminPanelSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

abstract class AdminPanelTestCase extends TestCase
{
    use RefreshDatabase;

    protected User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        Storage::fake('local');

        foreach (['Doctor', 'Patient', 'Hospital', 'Pharmacy'] as $role) {
            Role::findOrCreate($role, 'web');
        }

        $this->seed(AdminPanelSeeder::class);
        $this->admin = $this->person('Admin');
    }

    /**
     * @param  array<string, mixed>  $details
     */
    protected function person(string $role, array $details = []): User
    {
        $user = User::factory()->create(['status' => 'active', ...$details]);
        $user->assignRole(Role::findByName($role, 'web'));

        return $user;
    }

    /**
     * @param  list<string>  $permissions
     */
    protected function staff(array $permissions): User
    {
        $role = Role::create(['name' => 'Helper '.count(Role::all()), 'guard_name' => 'web']);
        $role->givePermissionTo($permissions);

        return $this->person($role->name);
    }

    protected function doctor(string $status = 'approved', string $number = 'A-10001'): User
    {
        $user = $this->person('Doctor');
        Doctor::query()->create(['user_id' => $user->id, 'registration_no' => $number])->forceFill(['verification_status' => $status])->save();

        return $user->refresh();
    }
}
