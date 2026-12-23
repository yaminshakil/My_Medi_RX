<?php

namespace Tests\Feature\Doctor;

use App\Models\Appointment;
use App\Models\Doctor;
use App\Models\DoctorChamber;
use App\Models\Medicine;
use App\Models\MenstrualCycleProfile;
use App\Models\Patient;
use App\Models\PatientMedicalHistory;
use App\Models\Prescription;
use App\Models\User;
use App\Services\Eprescriptions\PrescriptionQrService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class DoctorCompletionTest extends TestCase
{
    use RefreshDatabase;

    private User $doctor;

    private Patient $patient;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo('2026-12-21 10:00:00');
        $this->doctor = User::factory()->create(['name' => 'Dr Karim']);
        $this->doctor->assignRole(Role::findOrCreate('Doctor', 'web'));
        Doctor::query()->create(['user_id' => $this->doctor->id, 'registration_no' => 'A-12345', 'qualification' => 'MBBS, FCPS'])
            ->forceFill(['verification_status' => 'approved'])->save();
        $this->patient = Patient::factory()->create(['date_of_birth' => null, 'age' => 40]);
        $this->actingAs($this->doctor);
    }

    public function test_the_print_shows_degrees_and_bmdc_number_unless_the_heading_already_does(): void
    {
        $prescription = $this->prescription(['doctor_registration_no' => 'A-12345', 'doctor_qualification' => 'MBBS, FCPS', 'header_left' => 'Clinic', 'header_right' => '']);
        $this->get(route('eprescription.pdf', $prescription->uuid))->assertSee('BMDC Reg. No. A-12345')->assertSee('MBBS, FCPS');

        $prescription->update(['header_left' => '<b>MBBS, FCPS</b> BMDC A-12345']);
        $this->get(route('eprescription.pdf', $prescription->uuid))->assertDontSee('BMDC Reg. No.');
    }

    public function test_a_new_prescription_keeps_the_credentials_and_belongs_to_the_right_visit(): void
    {
        DoctorChamber::factory()->create(['doctor_id' => $this->doctor->id, 'user_id' => $this->doctor->id, 'is_active' => true]);
        $visit = Appointment::factory()->create(['doctor_id' => $this->doctor->id, 'patient_id' => $this->patient->id]);
        $form = fn (int $appointmentId): array => [
            'patient_id'     => $this->patient->id,
            'followup_date'  => '2026-12-30',
            'symptoms'       => [['name' => 'Fever']],
            'status'         => 'issued',
            'appointment_id' => $appointmentId,
            'medications'    => [[
                'type'     => 'Tablet', 'medicine_id' => Medicine::query()->create(['doctor_id' => $this->doctor->id, 'brand_name' => 'Napa'])->id,
                'strength' => '500 mg', 'dosage' => '1+0+1', 'duration' => '5 days', 'frequency' => 'Every 12 hours', 'advice' => 'With water',
            ]],
        ];

        $this->post(route('prescriptions.store'), $form(Appointment::factory()->create()->id))->assertSessionHasErrors('appointment_id');
        $this->post(route('prescriptions.store'), $form($visit->id))->assertSessionHasNoErrors();

        $prescription = Prescription::query()->sole();
        $this->assertSame(['A-12345', 'MBBS, FCPS'], [$prescription->doctor_registration_no, $prescription->doctor_qualification]);
        $this->assertSame('Every 12 hours. With water', $prescription->medications()->sole()->advice);
    }

    public function test_the_dashboard_counts_todays_visits_and_the_doctors_own_patients(): void
    {
        Patient::factory()->count(3)->create();
        $this->prescription()->delete();
        $this->prescription();
        Appointment::factory()->create(['doctor_id' => $this->doctor->id, 'patient_id' => $this->patient->id, 'appointment_date' => '2026-12-21', 'status' => 'confirmed', 'created_at' => '2026-12-01']);
        Appointment::factory()->create(['doctor_id' => $this->doctor->id, 'patient_id' => $this->patient->id, 'appointment_date' => '2026-12-25']);

        $this->get(route('dashboard'))->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
            ->where('eprescriptions.totalpatients', 1)
            ->where('eprescriptions.totalprescription', 1)
            ->where('eprescriptions.appointments.todaysappointments', 1)
            ->where('eprescriptions.monthlyPrescribes.original.0.total', 1));
    }

    public function test_reports_can_be_limited_to_dates_and_stay_readable_in_bangla(): void
    {
        $this->prescription(['prescription_number' => 'RX-OLD', 'created_at' => '2026-11-01 10:00:00']);
        $this->prescription(['prescription_number' => 'RX-NEW']);

        $csv = $this->get(route('doctor.reports.export', ['format' => 'csv', 'from' => '2026-12-01', 'to' => '2026-12-31']))->streamedContent();
        $this->assertStringContainsString('RX-NEW', $csv);
        $this->assertStringNotContainsString('RX-OLD', $csv);
        $this->assertSame('application/pdf', $this->get(route('doctor.reports.export', 'pdf'))->headers->get('content-type'));

        $this->patient->update(['name' => 'রহিমা']);
        $this->get(route('doctor.reports.export', 'pdf'))->assertOk()->assertSee('রহিমা')->assertSee('window.print()', false);
        $this->get(route('doctor.reports.export', ['format' => 'csv', 'from' => '2026-12-31', 'to' => '2026-12-01']))->assertSessionHasErrors('to');
    }

    public function test_a_doctor_prints_a_patients_clinical_summary(): void
    {
        PatientMedicalHistory::factory()->create(['patient_id' => $this->patient->id, 'title' => 'Asthma']);
        $this->prescription(['diagnosis' => 'Viral fever']);

        $this->get(route('patients.clinical-summary', $this->patient->id))->assertOk()->assertSee('Asthma')->assertSee('Viral fever')->assertSee('40 years');

        $stranger = User::factory()->create();
        $stranger->assignRole(Role::findOrCreate('Patient', 'web'));
        $this->assertNotSame(200, $this->actingAs($stranger)->get(route('patients.clinical-summary', $this->patient->id))->status());
    }

    public function test_the_code_of_a_deleted_prescription_leads_nowhere(): void
    {
        $prescription = $this->prescription();
        $url = app(PrescriptionQrService::class)->generate($prescription)['verification_url'];
        $token = basename((string) parse_url($url, PHP_URL_PATH));
        $this->get(route('prescriptions.qr.pdf', $token))->assertOk();

        $prescription->delete();

        $this->get(route('prescriptions.verify', $token))->assertNotFound();
        $this->get(route('prescriptions.qr.pdf', $token))->assertNotFound();
    }

    public function test_a_doctor_sees_the_cycle_records_of_their_own_patients_only(): void
    {
        $own = User::factory()->create();
        $this->patient->update(['user_id' => $own->id]);
        $this->prescription();
        MenstrualCycleProfile::query()->create(['user_id' => $own->id, 'cycle_length' => 28, 'period_length' => 5, 'is_active' => true]);
        $other = MenstrualCycleProfile::query()->create(['user_id' => User::factory()->create()->id, 'cycle_length' => 28, 'period_length' => 5, 'is_active' => true]);

        $this->get(route('admin.menstrual-cycle.profiles.index'))
            ->assertInertia(fn (AssertableInertia $page) => $page->has('profiles.data', 1)->where('profiles.data.0.user_id', $own->id));
        $this->get(route('admin.menstrual-cycle.profiles.edit', $other->id))->assertNotFound();
    }

    /**
     * @param  array<string, mixed>  $details
     */
    private function prescription(array $details = []): Prescription
    {
        return Prescription::factory()->create(['patient_id' => $this->patient->id, 'doctor_id' => $this->doctor->id, 'status' => 'issued', ...$details]);
    }
}
