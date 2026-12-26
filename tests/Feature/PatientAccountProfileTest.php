<?php

namespace Tests\Feature;

use App\Interfaces\Auth\UserRepositoryInterface;
use App\Interfaces\Patients\PatientRepositoryInterface;
use App\Models\Patient;
use App\Models\User;
use App\Services\Patients\PatientActivationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class PatientAccountProfileTest extends TestCase
{
    use RefreshDatabase;

    private const PASSWORD = 'Zq7!mnbvPl';

    protected function setUp(): void
    {
        parent::setUp();
        Http::fake();

        foreach (['Admin', 'Doctor', 'Patient'] as $role) {
            Role::findOrCreate($role, 'web');
        }
    }

    /** @return array<string, string> */
    private function form(string $type = 'Patient'): array
    {
        return [
            'first_name'        => 'Rahima', 'last_name' => 'Begum', 'email' => 'rahima@example.com', 'mobile' => '01712345678',
            'password'          => self::PASSWORD, 'password_confirmation' => self::PASSWORD,
            'registration_type' => $type, 'bmdc_number' => 'A-54246',
        ];
    }

    private function account(): User
    {
        $this->postJson('/api/v1/auth/register', $this->form())->assertOk();

        return User::query()->where('email', 'rahima@example.com')->sole();
    }

    public function test_a_patient_who_registers_in_the_app_can_open_every_patient_page(): void
    {
        $user = $this->account();
        $patient = $user->patient;
        $this->assertSame(['Rahima Begum', '01712345678', 'rahima@example.com'], [$patient->name, $patient->phone, $patient->email]);
        $this->assertNull($patient->age);

        $this->actingAs($user, 'api');
        foreach (['dashboard/overview', 'medications/dashboard', 'medications?page=1', 'prescriptions?page=1', 'vaccinations', 'vaccination-schedules', 'immunizations', 'medication-logs', 'medications/refills', 'backups', 'family'] as $path) {
            $this->getJson("/api/v1/patient/{$path}")->assertOk();
        }
    }

    public function test_a_patient_who_registers_on_the_website_gets_a_record_and_a_doctor_does_not(): void
    {
        $this->post('/register', $this->form())->assertSessionHasNoErrors();
        $this->assertSame(1, User::query()->sole()->patient()->count());
        $this->get(route('patients.profile.create'))->assertOk();

        $this->post('/logout');
        $this->post('/register', ['email' => 'doctor@example.com'] + $this->form('Doctor'))->assertSessionHasNoErrors();
        $this->assertDatabaseCount('patients', 1);
    }

    public function test_an_account_an_administrator_makes_gets_a_record_and_a_deleted_one_stays_deleted(): void
    {
        $data = ['name' => 'Karim Khan', 'email' => 'karim@example.com', 'password' => self::PASSWORD, 'roles' => ['Patient']];
        $user = app(UserRepositoryInterface::class)->create($data);
        $user->patient->delete();

        app(UserRepositoryInterface::class)->update($data, $user);

        $this->assertFalse($user->patient()->exists());
    }

    public function test_the_patient_fills_in_the_record_made_with_the_account(): void
    {
        $user = $this->account();

        $this->actingAs($user, 'api')->postJson('/api/v1/patients', ['name' => 'Rahima B', 'age' => 41, 'gender' => 'female', 'phone' => '01712345678'])
            ->assertOk()->assertJsonPath('data.name', 'Rahima B');

        $this->assertDatabaseCount('patients', 1);
        $this->assertSame(41, $user->patient()->first()->age->y);
        $this->postJson('/api/v1/patients', ['name' => 'Someone', 'age' => 20, 'phone' => '01712345678'])->assertUnprocessable();
        $this->assertSame('Rahima B', $user->patient()->first()->name);
    }

    public function test_the_private_link_of_a_doctor_replaces_only_an_empty_record(): void
    {
        $user = $this->account();
        $empty = $user->patient;
        $fromDoctor = Patient::factory()->create(['user_id' => null]);
        $link = app(PatientActivationService::class)->link($fromDoctor);

        $this->actingAs($user)->post($link)->assertRedirect(route('dashboard'));
        $this->assertSame($fromDoctor->id, $user->patient()->sole()->id);
        $this->assertSoftDeleted($empty);

        $other = Patient::factory()->create(['user_id' => null]);
        $this->actingAs($user->fresh())->post(app(PatientActivationService::class)->link($other))->assertForbidden();
        $this->assertNull($other->fresh()->user_id);
    }

    public function test_a_record_in_use_is_not_untouched(): void
    {
        $patient = $this->account()->patient;
        $this->assertTrue($patient->isUntouched());

        $patient->medicalHistory()->create(['category' => 'allergy', 'title' => 'Penicillin']);

        $this->assertFalse($patient->isUntouched());
    }

    public function test_every_table_about_patients_is_checked_before_a_record_is_replaced(): void
    {
        $tables = collect(Schema::getTableListing(schemaQualified: false))
            ->filter(fn (string $table): bool => collect(Schema::getForeignKeys($table))->contains('foreign_table', 'patients'))
            ->sort()->values()->all();

        $this->assertSame($tables, collect(Patient::RECORD_TABLES)->sort()->values()->all());
    }

    public function test_staff_adding_someone_with_an_account_fill_in_the_empty_record(): void
    {
        $admin = User::factory()->create()->assignRole('Admin');
        $user = $this->account();
        $this->actingAs($admin, 'web');
        $add = fn (string $name): Patient => app(PatientRepositoryInterface::class)->create(['name' => $name, 'age' => 30, 'phone' => '01712345678', 'email' => null]);

        $this->assertSame($user->patient->id, $add('Rahima Begum')->id);
        $this->assertNull($add('Karim')->user_id);
    }

    public function test_older_accounts_get_the_record_they_missed(): void
    {
        $missing = User::factory()->count(2)->create()->each->assignRole('Patient');
        $has = Patient::factory()->create(['user_id' => User::factory()->create()->assignRole('Patient')->id]);
        $deleted = Patient::factory()->create(['user_id' => User::factory()->create()->assignRole('Patient')->id]);
        $deleted->delete();
        $doctor = User::factory()->create()->assignRole('Doctor');
        $migration = require collect(glob(database_path('migrations/*_add_missing_patient_profiles.php')))->sole();

        $migration->up();
        $migration->up();

        foreach ($missing as $user) {
            $this->assertSame($user->name, $user->patient()->sole()->name);
            $this->assertNotEmpty($user->patient->patient_number);
        }
        $this->assertSame($has->id, $has->user->patient()->sole()->id);
        $this->assertFalse($deleted->user->patient()->exists());
        $this->assertFalse($doctor->patient()->exists());
        $this->assertDatabaseCount('patients', 4);
    }
}
