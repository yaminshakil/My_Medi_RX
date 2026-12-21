<?php

namespace Tests\Feature\Patient;

use App\Models\Manufacturer;
use App\Models\MedicationLog;
use App\Models\Medicine;
use App\Models\Patient;
use App\Models\Prescription;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use OpenAI\Laravel\Facades\OpenAI;
use OpenAI\Responses\Responses\CreateResponse;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class MedicineEntryTest extends TestCase
{
    use RefreshDatabase;

    private const PHOTO_URL = '/api/v1/patient/medications/scan/ocr';

    private Patient $patient;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo('2026-12-21 10:00:00');
        $user = User::factory()->create();
        $this->patient = Patient::factory()->create(['user_id' => $user->id, 'name' => 'Rahim Uddin']);
        $this->actingAs($user, 'api');
    }

    public function test_a_medicine_typed_by_hand_is_saved_with_its_times_and_doses(): void
    {
        $this->postJson('/api/v1/patient/medications', [
            'medicine_name'  => 'Napa',
            'start_date'     => '2026-12-21',
            'end_date'       => '2026-12-22',
            'total_quantity' => 10,
            'schedules'      => [['time' => '08:00', 'dose_amount' => 1], ['time' => '20:00', 'dose_amount' => 0.5]],
        ])->assertCreated()->assertJsonCount(2, 'data.schedules')->assertJsonPath('data.remaining_quantity', 10);

        // Today's morning dose has already passed.
        $this->assertSame(3, $this->patient->medicationLogs()->count());
    }

    public function test_a_photo_is_read_into_suggestions_and_nothing_is_saved(): void
    {
        config(['openai.api_key' => 'test']);
        $this->answer([
            ['medicine_name' => 'Napa', 'strength' => '500 mg', 'dosage' => '1+0+1', 'duration' => '7 days', 'instructions' => 'after meal', 'unclear' => false],
            ['medicine_name' => '', 'strength' => null, 'dosage' => null, 'duration' => null, 'instructions' => null, 'unclear' => true],
        ]);

        $this->postJson(self::PHOTO_URL, ['prescription_image' => UploadedFile::fake()->image('rx.jpg')])
            ->assertOk()
            ->assertJsonCount(1, 'data.medicines')
            ->assertJsonPath('data.medicines.0.medicine_name', 'Napa')
            ->assertJsonPath('data.medicines.0.end_date', '2026-12-27')
            ->assertJsonPath('data.medicines.0.schedules.1.time', '20:00');

        $this->assertDatabaseCount('patient_medications', 0);
    }

    public function test_an_unreadable_photo_and_a_missing_key_are_explained(): void
    {
        config(['openai.api_key' => null]);
        $this->postJson(self::PHOTO_URL, ['prescription_image' => UploadedFile::fake()->image('rx.jpg')])->assertStatus(503)->assertJsonPath('ocr_configured', false);

        config(['openai.api_key' => 'test']);
        $this->answer([]);
        $this->postJson(self::PHOTO_URL, ['prescription_image' => UploadedFile::fake()->image('rx.jpg')])->assertUnprocessable();
        $this->postJson(self::PHOTO_URL, ['prescription_image' => UploadedFile::fake()->create('rx.pdf', 10, 'application/pdf')])->assertJsonValidationErrors('prescription_image');
    }

    public function test_the_streak_survives_open_doses_and_ends_with_a_missed_one(): void
    {
        foreach (['2026-12-15' => 'taken', '2026-12-16' => 'taken', '2026-12-17' => 'taken', '2026-12-18' => 'missed', '2026-12-19' => 'taken', '2026-12-20' => 'taken', '2026-12-21' => 'upcoming'] as $day => $status) {
            $this->dose($day, $status);
        }

        $this->getJson('/api/v1/patient/medications/adherence/streaks')
            ->assertOk()
            ->assertExactJson(['current_streak_days' => 2, 'longest_streak_days' => 3]);
    }

    public function test_a_dose_taken_ahead_of_time_counts_at_once(): void
    {
        $this->travelTo('2026-12-21 07:00:00');
        $this->dose('2026-12-21', 'taken');
        $this->patient->user->assignRole(Role::findOrCreate('Patient', 'web'));

        $this->getJson('/api/v1/patient/medications/adherence/streaks')->assertJsonPath('current_streak_days', 1);
        $this->actingAs($this->patient->user, 'web')->getJson('/patient/data/adherence')->assertJsonPath('taken', 1);
        $this->actingAs($this->patient->user, 'web')->getJson('/patient/data/adherence/month?month=12&year=2026')
            ->assertJsonPath('data.heatmap.20.consistency', 1);
    }

    public function test_the_health_report_holds_prescriptions_medicines_and_doses(): void
    {
        $this->dose('2026-12-20', 'taken');
        $prescription = Prescription::factory()->create(['patient_id' => $this->patient->id, 'status' => 'issued', 'diagnosis' => 'Seasonal fever']);
        $manufacturer = Manufacturer::query()->create(['company_name' => 'Beximco', 'doctor_id' => $prescription->doctor_id]);
        $medicine = Medicine::query()->create(['brand_name' => 'Azith', 'generic_name' => 'Azithromycin', 'strength' => '500 mg', 'type' => 'Tablet', 'manufacturer_id' => $manufacturer->id, 'doctor_id' => $prescription->doctor_id]);
        $prescription->medications()->create(['medicine_id' => $medicine->id, 'type' => 'Tablet', 'strength' => '500 mg', 'dosage' => '1+0+0', 'duration' => '3 days', 'meal_time' => 'After Meal']);
        Prescription::factory()->create(['patient_id' => $this->patient->id, 'status' => 'draft', 'diagnosis' => 'Not final']);
        Role::firstOrCreate(['name' => 'Patient', 'guard_name' => 'web']);
        $this->patient->user->assignRole(Role::findByName('Patient', 'web'));
        $this->actingAs($this->patient->user, 'web');

        $this->get('/patient/data/report?format=print')
            ->assertOk()
            ->assertSeeInOrder(['Rahim Uddin', 'Seasonal fever', 'Azith', 'Napa', '20 Dec 2026, 08:00 AM', 'Taken'])
            ->assertDontSee('Not final');
        $this->assertStringStartsWith('%PDF', $this->get('/patient/data/report')->assertOk()->assertHeader('content-type', 'application/pdf')->getContent());
        $this->get('/patient/data/report?format=print&from=2026-12-21')->assertDontSee('20 Dec 2026, 08:00 AM');
    }

    /**
     * @param  list<array<string, mixed>>  $medicines
     */
    private function answer(array $medicines): void
    {
        $text = json_encode(['medicines' => $medicines]);

        // The library's sample answer has its message second.
        OpenAI::fake([CreateResponse::fake(['output' => [1 => ['content' => [['text' => $text]]]]])]);
    }

    private function dose(string $day, string $status): void
    {
        $medicine = $this->patient->medications()->firstOrCreate(['medicine_name' => 'Napa'], ['source' => 'manual', 'start_date' => '2026-12-01', 'status' => 'active']);
        $schedule = $medicine->schedules()->firstOrCreate(['scheduled_time' => '08:00'], ['dose_amount' => 1, 'dose_unit' => 'tablet', 'start_date' => '2026-12-01', 'is_active' => true]);
        MedicationLog::query()->create([
            'patient_id'             => $this->patient->id,
            'patient_medication_id'  => $medicine->id,
            'medication_schedule_id' => $schedule->id,
            'scheduled_date'         => $day,
            'scheduled_at'           => "{$day} 08:00:00",
            'status'                 => $status,
        ]);
    }
}
