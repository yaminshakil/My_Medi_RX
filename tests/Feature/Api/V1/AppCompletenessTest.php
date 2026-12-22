<?php

namespace Tests\Feature\Api\V1;

use App\Models\Appointment;
use App\Models\Doctor;
use App\Models\DoctorChamber;
use App\Models\DoctorEducation;
use App\Models\DoctorExperience;
use App\Models\Manufacturer;
use App\Models\Medicine;
use App\Models\MedicineDose;
use App\Models\MedicineDuration;
use App\Models\Patient;
use App\Models\Prescription;
use App\Models\User;
use App\Notifications\PrescriptionIssuedNotification;
use App\Services\Eprescriptions\AppointmentService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Mockery\MockInterface;
use PHPUnit\Framework\Attributes\TestWith;
use RuntimeException;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class AppCompletenessTest extends TestCase
{
    use RefreshDatabase;

    private User $doctor;

    private User $patientUser;

    private Patient $patient;

    protected function setUp(): void
    {
        parent::setUp();

        Notification::fake();
        $this->doctor = $this->doctor('A-10001');
        $this->patientUser = $this->userWithRole('Patient');
        $this->patient = Patient::factory()->create(['user_id' => $this->patientUser->id]);
    }

    public function test_a_password_changes_only_with_the_current_one(): void
    {
        $user = $this->patientUser;
        $user->forceFill(['password' => 'Old-Secret-42!'])->save();
        $change = ['current_password' => 'Old-Secret-42!', 'password' => 'New-Secret-43!', 'password_confirmation' => 'New-Secret-43!'];

        $this->postJson('/api/v1/auth/password/change', $change)->assertUnauthorized();

        $this->actingAs($user, 'api');
        $this->postJson('/api/v1/auth/password/change', [...$change, 'current_password' => 'Wrong'])->assertJsonValidationErrors('current_password');
        $this->postJson('/api/v1/auth/password/change', [...$change, 'password_confirmation' => 'Different-44!'])->assertJsonValidationErrors('password_confirmation');
        $this->assertTrue(Hash::check('Old-Secret-42!', $user->refresh()->password));

        $this->postJson('/api/v1/auth/password/change', $change)->assertOk()->assertJsonPath('success', true);
        $this->assertTrue(Hash::check('New-Secret-43!', $user->refresh()->password));
    }

    public function test_a_doctor_reads_only_their_own_education_and_experience(): void
    {
        $other = $this->doctor('A-10002');
        $education = ['degree' => 'MBBS', 'institute' => 'DMC', 'year' => '2015', 'country' => 'Bangladesh'];
        $experience = ['hospital_name' => 'DMC', 'position' => 'Registrar', 'from_year' => '2016', 'to_year' => '2020'];
        $this->actingAs($this->doctor, 'api');

        foreach (['education' => [DoctorEducation::class, $education], 'experience' => [DoctorExperience::class, $experience]] as $path => [$model, $data]) {
            $mine = $model::query()->create([...$data, 'doctor_id' => $this->doctor->doctor->id]);
            $theirs = $model::query()->create([...$data, 'doctor_id' => $other->doctor->id]);

            $this->getJson("/api/v1/doctors/{$path}")->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $mine->id);
            $this->getJson("/api/v1/doctors/{$path}/{$mine->id}")->assertOk()->assertJsonPath('data.id', $mine->id);
            $this->getJson("/api/v1/doctors/{$path}/{$theirs->id}")->assertNotFound();
        }
    }

    public function test_one_catalogue_entry_can_be_read(): void
    {
        $manufacturer = Manufacturer::query()->create(['company_name' => 'Beximco', 'doctor_id' => $this->doctor->id]);
        $medicine = $this->medicine(['manufacturer_id' => $manufacturer->id]);
        $dose = MedicineDose::query()->create(['name' => '1+0+1', 'active' => true, 'doctor_id' => $this->doctor->id, 'created_by' => $this->doctor->id]);
        $duration = MedicineDuration::query()->create(['name' => '7 days', 'days' => 7, 'is_active' => true, 'doctor_id' => $this->doctor->id, 'created_by' => $this->doctor->id]);
        $this->actingAs($this->doctor, 'api');

        $this->getJson("/api/v1/manufacturers/{$manufacturer->id}")->assertOk()->assertJsonPath('data.company_name', 'Beximco');
        $this->getJson("/api/v1/medicines/{$medicine->id}")->assertOk()->assertJsonPath('data.medicine_name', 'Napa')->assertJsonPath('data.manufacturer.name', 'Beximco');
        $this->getJson("/api/v1/medicines-doses/{$dose->id}")->assertOk()->assertJsonPath('data.name', '1+0+1');
        $this->getJson("/api/v1/medicine-durations/{$duration->id}")->assertOk()->assertJsonPath('data.name', '7 days');

        foreach (['manufacturers', 'medicines', 'medicines-doses', 'medicine-durations'] as $path) {
            $this->getJson("/api/v1/{$path}/999")->assertNotFound();
        }
    }

    #[TestWith(['patientUser'])]
    #[TestWith(['doctor'])]
    public function test_appointments_are_listed_and_opened_only_by_the_people_in_them(string $who): void
    {
        $mine = $this->appointment(['appointment_date' => today()->addDay(), 'status' => 'confirmed']);
        $theirs = Appointment::factory()->create();

        $this->actingAs($this->{$who}, 'api');
        $this->getJson('/api/v1/appointments')->assertOk()->assertJsonCount(1, 'data.data')->assertJsonPath('data.data.0.id', $mine->id);
        $this->getJson('/api/v1/appointments?status=pending')->assertJsonCount(0, 'data.data');
        $this->getJson('/api/v1/appointments?date='.today()->addDay()->toDateString())->assertJsonCount(1, 'data.data');
        $this->getJson('/api/v1/appointments?sort_direction=sideways')->assertJsonValidationErrors('sort_direction');
        $this->getJson("/api/v1/appointments/{$mine->id}")->assertOk()
            ->assertJsonPath('data.patient.id', $this->patient->id)
            ->assertJsonPath('data.appointment_date', today()->addDay()->toDateString());

        $this->getJson("/api/v1/appointments/{$theirs->id}")->assertForbidden();
        $this->deleteJson("/api/v1/appointments/{$theirs->id}")->assertForbidden();
        $this->assertModelExists($theirs);
        $this->deleteJson("/api/v1/appointments/{$mine->id}")->assertOk();
        $this->assertModelMissing($mine);
    }

    public function test_a_pharmacy_cannot_open_an_appointment(): void
    {
        $appointment = $this->appointment();

        $this->actingAs($this->userWithRole('Pharmacy'), 'api')->getJson("/api/v1/appointments/{$appointment->id}")->assertForbidden();
        $this->getJson('/api/v1/appointments')->assertOk()->assertJsonCount(0, 'data.data');
    }

    public function test_a_booking_stands_when_its_email_fails(): void
    {
        $appointment = $this->appointment();
        $this->partialMock(AppointmentService::class, function (MockInterface $mock) use ($appointment): void {
            $mock->shouldReceive('create')->once()->andReturn($appointment);
            $mock->shouldReceive('appointmentMail')->once()->andThrow(new RuntimeException('Mail is down'));
        });

        $this->actingAs($this->patientUser, 'api')->postJson('/api/v1/appointments', [
            'doctor_id'        => $this->doctor->id, 'patient_id' => $this->patient->id, 'chamber_id' => $appointment->chamber_id,
            'appointment_date' => today()->addDay()->toDateString(),
        ])->assertOk()->assertJsonPath('data.id', $appointment->id);
    }

    public function test_a_doctor_writes_a_draft_finishes_it_and_then_it_is_fixed(): void
    {
        $data = $this->prescriptionData(['status' => 'draft']);
        $this->actingAs($this->doctor, 'api');

        $id = $this->postJson('/api/v1/patient/prescriptions', $data)->assertCreated()->assertJsonPath('data.data.status', 'draft')->json('data.data.id');
        Notification::assertNothingSentTo($this->patientUser);

        $this->actingAs($this->doctor('A-10003'), 'api')->putJson("/api/v1/patient/prescriptions/{$id}", $data)->assertForbidden();

        $data['status'] = 'issued';
        $data['diagnosis'] = 'Migraine';
        $data['medications'][0]['dosage'] = '0+0+1';
        $this->actingAs($this->doctor, 'api')->putJson("/api/v1/patient/prescriptions/{$id}", $data)->assertOk()
            ->assertJsonPath('data.data.diagnosis', 'Migraine')->assertJsonCount(1, 'data.data.medications')->assertJsonPath('data.data.medications.0.dosage', '0+0+1');
        Notification::assertSentToTimes($this->patientUser, PrescriptionIssuedNotification::class, 1);

        $this->putJson("/api/v1/patient/prescriptions/{$id}", [...$data, 'diagnosis' => 'Changed later'])->assertJsonValidationErrors('status');
        $this->assertSame('Migraine', Prescription::query()->findOrFail($id)->diagnosis);
    }

    public function test_only_the_writing_doctor_or_an_administrator_deletes_a_prescription(): void
    {
        $prescription = Prescription::factory()->create(['patient_id' => $this->patient->id, 'doctor_id' => $this->doctor->id]);
        $url = "/api/v1/patient/prescriptions/{$prescription->id}";

        foreach ([$this->patientUser, $this->doctor('A-10004'), $this->userWithRole('Pharmacy')] as $user) {
            $this->actingAs($user, 'api')->deleteJson($url)->assertForbidden();
        }
        $this->actingAs($this->patientUser, 'api')->postJson('/api/v1/patient/prescriptions', $this->prescriptionData())->assertForbidden();
        $this->assertNotSoftDeleted($prescription);

        $this->actingAs($this->doctor, 'api')->deleteJson($url)->assertOk();
        $this->assertSoftDeleted($prescription);

        $prescription->restore();
        $this->actingAs($this->userWithRole('Admin'), 'api')->deleteJson($url)->assertOk();
        $this->assertSoftDeleted($prescription);
    }

    /**
     * @param  array<string, mixed>  $changes
     * @return array<string, mixed>
     */
    private function prescriptionData(array $changes = []): array
    {
        return [
            'patient_id'     => $this->patient->id,
            'appointment_id' => $this->appointment()->id,
            'followup_date'  => today()->addWeek()->toDateString(),
            'symptoms'       => [['name' => 'Headache']],
            'medications'    => [['type' => 'Tablet', 'medicine_id' => $this->medicine()->id, 'strength' => '500 mg', 'dosage' => '1+0+1', 'duration' => '7 days']],
            'status'         => 'issued',
            ...$changes,
        ];
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function appointment(array $attributes = []): Appointment
    {
        $chamber = $this->doctor->chamber()->first() ?? DoctorChamber::factory()->create(['doctor_id' => $this->doctor->id, 'is_active' => true]);

        return Appointment::factory()->create(['chamber_id' => $chamber->id, 'doctor_id' => $this->doctor->id, 'patient_id' => $this->patient->id, ...$attributes]);
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function medicine(array $attributes = []): Medicine
    {
        return Medicine::query()->create(['brand_name' => 'Napa', 'generic_name' => 'Paracetamol', 'strength' => '500 mg', 'type' => 'Tablet', 'doctor_id' => $this->doctor->id, ...$attributes]);
    }

    private function doctor(string $registrationNumber): User
    {
        $user = $this->userWithRole('Doctor');
        Doctor::query()->create(['user_id' => $user->id, 'registration_no' => $registrationNumber]);

        return $user;
    }

    private function userWithRole(string $role): User
    {
        $user = User::factory()->create();
        $user->assignRole(Role::firstOrCreate(['name' => $role, 'guard_name' => 'web']));

        return $user;
    }
}
