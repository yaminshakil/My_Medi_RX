<?php

namespace Tests\Feature;

use App\Models\Manufacturer;
use App\Models\Medicine;
use App\Models\Patient;
use App\Models\Prescription;
use App\Models\PrescriptionQrCode;
use App\Models\User;
use App\Services\Eprescriptions\PrescriptionQrService;
use App\Services\Patients\DosagePlan;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\TestWith;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class PrescriptionQrImportTest extends TestCase
{
    use RefreshDatabase;

    private Patient $patient;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo('2026-12-21 10:00:00');
        $this->patient = $this->patientWithAccount();
    }

    public function test_scanning_the_generated_code_adds_the_medicines_with_their_dose_times(): void
    {
        $prescription = $this->prescriptionFor($this->patient, '1+0+1', '7 days');
        $link = app(PrescriptionQrService::class)->generate($prescription)['verification_url'];

        $this->scan($link)
            ->assertCreated()
            ->assertJsonPath('data.added', 1)
            ->assertJsonPath('data.needs_schedule', []);

        $medication = $this->patient->medications()->sole();
        $this->assertSame('Napa', $medication->medicine_name);
        $this->assertSame('2026-12-27', $medication->end_date->toDateString());
        $this->assertSame(['08:00', '20:00'], $medication->schedules->map(fn ($schedule) => substr($schedule->scheduled_time, 0, 5))->all());
        // This morning's dose has passed, so the first one is tonight.
        $this->assertSame('2026-12-21 20:00:00', $medication->logs()->min('scheduled_at'));
        $this->assertSame(13, $medication->logs()->count());
    }

    public function test_opening_the_code_with_the_phone_camera_leads_a_patient_to_their_medicines(): void
    {
        $token = $this->tokenFor($this->prescriptionFor($this->patient));
        $this->patient->user->assignRole(Role::findOrCreate('Patient', 'web'));

        $this->actingAs($this->patient->user)
            ->get("/prescriptions/verify/{$token}")
            ->assertRedirect(route('patient.care.medicines', ['scan' => $token]));
    }

    public function test_scanning_twice_does_not_add_the_medicines_twice(): void
    {
        $token = $this->tokenFor($this->prescriptionFor($this->patient));

        $this->scan($token)->assertCreated();
        $this->scan($token)->assertOk()->assertJsonPath('data.added', 0);

        $this->assertSame(1, $this->patient->medications()->count());
    }

    public function test_a_patient_cannot_import_a_prescription_that_belongs_to_another_account(): void
    {
        $token = $this->tokenFor($this->prescriptionFor($this->patientWithAccount()));

        $this->scan($token)->assertForbidden();

        $this->assertDatabaseCount('patient_medications', 0);
    }

    public function test_a_prescription_without_an_account_can_be_held_by_only_one_patient(): void
    {
        $token = $this->tokenFor($this->prescriptionFor(Patient::factory()->create(['user_id' => null])));
        $other = $this->patientWithAccount();

        $this->scan($token)->assertCreated();
        $this->scan($token, $other)->assertConflict();

        $this->assertSame(0, $other->medications()->count());
    }

    public function test_the_named_patient_takes_the_prescription_back_from_an_earlier_scan(): void
    {
        $named = Patient::factory()->create(['user_id' => null]);
        $token = $this->tokenFor($this->prescriptionFor($named));
        $this->scan($token)->assertSuccessful();
        $named->update(['user_id' => User::factory()->create()->id]);

        $this->scan($token, $named)->assertSuccessful();

        $this->assertSame(0, $this->patient->medications()->count());
        $this->assertSame(1, $named->medications()->count());
    }

    public function test_revoked_expired_unknown_and_cancelled_codes_are_refused(): void
    {
        $revoked = $this->tokenFor($this->prescriptionFor($this->patient), ['revoked_at' => now()]);
        $expired = $this->tokenFor($this->prescriptionFor($this->patient), ['expires_at' => now()->subDay()]);
        $cancelled = $this->prescriptionFor($this->patient);
        $cancelled->update(['status' => 'cancelled']);

        foreach ([$revoked, $expired, $this->tokenFor($cancelled), fake()->uuid(), 'not a code'] as $scanned) {
            $this->scan($scanned)->assertUnprocessable();
        }

        $this->assertDatabaseCount('patient_medications', 0);
    }

    public function test_a_finished_course_is_added_without_new_doses(): void
    {
        $prescription = $this->prescriptionFor($this->patient, '1+0+1', '7 days');
        $prescription->forceFill(['created_at' => now()->subDays(10)])->save();

        $this->scan($this->tokenFor($prescription))->assertCreated();

        $this->assertSame('completed', $this->patient->medications()->sole()->status);
        $this->assertDatabaseCount('medication_logs', 0);
    }

    #[TestWith(['As needed', '7 days'])]
    #[TestWith(['1+0+1', 'As directed'])]
    public function test_an_unclear_dosage_is_left_for_the_patient_to_schedule(string $dosage, string $duration): void
    {
        $response = $this->scan($this->tokenFor($this->prescriptionFor($this->patient, $dosage, $duration)));

        $response->assertCreated()
            ->assertJsonPath('data.needs_schedule', [$this->patient->medications()->sole()->id]);

        $this->assertDatabaseCount('medication_schedules', 0);
    }

    /**
     * @param  array<string, float>  $expected
     */
    #[TestWith(['1+1+1', ['08:00' => 1.0, '14:00' => 1.0, '20:00' => 1.0]])]
    #[TestWith(['১+০+১', ['08:00' => 1.0, '20:00' => 1.0]])]
    #[TestWith(['1/2 + 0 + 0.5', ['08:00' => 0.5, '20:00' => 0.5]])]
    #[TestWith(['1+1+1+1', ['08:00' => 1.0, '13:00' => 1.0, '18:00' => 1.0, '22:00' => 1.0]])]
    #[TestWith(['1+1+1+1+1', []])]
    #[TestWith(['500 mg', []])]
    public function test_it_reads_how_doctors_write_a_dosage(string $written, array $expected): void
    {
        $this->assertSame($expected, array_column(DosagePlan::doses($written), 'amount', 'time'));
    }

    #[TestWith(['7 Days', 7])]
    #[TestWith(['2 weeks', 14])]
    #[TestWith(['৭ দিন', 7])]
    #[TestWith(['5-7 days', 7])]
    #[TestWith(['Continue', null])]
    public function test_it_reads_how_doctors_write_a_duration(string $written, ?int $expected): void
    {
        $this->assertSame($expected, DosagePlan::days($written));
    }

    private function scan(string $scanned, ?Patient $patient = null): TestResponse
    {
        return $this->actingAs(($patient ?? $this->patient)->user, 'api')
            ->postJson('/api/v1/patient/medications/scan/qr', ['qr_token' => $scanned]);
    }

    private function patientWithAccount(): Patient
    {
        return Patient::factory()->create(['user_id' => User::factory()->create()->id]);
    }

    private function prescriptionFor(Patient $patient, string $dosage = '1+0+1', string $duration = '7 days'): Prescription
    {
        $prescription = Prescription::factory()->create(['patient_id' => $patient->id, 'status' => 'issued']);
        $manufacturer = Manufacturer::query()->firstOrCreate(['company_name' => 'Beximco'], ['doctor_id' => $prescription->doctor_id]);
        $medicine = Medicine::query()->firstOrCreate(['brand_name' => 'Napa'], [
            'generic_name'    => 'Paracetamol',
            'strength'        => '500 mg',
            'type'            => 'Tablet',
            'manufacturer_id' => $manufacturer->id,
            'doctor_id'       => $prescription->doctor_id,
        ]);
        $prescription->medications()->create([
            'medicine_id' => $medicine->id,
            'type'        => 'Tablet',
            'strength'    => '500 mg',
            'dosage'      => $dosage,
            'duration'    => $duration,
            'meal_time'   => 'After Meal',
        ]);

        return $prescription;
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function tokenFor(Prescription $prescription, array $attributes = []): string
    {
        return PrescriptionQrCode::query()->create([
            'prescription_id'  => $prescription->id,
            'token'            => fake()->uuid(),
            'verification_url' => 'https://example.com',
            'qr_code'          => 'data:',
            'expires_at'       => now()->addYear(),
            ...$attributes,
        ])->token;
    }
}
