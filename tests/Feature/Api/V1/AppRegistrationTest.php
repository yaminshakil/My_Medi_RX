<?php

namespace Tests\Feature\Api\V1;

use App\Models\Menu;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia;
use PHPUnit\Framework\Attributes\TestWith;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class AppRegistrationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        Notification::fake();

        foreach (['Admin', 'Doctor', 'Patient', 'Pharmacy', 'Hospital'] as $name) {
            foreach (['web', 'api'] as $guard) {
                Role::firstOrCreate(['name' => $name, 'guard_name' => $guard]);
            }
        }
    }

    #[TestWith(['Patient'])]
    #[TestWith(['Doctor'])]
    #[TestWith(['Pharmacy'])]
    #[TestWith(['Hospital'])]
    public function test_an_app_account_gets_the_website_role(string $type): void
    {
        $this->register($type)->assertOk()->assertJsonStructure(['data' => ['tokens' => ['accessToken']]]);

        $roles = User::query()->where('email', 'new@example.com')->firstOrFail()->roles;
        $this->assertSame([[$type, 'web']], $roles->map(fn (Role $role): array => [$role->name, $role->guard_name])->all());
    }

    public function test_registration_works_without_the_api_roles(): void
    {
        Role::query()->where('guard_name', 'api')->delete();

        $this->register('Patient')->assertOk();
    }

    public function test_an_app_account_sees_its_menu_on_the_website(): void
    {
        $menu = Menu::query()->create(['name' => 'My Medicines', 'slug' => '/patient/medicines', 'order_by' => 1]);
        $menu->roles()->attach(Role::findByName('Patient', 'web'));
        $this->register('Patient')->assertOk();
        $user = User::query()->where('email', 'new@example.com')->firstOrFail();
        $user->markEmailAsVerified();

        $this->actingAs($user, 'web')->get('/admin/settings/profile')
            ->assertInertia(fn (AssertableInertia $page) => $page->has('menus', 1)->etc());
    }

    public function test_accounts_already_made_in_the_app_are_moved_to_the_website_role(): void
    {
        $appUser = User::factory()->create();
        $appUser->roles()->attach(Role::findByName('Patient', 'api'));
        $webUser = User::factory()->create();
        $webUser->roles()->attach(Role::findByName('Doctor', 'web'));

        $migration = require database_path('migrations/2026_12_22_000007_give_app_accounts_their_website_role.php');
        $migration->up();
        $migration->up();

        $this->assertSame(['Patient/web'], $appUser->fresh()->roles->map(fn (Role $role): string => "$role->name/$role->guard_name")->all());
        $this->assertSame(['Doctor/web'], $webUser->fresh()->roles->map(fn (Role $role): string => "$role->name/$role->guard_name")->all());
    }

    private function register(string $type): TestResponse
    {
        return $this->postJson('/api/v1/auth/register', [
            'first_name'        => 'Rahima', 'last_name' => 'Begum', 'email' => 'new@example.com', 'mobile' => '01712345678',
            'password'          => 'Correct-Horse-1', 'password_confirmation' => 'Correct-Horse-1',
            'registration_type' => $type, 'bmdc_number' => 'A-54321',
        ]);
    }
}
