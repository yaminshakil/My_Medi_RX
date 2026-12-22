<?php

namespace Tests\Feature;

use App\Models\Appointment;
use App\Models\Patient;
use App\Models\Prescription;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class PatientRecordOwnershipTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    private Patient $ownPatient;

    private Patient $otherPatient;

    protected function setUp(): void
    {
        parent::setUp();

        $this->user = $this->userWithRole('Patient');
        $this->ownPatient = Patient::factory()->create(['user_id' => $this->user->id]);
        $this->otherPatient = Patient::factory()->create(['user_id' => $this->userWithRole('Patient')->id]);
    }

    public function test_a_patient_cannot_open_change_or_delete_another_patients_appointment(): void
    {
        $appointment = $this->appointmentFor($this->otherPatient);
        $this->actingAs($this->user);

        $this->get(route('appointments.edit', $appointment->id))->assertForbidden();
        $this->put(route('appointments.update', $appointment->id), $this->appointmentData($appointment, ['notes' => 'Changed']))->assertForbidden();
        $this->post(route('appointments.changestatus'), ['appointment_id' => $appointment->id, 'status' => 'cancelled'])->assertForbidden();
        $this->delete(route('appointments.destroy', $appointment->id))->assertForbidden();

        $this->assertDatabaseHas('appointments', ['id' => $appointment->id, 'status' => 'pending', 'notes' => $appointment->notes]);
    }

    public function test_a_patient_cannot_book_for_or_move_an_appointment_to_another_patient(): void
    {
        $appointment = $this->appointmentFor($this->ownPatient);
        $data = $this->appointmentData($appointment, ['patient_id' => $this->otherPatient->id]);
        $this->actingAs($this->user);

        $this->post(route('appointments.store'), $data)->assertForbidden();
        $this->put(route('appointments.update', $appointment->id), $data)->assertForbidden();

        $this->assertSame(0, $this->otherPatient->hasMany(Appointment::class)->count());
    }

    public function test_a_patient_can_change_and_delete_their_own_appointment(): void
    {
        $appointment = $this->appointmentFor($this->ownPatient);
        $this->actingAs($this->user);

        $this->get(route('appointments.edit', $appointment->id))->assertOk();
        $this->put(route('appointments.update', $appointment->id), $this->appointmentData($appointment))->assertRedirect(route('appointments.index'));
        $this->delete(route('appointments.destroy', $appointment->id))->assertRedirect();

        $this->assertDatabaseMissing('appointments', ['id' => $appointment->id]);
    }

    public function test_a_patient_cannot_open_or_delete_another_patients_prescription(): void
    {
        $prescription = Prescription::factory()->create(['patient_id' => $this->otherPatient->id]);
        $this->actingAs($this->user);

        $this->get(route('eprescription.pdf', $prescription->uuid))->assertForbidden();
        $this->get(route('prescriptions.edit', $prescription->id))->assertForbidden();
        $this->delete(route('prescriptions.destroy', $prescription->id))->assertForbidden();

        $this->assertDatabaseHas('prescriptions', ['id' => $prescription->id]);
    }

    public function test_a_patient_opens_their_own_prescription_but_cannot_write_one(): void
    {
        $prescription = Prescription::factory()->create(['patient_id' => $this->ownPatient->id]);
        $this->actingAs($this->user);

        $this->get(route('eprescription.pdf', $prescription->uuid))->assertOk();
        $this->get(route('prescriptions.edit', $prescription->id))->assertForbidden();
        $this->get(route('prescriptions.create'))->assertForbidden();
    }

    public function test_a_patient_cannot_delete_a_prescription_written_for_them(): void
    {
        $prescription = Prescription::factory()->create(['patient_id' => $this->ownPatient->id]);

        $this->actingAs($this->user)->delete(route('prescriptions.destroy', $prescription->id))->assertForbidden();
        $this->actingAs($this->user, 'api')->deleteJson("/api/v1/patient/prescriptions/{$prescription->id}");

        $this->assertNotSoftDeleted($prescription);
    }

    public function test_a_patient_cannot_delete_a_prescription_whose_doctor_has_left(): void
    {
        $prescription = Prescription::factory()->create(['patient_id' => $this->ownPatient->id]);
        $prescription->update(['doctor_id' => null]);

        $this->actingAs($this->user)->delete(route('prescriptions.destroy', $prescription->id))->assertForbidden();

        $this->assertNotSoftDeleted($prescription);
    }

    public function test_doctors_and_administrators_can_still_delete_a_prescription(): void
    {
        foreach (['Doctor', 'Admin'] as $role) {
            $user = $this->userWithRole($role);
            $prescription = Prescription::factory()->create(['patient_id' => $this->ownPatient->id, 'doctor_id' => $user->id]);

            $this->actingAs($user)->delete(route('prescriptions.destroy', $prescription->id))
                ->assertRedirect(route('prescriptions.index'));

            $this->assertSoftDeleted($prescription);
        }
    }

    public function test_a_patient_cannot_open_change_or_delete_another_patients_profile(): void
    {
        $this->actingAs($this->user);

        $this->get(route('patients.profile.edit', $this->otherPatient->id))->assertForbidden();
        $this->post(route('patients.profile.update', $this->otherPatient->id), ['name' => 'Changed', 'age' => 30, 'phone' => '01700000009'])->assertForbidden();
        $this->delete(route('patients.profile.destroy', $this->otherPatient->id))->assertForbidden();

        $this->assertNotSoftDeleted('patients', ['id' => $this->otherPatient->id, 'name' => $this->otherPatient->name]);
        $this->get(route('patients.profile.edit', $this->ownPatient->id))
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page->where('patient.id', $this->ownPatient->id));
    }

    public function test_the_api_refuses_another_patients_records(): void
    {
        $appointment = $this->appointmentFor($this->otherPatient);
        $prescription = Prescription::factory()->create(['patient_id' => $this->otherPatient->id]);
        $this->actingAs($this->user, 'api');

        $this->putJson("/api/v1/appointments/{$appointment->id}", $this->appointmentData($appointment))->assertForbidden();
        $this->postJson('/api/v1/appointments', $this->appointmentData($appointment))->assertForbidden();
        $this->getJson("/api/v1/patient/prescriptions/{$prescription->id}")->assertForbidden();
        $this->getJson("/api/v1/patient/prescriptions/medications/{$prescription->id}")->assertForbidden();
        $this->getJson("/api/v1/prescriptions/{$prescription->getRouteKey()}/qr")->assertForbidden();
        $this->postJson("/api/v1/prescriptions/{$prescription->getRouteKey()}/generate-qr")->assertForbidden();
        $this->getJson("/api/v1/patient/dashboard/{$this->otherPatient->id}/vitals-trends")->assertForbidden();
    }

    public function test_the_api_returns_a_patients_own_records(): void
    {
        $prescription = Prescription::factory()->create(['patient_id' => $this->ownPatient->id]);
        $this->actingAs($this->user, 'api');

        $this->getJson("/api/v1/patient/prescriptions/{$prescription->id}")->assertOk();
        $this->getJson("/api/v1/patient/dashboard/{$this->ownPatient->id}/vitals-trends")->assertOk();
    }

    public function test_the_api_does_not_list_prescriptions_to_non_clinical_accounts(): void
    {
        Prescription::factory()->create(['patient_id' => $this->otherPatient->id]);

        $this->actingAs($this->userWithRole('Pharmacy'), 'api')
            ->getJson('/api/v1/patient/prescriptions')
            ->assertOk()
            ->assertJsonCount(0, 'data.data');
    }

    public function test_a_doctor_can_still_open_patient_records(): void
    {
        $prescription = Prescription::factory()->create(['patient_id' => $this->otherPatient->id]);
        $appointment = $this->appointmentFor($this->otherPatient);
        $this->actingAs($this->userWithRole('Doctor'));

        $this->get(route('eprescription.pdf', $prescription->uuid))->assertOk();
        $this->get(route('appointments.edit', $appointment->id))->assertOk();
    }

    private function appointmentFor(Patient $patient): Appointment
    {
        return Appointment::factory()->create(['patient_id' => $patient->id, 'status' => 'pending']);
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function appointmentData(Appointment $appointment, array $overrides = []): array
    {
        return [
            'doctor_id'        => $appointment->doctor_id,
            'patient_id'       => $appointment->patient_id,
            'chamber_id'       => $appointment->chamber_id,
            'appointment_date' => $appointment->appointment_date->format('Y-m-d'),
            ...$overrides,
        ];
    }

    private function userWithRole(string $role): User
    {
        $user = User::factory()->create();
        $user->assignRole(Role::firstOrCreate(['name' => $role, 'guard_name' => 'web']));

        return $user;
    }
}
