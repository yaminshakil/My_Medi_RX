<?php

namespace Tests\Feature\Patient;

use App\Jobs\SendFirebasePushNotification;
use App\Models\MedicationLog;
use App\Models\Patient;
use App\Models\PatientMedication;
use App\Models\Prescription;
use App\Models\User;
use App\Notifications\PatientReminderNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class PatientCompletionTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    private Patient $patient;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo('2026-12-21 07:00:00');
        $this->user = User::factory()->create();
        $this->user->assignRole(Role::findOrCreate('Patient', 'web'));
        $this->patient = Patient::factory()->create(['user_id' => $this->user->id]);
        $this->actingAs($this->user, 'api');
    }

    public function test_a_finished_medicine_closes_itself_and_asks_for_no_refill(): void
    {
        Notification::fake();
        $finished = $this->medicine(['end_date' => '2026-12-20', 'remaining_quantity' => 0, 'refill_threshold' => 5]);
        $lastDay = $this->medicine(['end_date' => '2026-12-21']);

        $this->artisan('patients:send-care-reminders')->assertSuccessful();
        Notification::assertNotSentTo($this->user, PatientReminderNotification::class);

        $this->artisan('medications:generate-doses')->assertSuccessful();
        $this->assertSame('completed', $finished->fresh()->status);
        $this->assertSame('active', $lastDay->fresh()->status);
    }

    public function test_continuing_a_finished_medicine_brings_its_doses_back(): void
    {
        $medicine = $this->medicine(['end_date' => '2026-12-20', 'status' => 'completed']);

        $this->putJson("/api/v1/patient/medications/{$medicine->id}", ['medicine_name' => 'Napa Extra', 'end_date' => '2026-12-23'])
            ->assertOk()->assertJsonPath('data.end_date', '2026-12-23')->assertJsonPath('data.status', 'active');

        $this->assertSame(['2026-12-21', '2026-12-22', '2026-12-23'], MedicationLog::query()->orderBy('scheduled_at')->get()->map(fn (MedicationLog $log): string => $log->scheduled_at->toDateString())->all());
        $this->putJson("/api/v1/patient/medications/{$medicine->id}", ['end_date' => '2026-11-01'])->assertJsonValidationErrors('end_date');
    }

    public function test_a_day_skipped_on_purpose_is_not_a_missed_day(): void
    {
        $medicine = $this->medicine();
        MedicationLog::query()->create([
            'patient_id'     => $this->patient->id, 'patient_medication_id' => $medicine->id, 'medication_schedule_id' => $medicine->schedules()->sole()->id,
            'scheduled_date' => '2026-12-19', 'scheduled_at' => '2026-12-19 08:00:00', 'status' => 'skipped',
        ]);

        $this->getJson('/api/v1/patient/dashboard/heatmap?month=12&year=2026')->assertOk()
            ->assertJsonPath('data.heatmap.18.status', 'skipped')->assertJsonPath('data.heatmap.18.consistency', null);
    }

    public function test_a_backup_holds_the_profile_and_prescriptions_and_can_be_downloaded(): void
    {
        $this->patient->update(['address' => 'Dhanmondi', 'city' => 'Dhaka']);
        Prescription::factory()->create(['patient_id' => $this->patient->id, 'status' => 'issued', 'prescription_number' => 'RX-77']);
        $id = $this->postJson('/api/v1/patient/backups')->assertCreated()->assertJsonPath('data.summary.prescriptions', 1)->json('data.id');

        $this->patient->update(['address' => null, 'city' => 'Khulna']);
        $this->postJson("/api/v1/patient/backups/{$id}/restore")->assertOk()->assertJsonPath('data.profile', 1);
        $this->assertSame(['Dhanmondi', 'Khulna'], [$this->patient->fresh()->address, $this->patient->fresh()->city]);

        $this->getJson("/api/v1/patient/backups/{$id}/download")->assertOk()->assertDownload()->assertJsonPath('prescriptions.0.number', 'RX-77');
        $stranger = User::factory()->create();
        Patient::factory()->create(['user_id' => $stranger->id]);
        $this->actingAs($stranger, 'api')->getJson("/api/v1/patient/backups/{$id}/download")->assertNotFound();
    }

    public function test_saving_in_the_app_sends_no_push_and_signing_out_forgets_the_phone(): void
    {
        Queue::fake();
        $token = auth('api')->login($this->user);
        $this->withToken($token)->postJson('/api/v1/auth/device-token', ['token' => 'phone-one', 'platform' => 'android'])->assertSuccessful();
        $this->withToken($token)->postJson('/api/v1/auth/device-token', ['token' => 'phone-two', 'platform' => 'android'])->assertSuccessful();
        $this->withToken($token)->postJson('/api/v1/patient/backups')->assertCreated();
        Queue::assertNotPushed(SendFirebasePushNotification::class);

        $this->withToken($token)->postJson('/api/v1/auth/logout', ['device_token' => 'phone-one'])->assertOk();
        $this->assertSame(['phone-two'], $this->user->firebaseDeviceTokens()->get()->pluck('token')->all());
    }

    public function test_the_website_shows_a_bangla_report_as_a_page_to_print(): void
    {
        $this->actingAs($this->user, 'web');
        $this->assertSame('application/pdf', $this->get(route('patient.care.data.report'))->assertOk()->headers->get('content-type'));

        $this->patient->update(['name' => 'রহিমা']);
        $this->get(route('patient.care.data.report'))->assertOk()->assertSee('রহিমা');
    }

    /**
     * @param  array<string, mixed>  $details
     */
    private function medicine(array $details = []): PatientMedication
    {
        $medicine = $this->patient->medications()->create(['medicine_name' => 'Napa', 'source' => 'manual', 'start_date' => '2026-12-01', 'status' => 'active', ...$details]);
        $medicine->schedules()->create([
            'scheduled_time' => '08:00', 'dose_amount' => 1, 'dose_unit' => 'tablet', 'start_date' => '2026-12-01', 'end_date' => $details['end_date'] ?? null, 'is_active' => true,
        ]);

        return $medicine;
    }
}
