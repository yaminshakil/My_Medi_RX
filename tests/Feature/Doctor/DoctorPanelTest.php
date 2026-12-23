<?php

namespace Tests\Feature\Doctor;

use App\Models\Appointment;
use App\Models\ClinicalNote;
use App\Models\Doctor;
use App\Models\DoctorChamber;
use App\Models\Manufacturer;
use App\Models\Medicine;
use App\Models\Patient;
use App\Models\PatientDocument;
use App\Models\Prescription;
use App\Models\User;
use App\Notifications\PatientAccountInvitation;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia;
use PHPUnit\Framework\Attributes\TestWith;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class DoctorPanelTest extends TestCase
{
    use RefreshDatabase;

    private User $doctor;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        Notification::fake();
        Storage::fake('local');
        $this->doctor = $this->userWithRole('Doctor');
        Doctor::query()->create(['user_id' => $this->doctor->id, 'registration_no' => 'A-12345'])->forceFill(['verification_status' => 'approved'])->save();
        $this->actingAs($this->doctor);
    }

    public function test_a_follow_up_starts_from_the_earlier_prescription(): void
    {
        $patient = Patient::factory()->create();
        $prescription = Prescription::factory()->create([
            'patient_id' => $patient->id, 'doctor_id' => $this->doctor->id, 'diagnosis' => 'Migraine',
        ]);

        $this->get(route('prescriptions.followup', ['id' => $prescription->id, 'appointment_id' => 7]))
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->component('Admin/Eprescriptions/Prescriptions/Create')
                ->where('previous.data.diagnosis', 'Migraine')
                ->where('patient.id', $patient->id)
                ->where('appointment_id', 7)
                ->has('doctor.medicine_doses'));
    }

    #[TestWith(['P-20261221-0001'])]
    #[TestWith(['20261221-0001'])]
    public function test_a_patient_is_found_by_patient_id(string $search): void
    {
        $patient = Patient::factory()->create(['patient_number' => 'P-20261221-0001', 'phone' => '01811111111']);
        Patient::factory()->create(['patient_number' => 'P-20261221-0002', 'phone' => '01822222222']);

        $this->getJson(route('prescriptions.patients', ['search' => $search]))
            ->assertJsonCount(1)
            ->assertJsonPath('0.id', $patient->id);
    }

    public function test_a_new_patient_is_registered_while_prescribing_and_opens_the_account_with_the_link(): void
    {
        DoctorChamber::factory()->create(['doctor_id' => $this->doctor->id, 'is_active' => 1]);
        $response = $this->registerPatient(['email' => 'rahima@example.com'])->assertCreated();
        $patient = Patient::query()->sole();
        $response->assertJsonPath('patient.id', $patient->id);
        $this->assertNotEmpty($patient->patient_number);
        $this->assertNull($patient->user_id);
        Notification::assertSentOnDemand(PatientAccountInvitation::class);
        $this->post(route('prescriptions.store'), $this->prescription($patient))->assertSessionHasNoErrors();

        $this->post('/logout');
        $link = $response->json('invitation.link');
        $account = ['email' => 'rahima@example.com', 'password' => 'Correct-Horse-1', 'password_confirmation' => 'Correct-Horse-1'];
        $this->get($link)->assertOk();
        $this->post($link, $account)->assertRedirect(route('dashboard'));

        $user = $patient->fresh()->user;
        $this->assertTrue($user->hasRole('Patient'));
        $this->assertSame('01712345678', $user->mobile);
        $this->assertAuthenticatedAs($user, 'web');
        $medicine = $patient->medications()->sole();
        $this->assertSame('active', $medicine->status);
        $this->assertSame(2, $medicine->schedules()->count());

        $this->post('/logout');
        $this->post($link, ['email' => 'thief@example.com'] + $account)->assertGone();
        $this->get(route('patient-account.show', $patient->uuid))->assertForbidden();
    }

    public function test_a_number_already_registered_is_pointed_out_first(): void
    {
        $known = Patient::factory()->create(['phone' => '+8801712345678']);

        $this->registerPatient()->assertConflict()->assertJsonPath('patients.0.id', $known->id);
        $this->registerPatient(['is_different' => true])->assertCreated();
        $this->registerPatient(['phone' => '12345'])->assertUnprocessable();
        $this->assertDatabaseCount('patients', 2);
    }

    public function test_medicines_are_found_by_generic_name(): void
    {
        $this->medicine('Napa', 'Paracetamol');
        $this->medicine('Seclo', 'Omeprazole');

        $this->getJson(route('prescription.allmedicine', ['search' => 'paraceta']))
            ->assertOk()
            ->assertJsonCount(1)
            ->assertJsonPath('0.brand_name', 'Napa');
    }

    public function test_a_signed_bangla_prescription_shows_its_signature_and_code(): void
    {
        $this->post(route('doctor.signature.store'), ['signature' => UploadedFile::fake()->image('sign.png', 300, 100)])->assertRedirect();
        $signature = $this->doctor->doctor()->first()->signature_path;
        $this->assertNotNull($signature);
        DoctorChamber::factory()->create(['doctor_id' => $this->doctor->id, 'is_active' => 1]);
        $created = $this->registerPatient()->assertCreated();
        $this->assertNotNull($created->json('patient.appointment.id'));
        $patient = Patient::query()->sole();

        $response = $this->post(route('prescriptions.store'), $this->prescription($patient) + ['language' => 'bn'])->assertSessionHasNoErrors();
        $prescription = Prescription::query()->sole();
        $response->assertRedirect(route('eprescription.summary', $prescription->uuid));
        $this->assertSame($signature, $prescription->signature_path);

        $this->get(route('eprescription.summary', $prescription->uuid))
            ->assertInertia(fn (AssertableInertia $page) => $page->where('prescription.isSigned', true)->whereNot('qr', null)->whereNot('invitation', null));

        // A later signature change leaves this prescription as it was issued.
        $this->delete(route('doctor.signature.destroy'));
        $this->get(route('eprescription.pdf', $prescription->uuid))
            ->assertOk()
            ->assertSee('data:image/png;base64,', false)
            ->assertSee('ওষুধের নাম')
            ->assertSee('৭ দিন')
            ->assertSee('খাবারের পরে');
    }

    public function test_prescribing_without_a_chamber_explains_what_to_do(): void
    {
        $this->post(route('prescriptions.store'), $this->prescription(Patient::factory()->create()))
            ->assertSessionHasErrors('chamber');
    }

    public function test_private_notes_are_seen_only_by_their_author(): void
    {
        $patient = Patient::factory()->create();
        $this->post(route('doctor.notes.store', $patient->id), ['note' => 'Watch the dose', 'is_flagged' => true, 'follow_up_on' => '2027-01-10'])->assertRedirect();
        $note = ClinicalNote::query()->sole();
        $this->assertStringNotContainsString('Watch', $note->getRawOriginal('note'));
        $this->get(route('patients.show', $patient->id))
            ->assertInertia(fn (AssertableInertia $page) => $page->where('notes.0.note', 'Watch the dose'));

        $this->actingAs($this->userWithRole('Doctor'));
        $this->get(route('patients.show', $patient->id))->assertInertia(fn (AssertableInertia $page) => $page->has('notes', 0));
        $this->put(route('doctor.notes.update', $note->id), ['note' => 'Changed'])->assertNotFound();
        $this->delete(route('doctor.notes.destroy', $note->id))->assertNotFound();

        $this->actingAs($this->userWithRole('Admin'));
        $this->get(route('patients.show', $patient->id))->assertInertia(fn (AssertableInertia $page) => $page->where('notes', null));
    }

    public function test_a_doctor_adds_and_opens_test_reports_and_a_patient_cannot(): void
    {
        $patient = Patient::factory()->create();
        $this->post(route('patients.reports.store', $patient->id), [
            'category' => 'lab_report',
            'title'    => 'CBC',
            'file'     => UploadedFile::fake()->image('cbc.png'),
        ])->assertSessionHasNoErrors();
        $report = PatientDocument::query()->sole();

        $this->get(route('patients.reports.show', $report->id))->assertOk();

        $this->actingAs($this->userWithRole('Patient'));
        $this->assertNotSame(200, $this->get(route('patients.reports.show', $report->id))->getStatusCode());
    }

    public function test_the_adherence_calendar_is_for_clinic_staff(): void
    {
        $patient = Patient::factory()->create();

        $this->getJson(route('patients.adherence.summary', $patient->id))->assertOk()->assertJsonPath('adherence_percentage', null);
        $this->getJson(route('patients.adherence.streaks', $patient->id))->assertOk();
        $this->getJson(route('patients.adherence.month', ['patient' => $patient->id, 'month' => 12, 'year' => 2026]))->assertOk()->assertJsonStructure(['data' => ['heatmap']]);
        $this->getJson(route('patients.adherence.day', ['patient' => $patient->id, 'date' => '2026-12-21']))->assertOk()->assertJsonStructure(['data' => ['items']]);

        $this->actingAs($this->userWithRole('Patient'));
        $this->assertNotSame(200, $this->getJson(route('patients.adherence.summary', $patient->id))->getStatusCode());
    }

    public function test_a_doctor_sees_and_exports_only_their_own_statistics(): void
    {
        $chamber = DoctorChamber::factory()->create(['doctor_id' => $this->doctor->id]);
        $mine = Prescription::factory()->create(['chamber_id' => $chamber->id, 'status' => 'issued']);
        $other = Prescription::factory()->create(['status' => 'issued']);

        $this->get(route('doctor.reports.index'))->assertOk();
        $csv = $this->get(route('doctor.reports.export', 'csv'))->assertOk()->streamedContent();
        $this->assertStringContainsString($mine->prescription_number, $csv);
        $this->assertStringNotContainsString($other->prescription_number, $csv);
        $this->get(route('doctor.reports.export', 'pdf'))->assertOk()->assertHeader('content-type', 'application/pdf');

        $this->actingAs($this->userWithRole('Patient'));
        $this->assertNotSame(200, $this->get(route('doctor.reports.index'))->getStatusCode());
    }

    /**
     * @param  array<string, mixed>  $changes
     */
    private function registerPatient(array $changes = []): TestResponse
    {
        return $this->postJson(route('prescriptions.new-patient'), [
            'name' => 'Rahima Begum', 'phone' => '01712-345678', 'gender' => 'female', 'age' => 45, ...$changes,
        ]);
    }

    private function medicine(string $brand, string $generic): Medicine
    {
        return Medicine::query()->create([
            'brand_name'      => $brand,
            'generic_name'    => $generic,
            'strength'        => '500 mg',
            'type'            => 'Tablet',
            'is_active'       => 1,
            'manufacturer_id' => Manufacturer::query()->firstOrCreate(['company_name' => 'Beximco'], ['doctor_id' => $this->doctor->id])->id,
            'doctor_id'       => $this->doctor->id,
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function prescription(Patient $patient): array
    {
        return [
            'patient_id'     => $patient->id,
            'appointment_id' => ($patient->appointment ?? Appointment::factory()->create(['patient_id' => $patient->id, 'doctor_id' => $this->doctor->id]))->id,
            'followup_date'  => now()->addWeek()->toDateString(),
            'status'         => 'issued',
            'symptoms'       => [['name' => 'Fever']],
            'medications'    => [[
                'type'        => 'Tablet',
                'medicine_id' => $this->medicine('Napa', 'Paracetamol')->id,
                'strength'    => '500 mg',
                'dosage'      => '1+0+1',
                'duration'    => '7 days',
                'meal_time'   => 'After Meal',
            ]],
        ];
    }

    private function userWithRole(string $role): User
    {
        foreach (['web', 'api'] as $guard) {
            foreach ([$role, 'Patient'] as $name) {
                Role::findOrCreate($name, $guard);
            }
        }

        return User::factory()->create()->refresh()->assignRole(Role::findByName($role, 'web'));
    }
}
