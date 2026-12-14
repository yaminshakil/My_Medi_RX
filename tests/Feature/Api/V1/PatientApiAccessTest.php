<?php

namespace Tests\Feature\Api\V1;

use App\Models\Patient;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class PatientApiAccessTest extends TestCase
{
    use RefreshDatabase;

    public function test_returns_403_when_a_patient_lists_all_patients(): void
    {
        $this->actingAs($this->userWithRole('Patient'), 'api')
            ->getJson('/api/v1/patients')
            ->assertForbidden();
    }

    public function test_returns_403_and_keeps_the_record_when_a_patient_deletes_a_patient(): void
    {
        $otherPatient = $this->patientRecord('P-0002');

        $this->actingAs($this->userWithRole('Patient'), 'api')
            ->deleteJson("/api/v1/patients/{$otherPatient->id}")
            ->assertForbidden();

        $this->assertNotSoftDeleted('patients', ['id' => $otherPatient->id]);
    }

    public function test_returns_403_when_a_patient_views_another_patients_record(): void
    {
        $otherPatient = $this->patientRecord('P-0002');

        $this->actingAs($this->userWithRole('Patient'), 'api')
            ->getJson("/api/v1/patients/{$otherPatient->id}")
            ->assertForbidden();
    }

    public function test_returns_403_and_keeps_the_name_when_a_patient_updates_another_patients_record(): void
    {
        $otherPatient = $this->patientRecord('P-0002');

        $this->actingAs($this->userWithRole('Patient'), 'api')
            ->postJson("/api/v1/patients/{$otherPatient->id}", ['name' => 'Changed', 'age' => 30, 'phone' => '01700000009'])
            ->assertForbidden();

        $this->assertDatabaseHas('patients', ['id' => $otherPatient->id, 'name' => 'Other Patient']);
    }

    public function test_patient_views_their_own_record(): void
    {
        $user = $this->userWithRole('Patient');
        $ownRecord = $this->patientRecord('P-0001', $user);

        $this->actingAs($user, 'api')
            ->getJson("/api/v1/patients/{$ownRecord->id}")
            ->assertOk()
            ->assertJsonPath('data.name', 'Other Patient');
    }

    public function test_doctor_views_any_patient_record(): void
    {
        $patient = $this->patientRecord('P-0002');

        $this->actingAs($this->userWithRole('Doctor'), 'api')
            ->getJson("/api/v1/patients/{$patient->id}")
            ->assertOk();
    }

    private function patientRecord(string $patientNumber, ?User $owner = null): Patient
    {
        return Patient::create([
            'name'           => 'Other Patient',
            'age'            => 30,
            'phone'          => '0170000'.substr($patientNumber, -4),
            'patient_number' => $patientNumber,
            'user_id'        => $owner?->id,
        ]);
    }

    private function userWithRole(string $roleName): User
    {
        $user = User::factory()->create(['first_name' => $roleName, 'last_name' => 'User']);
        $user->roles()->attach(Role::firstOrCreate(['name' => $roleName, 'guard_name' => 'api']));

        return $user;
    }
}
