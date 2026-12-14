<?php

namespace Tests\Feature\Api\V1;

use App\Models\Manufacturer;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class MedicineCatalogAccessTest extends TestCase
{
    use RefreshDatabase;

    /**
     * @return array<string, array{string}>
     */
    public static function rolesThatMayNotChangeTheCatalog(): array
    {
        return [
            'patient'  => ['Patient'],
            'pharmacy' => ['Pharmacy'],
            'hospital' => ['Hospital'],
        ];
    }

    #[DataProvider('rolesThatMayNotChangeTheCatalog')]
    public function test_returns_403_and_keeps_the_manufacturer_when_a_non_catalog_role_deletes_it(string $role): void
    {
        $manufacturer = $this->manufacturer();

        $this->actingAs($this->userWithRole($role), 'api')
            ->deleteJson("/api/v1/manufacturers/{$manufacturer->id}")
            ->assertForbidden();

        $this->assertDatabaseHas('manufacturers', ['id' => $manufacturer->id]);
    }

    public function test_returns_403_when_a_patient_creates_a_medicine(): void
    {
        $this->actingAs($this->userWithRole('Patient'), 'api')
            ->postJson('/api/v1/medicines', [])
            ->assertForbidden();
    }

    public function test_doctor_deletes_a_manufacturer(): void
    {
        $manufacturer = $this->manufacturer();

        $this->actingAs($this->userWithRole('Doctor'), 'api')
            ->deleteJson("/api/v1/manufacturers/{$manufacturer->id}")
            ->assertOk();

        $this->assertDatabaseMissing('manufacturers', ['id' => $manufacturer->id]);
    }

    public function test_patient_can_still_read_the_manufacturer_list(): void
    {
        $this->actingAs($this->userWithRole('Patient'), 'api')
            ->getJson('/api/v1/manufacturers')
            ->assertOk();
    }

    private function manufacturer(): Manufacturer
    {
        return Manufacturer::create([
            'company_name' => 'Square Pharmaceuticals',
            'doctor_id'    => $this->userWithRole('Admin')->id,
        ]);
    }

    private function userWithRole(string $roleName): User
    {
        $user = User::factory()->create(['first_name' => $roleName, 'last_name' => 'User']);
        $user->roles()->attach(Role::firstOrCreate(['name' => $roleName, 'guard_name' => 'api']));

        return $user;
    }
}
