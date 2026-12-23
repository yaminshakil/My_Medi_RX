<?php

namespace Tests\Feature\Admin\Panel;

use App\Http\Middleware\EnsureDoctorIsApproved;
use App\Models\Appointment;
use App\Models\AuditLog;
use App\Models\Doctor;
use App\Models\DoctorChamber;
use App\Models\Patient;
use App\Notifications\DoctorReviewed;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia;
use PHPUnit\Framework\Attributes\TestWith;

class DoctorVerificationTest extends AdminPanelTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->withMiddleware(EnsureDoctorIsApproved::class);
    }

    #[TestWith(['pending'])]
    #[TestWith(['rejected'])]
    public function test_an_unapproved_doctor_cannot_reach_patients(string $status): void
    {
        $this->actingAs($this->doctor($status));

        foreach ([route('dashboard'), route('patients.index'), route('prescriptions.index'), route('prescriptions.patients', ['search' => '018'])] as $page) {
            $this->get($page)->assertRedirect(route('doctor.verification.show'));
        }

        $this->getJson(route('prescriptions.patients', ['search' => '018']))->assertForbidden()->assertJsonPath('code', 'DOCTOR_NOT_APPROVED');
    }

    public function test_an_unapproved_doctor_can_complete_the_profile_and_settings(): void
    {
        $this->actingAs($this->doctor('pending'));

        foreach (['doctor.verification.show', 'doctor.profile', 'profile.edit', 'password.edit', 'devices.index'] as $page) {
            $this->get(route($page))->assertOk();
        }

        $this->post(route('logout'))->assertRedirect('/');
    }

    public function test_the_app_is_closed_to_an_unapproved_doctor_too(): void
    {
        $doctor = $this->doctor('pending');
        $this->actingAs($doctor, 'api');

        $this->getJson('/api/v1/patients')->assertForbidden()->assertJsonPath('code', 'DOCTOR_NOT_APPROVED');
        $this->getJson('/api/v1/notifications')->assertOk();

        $doctor->doctor->forceFill(['verification_status' => 'approved'])->save();
        $this->app['auth']->forgetGuards();
        $this->actingAs($doctor->fresh(), 'api')->getJson('/api/v1/patients')->assertOk();
    }

    public function test_other_accounts_are_not_affected(): void
    {
        $this->actingAs($this->person('Patient'))->get(route('dashboard'))->assertOk();
        $this->actingAs($this->doctor())->get(route('doctor.profile'))->assertOk();
        $this->get(route('prescriptions.patients', ['search' => '018']))->assertOk();
    }

    public function test_a_doctor_who_registers_waits_for_approval(): void
    {
        $this->post('/register', [
            'first_name' => 'Karim', 'last_name' => 'Ahmed', 'email' => 'karim@example.com', 'registration_type' => 'Doctor', 'bmdc_number' => 'A-54321',
            'password'   => 'Safe-Secret-42!', 'password_confirmation' => 'Safe-Secret-42!',
        ])->assertSessionHasNoErrors();

        $this->assertFalse(Doctor::query()->where('registration_no', 'A-54321')->sole()->isApproved());
    }

    public function test_a_doctor_sends_a_document_that_only_reviewers_and_the_doctor_can_open(): void
    {
        $doctor = $this->doctor('rejected');

        $this->actingAs($doctor)->post(route('doctor.verification.store'), ['document_type' => 'bmdc_certificate', 'document' => UploadedFile::fake()->create('bmdc.pdf', 100, 'application/pdf')])->assertSessionHasNoErrors();

        $document = $doctor->doctor->verificationDocuments()->sole();
        Storage::disk('local')->assertExists($document->path);
        $this->assertSame('pending', $doctor->doctor->fresh()->verification_status);
        $this->assertSame(1, $this->admin->notifications()->count());

        $this->get(route('doctor.verification.file', $document))->assertOk();
        $this->actingAs($this->admin)->get(route('admin.doctor-verifications.file', $document))->assertOk();
        $this->actingAs($this->doctor('pending', 'A-2'))->get(route('doctor.verification.file', $document))->assertNotFound();
        $this->actingAs($this->person('Patient'))->get(route('admin.doctor-verifications.file', $document))->assertForbidden();
    }

    public function test_a_script_is_not_accepted_as_a_document(): void
    {
        $this->actingAs($this->doctor('pending'))
            ->post(route('doctor.verification.store'), ['document_type' => 'other', 'document' => UploadedFile::fake()->create('shell.php', 5, 'text/x-php')])
            ->assertSessionHasErrors('document');
    }

    public function test_approving_opens_the_account_and_tells_the_doctor(): void
    {
        Notification::fake();
        $doctor = $this->doctor('pending');
        $this->actingAs($this->admin);
        $this->patch(route('admin.doctor-verifications.update', $doctor->doctor->id), ['status' => 'approved'])->assertSessionHasErrors('status');
        $doctor->doctor->verificationDocuments()->create(['document_type' => 'bmdc_certificate', 'original_name' => 'bmdc.pdf', 'path' => 'x/bmdc.pdf']);

        $this->get(route('admin.doctor-verifications.index'))->assertInertia(fn (AssertableInertia $page) => $page->where('doctors.data.0.id', $doctor->doctor->id)->where('waiting.doctors', 1));
        $this->get(route('admin.doctor-verifications.show', $doctor->doctor->id))->assertInertia(fn (AssertableInertia $page) => $page->where('doctor.registration_no', 'A-10001'));
        $this->patch(route('admin.doctor-verifications.update', $doctor->doctor->id), ['status' => 'approved'])->assertSessionHasNoErrors();

        Notification::assertSentTo($doctor, DoctorReviewed::class);
        $this->assertTrue(AuditLog::query()->where('category', 'admin')->where('description', "Doctor {$doctor->name} was approved")->where('user_id', $this->admin->id)->exists());
        $this->actingAs($doctor->fresh())->get(route('prescriptions.patients', ['search' => '018']))->assertOk();
    }

    public function test_a_rejection_needs_a_reason_and_an_approval_needs_a_number(): void
    {
        $doctor = $this->doctor('pending', '');
        $this->actingAs($this->admin);

        $this->patch(route('admin.doctor-verifications.update', $doctor->doctor->id), ['status' => 'rejected'])->assertSessionHasErrors('note');
        $this->patch(route('admin.doctor-verifications.update', $doctor->doctor->id), ['status' => 'approved'])->assertSessionHasErrors('status');
        $this->assertSame('pending', $doctor->doctor->fresh()->verification_status);
    }

    public function test_a_changed_bmdc_number_must_be_checked_again(): void
    {
        $doctor = $this->doctor();

        $doctor->doctor->update(['designation' => 'Consultant']);
        $this->assertTrue($doctor->doctor->fresh()->isApproved());

        $doctor->doctor->update(['registration_no' => 'A-99999']);
        $this->assertFalse($doctor->doctor->fresh()->isApproved());
    }

    public function test_an_unapproved_doctor_cannot_be_booked(): void
    {
        $doctor = $this->doctor('pending');
        $day = today()->addWeek();
        $chamber = DoctorChamber::factory()->create(['doctor_id' => $doctor->id, 'schedules' => [['day' => (string) $day->dayOfWeek, 'start_time' => '09:00', 'end_time' => '12:00', 'slot_duration' => 15]]]);
        $patient = $this->person('Patient');
        Patient::factory()->create(['user_id' => $patient->id]);

        $this->actingAs($patient, 'api')->postJson('/api/v1/appointments', [
            'patient_id' => $patient->patient->id, 'doctor_id' => $doctor->id, 'chamber_id' => $chamber->id, 'appointment_date' => $day->toDateString(), 'appointment_time' => '09:00:00', 'appointment_type' => 'offline',
        ])->assertJsonValidationErrors('doctor_id');
        $this->assertSame(0, Appointment::query()->count());
    }
}
