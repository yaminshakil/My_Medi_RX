<?php

namespace Tests\Feature;

use App\Models\Appointment;
use App\Models\Patient;
use App\Models\Prescription;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia;
use PHPUnit\Framework\Attributes\DataProvider;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class PatientRecordVisibilityTest extends TestCase
{
    use RefreshDatabase;

    /**
     * @return array<string, array{string, string}>
     */
    public static function recordLists(): array
    {
        return [
            'all appointments'     => ['appointments.index', 'appointments'],
            'pending appointments' => ['appointments.new', 'appointments'],
            'today appointments'   => ['appointments.today', 'appointments'],
            'prescriptions'        => ['prescriptions.index', 'prescriptions'],
        ];
    }

    #[DataProvider('recordLists')]
    public function test_a_patient_without_a_profile_sees_an_empty_list(string $route, string $prop): void
    {
        $this->createRecordsFor(Patient::factory()->create());

        $this->actingAs($this->patientUser())
            ->get(route($route))
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page->has("{$prop}.data", 0));
    }

    #[DataProvider('recordLists')]
    public function test_a_patient_with_a_profile_sees_only_their_own_records(string $route, string $prop): void
    {
        $user = $this->patientUser();
        $patient = Patient::factory()->create(['user_id' => $user->id]);
        $this->createRecordsFor($patient);
        $this->createRecordsFor(Patient::factory()->create());

        $this->actingAs($user)
            ->get(route($route))
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->has("{$prop}.data", 1)
                ->where("{$prop}.data.0.patient.id", $patient->id));
    }

    private function patientUser(): User
    {
        $user = User::factory()->create();
        $user->assignRole(Role::firstOrCreate(['name' => 'Patient', 'guard_name' => 'web']));

        return $user;
    }

    private function createRecordsFor(Patient $patient): void
    {
        Appointment::factory()->create([
            'patient_id'       => $patient->id,
            'appointment_date' => today(),
            'appointment_time' => null,
            'status'           => 'pending',
        ]);
        Prescription::factory()->create(['patient_id' => $patient->id]);
    }
}
