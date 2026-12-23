<?php

namespace Tests\Feature\Admin;

use App\Models\Appointment;
use App\Models\Doctor;
use App\Models\DoctorChamber;
use App\Models\Medicine;
use App\Models\Patient;
use App\Models\Prescription;
use App\Models\PrescriptionMedicine;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class AccountDeletionTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private User $doctor;

    private Patient $patient;

    private Prescription $prescription;

    private PrescriptionMedicine $line;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = $this->person('Admin');
        $this->doctor = $this->person('Doctor');
        Doctor::query()->create(['user_id' => $this->doctor->id, 'registration_no' => 'A-12345', 'qualification' => 'MBBS, FCPS']);
        $this->patient = Patient::factory()->create(['user_id' => $this->person('Patient', ['email' => 'rahima@example.test', 'mobile' => '01711111111'])->id]);
        $this->prescription = Prescription::factory()->create(['patient_id' => $this->patient->id, 'doctor_id' => $this->doctor->id]);
        $this->line = PrescriptionMedicine::query()->create([
            'prescription_id' => $this->prescription->id,
            'medicine_id'     => Medicine::query()->create(['doctor_id' => $this->doctor->id, 'brand_name' => 'Napa', 'is_active' => 1])->id,
            'type'            => 'Tablet', 'strength' => '500 mg', 'dosage' => '1+0+1', 'duration' => '5 days',
        ]);
    }

    public function test_deleting_a_patients_account_keeps_their_prescriptions(): void
    {
        $user = $this->patient->user;

        $this->actingAs($this->admin)->delete(route('users.destroy', $user->id))->assertRedirect(route('users.index'));

        $this->assertSoftDeleted($user);
        $this->assertNotSoftDeleted($this->prescription);
        $this->assertNull($this->patient->fresh()->user_id);
        $this->assertModelExists($this->line);
        $this->assertDatabaseMissing('users', ['email' => 'rahima@example.test']);
        $this->assertDatabaseMissing('users', ['mobile' => '01711111111']);
        $this->assertFalse(Auth::guard('web')->attempt(['email' => 'rahima@example.test', 'password' => 'password']));
        $this->get(route('users.index'))->assertOk()->assertDontSee("deleted-{$user->id}@");
    }

    public function test_deleting_a_doctors_account_keeps_what_they_prescribed_and_their_name(): void
    {
        $visit = Appointment::factory()->create([
            'doctor_id' => $this->doctor->id, 'patient_id' => $this->patient->id, 'appointment_date' => today()->addDay(), 'status' => 'confirmed',
        ]);
        $name = $this->doctor->name;

        $this->actingAs($this->admin)->delete(route('users.destroy', $this->doctor->id))->assertRedirect();

        $this->assertModelExists($this->line);
        $this->assertSame($name, $this->prescription->fresh()->doctor->name);
        $this->assertSame('cancelled', $visit->fresh()->status);
        $this->assertDatabaseMissing('doctors', ['registration_no' => 'A-12345']);
        $this->assertFalse(DoctorChamber::query()->where('doctor_id', $this->doctor->id)->where('is_active', true)->exists());

        foreach (['prescriptions.index', 'appointments.index', 'patients.index', 'dashboard'] as $page) {
            $this->get(route($page))->assertOk();
        }
        $this->actingAs($this->patient->user)->get(route('eprescription.pdf', $this->prescription->uuid))->assertOk()->assertSee($name)->assertSee('Napa');
    }

    public function test_people_who_delete_their_own_account_leave_the_medical_record_behind(): void
    {
        $user = $this->patient->user;

        $this->actingAs($user)->delete(route('profile.destroy'), ['password' => 'password'])->assertRedirect('/');

        $this->assertSoftDeleted($user);
        $this->assertNotSoftDeleted($this->prescription);
    }

    public function test_a_prescribed_medicine_or_its_maker_cannot_be_wiped_from_prescriptions(): void
    {
        $this->actingAs($this->doctor)->delete(route('medicines.destroy', $this->line->medicine_id));

        $this->assertModelExists($this->line);
        $this->assertDatabaseHas('medicines', ['id' => $this->line->medicine_id, 'is_active' => 0]);
    }

    public function test_only_the_writing_doctor_deletes_a_prescription_and_only_an_administrator_a_patient(): void
    {
        $other = $this->person('Doctor');
        Doctor::query()->create(['user_id' => $other->id, 'registration_no' => 'A-99999']);
        $details = ['name' => 'Changed', 'age' => 30, 'gender' => 'female', 'phone' => '01700000009'];

        $this->actingAs($other);
        $this->delete(route('prescriptions.destroy', $this->prescription->id))->assertForbidden();
        $this->delete(route('patients.destroy', $this->patient->id))->assertForbidden();
        $this->get(route('patients.edit', $this->patient->id))->assertForbidden();
        $this->put(route('patients.update', $this->patient->id), $details)->assertForbidden();
        $this->actingAs($other, 'api')->deleteJson("/api/v1/patients/{$this->patient->id}")->assertForbidden();

        $this->actingAs($this->doctor);
        $this->put(route('patients.update', $this->patient->id), $details)->assertRedirect(route('patients.index'));
        $this->delete(route('patients.destroy', $this->patient->id))->assertForbidden();
        $this->assertSame('Changed', $this->patient->fresh()->name);

        $this->actingAs($this->admin)->delete(route('patients.destroy', $this->patient->id))->assertRedirect();
        $this->assertSoftDeleted($this->patient);
    }

    /**
     * @param  array<string, string>  $details
     */
    private function person(string $role, array $details = []): User
    {
        $user = User::factory()->create($details);
        $user->assignRole(Role::findOrCreate($role, 'web'), Role::findOrCreate($role, 'api'));

        return $user;
    }
}
