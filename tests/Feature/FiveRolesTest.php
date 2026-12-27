<?php

namespace Tests\Feature;

use App\Models\Menu;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use RuntimeException;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class FiveRolesTest extends TestCase
{
    use RefreshDatabase;

    private const ROLES = ['Admin', 'Doctor', 'Hospital', 'Patient', 'Pharmacy'];

    public function test_a_new_site_has_only_the_five_roles(): void
    {
        $this->seed(DatabaseSeeder::class);

        $this->assertEqualsCanonicalizing(self::ROLES, Role::query()->distinct()->pluck('name')->all());
        $this->assertSame(0, Menu::query()->where('slug', '/admin/hospital-team')->count());
        $this->assertFalse(Schema::hasTable('hospital_staff'));
    }

    public function test_no_page_asks_for_another_role(): void
    {
        $asked = collect(Route::getRoutes()->getRoutes())
            ->flatMap(fn ($route): array => $route->gatherMiddleware())
            ->filter(fn (mixed $middleware): bool => is_string($middleware) && preg_match('/^role(\.redirect)?:/', $middleware) === 1)
            ->flatMap(fn (string $middleware): array => preg_split('/[|,]/', substr($middleware, strpos($middleware, ':') + 1)))
            ->unique()->diff([...self::ROLES, 'api', 'web']);

        $this->assertSame([], $asked->values()->all());
        $this->assertFalse(Route::has('roles.create'));
        $this->assertFalse(Route::has('roles.store'));
        $this->assertFalse(Route::has('roles.destroy'));
    }

    public function test_the_update_removes_the_other_roles_and_their_links(): void
    {
        $doctor = Role::findOrCreate('Doctor', 'web');
        $nurse = Role::findOrCreate('Nurse', 'web');
        $nurse->givePermissionTo(Permission::findOrCreate('staff.users.view', 'web'));
        $shared = Menu::query()->create(['slug' => '/admin/opd-queue', 'name' => 'OPD Queue', 'menu_method' => 'get', 'order_by' => 1]);
        $team = Menu::query()->create(['slug' => '/admin/hospital-team', 'name' => 'Team', 'menu_method' => 'get', 'order_by' => 2]);
        $team->setTranslation('name', 'bn', 'টিম');
        $shared->roles()->sync([$doctor->id, $nurse->id]);
        $team->roles()->sync([$doctor->id]);

        $this->runUpdate();

        $this->assertSame(['Doctor'], Role::query()->pluck('name')->all());
        $this->assertModelMissing($team);
        $this->assertSame([$doctor->id], $shared->roles()->pluck('roles.id')->all());
        $this->assertSame(0, DB::table('role_has_permissions')->count());
        $this->assertSame(0, DB::table('translations')->where('translatable_id', $team->id)->count());
    }

    public function test_the_update_stops_while_someone_still_has_another_role(): void
    {
        $nurse = Role::findOrCreate('Nurse', 'web');
        User::factory()->create()->assignRole($nurse);

        try {
            $this->runUpdate();
            $this->fail('The role was removed from an account.');
        } catch (RuntimeException $exception) {
            $this->assertStringContainsString('Nurse', $exception->getMessage());
        }

        $this->assertModelExists($nurse);
    }

    private function runUpdate(): void
    {
        (require database_path('migrations/2026_12_28_023015_keep_only_the_five_roles.php'))->up();
    }
}
