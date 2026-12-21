<?php

namespace Tests\Feature;

use App\Jobs\SendFirebasePushNotification;
use App\Models\FirebaseDeviceToken;
use App\Models\MedicationLog;
use App\Models\Patient;
use App\Models\PatientMedication;
use App\Models\User;
use App\Models\Vaccine;
use App\Notifications\PatientReminderNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class PatientReminderTest extends TestCase
{
    use RefreshDatabase;

    private Patient $patient;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo('2026-12-21 08:00:00');
        Notification::fake();
        Queue::fake([SendFirebasePushNotification::class]);
        $this->patient = Patient::factory()->create(['user_id' => User::factory()->create()->id]);
    }

    public function test_a_due_dose_is_announced_once_in_the_app_and_on_the_phone(): void
    {
        FirebaseDeviceToken::create(['user_id' => $this->patient->user_id, 'token' => 'device', 'token_hash' => hash('sha256', 'device')]);
        $this->dose('2026-12-21 08:00:00');
        $this->dose('2026-12-21 20:00:00');

        $this->artisan('medications:send-dose-reminders');
        $this->artisan('medications:send-dose-reminders');

        Notification::assertSentToTimes($this->patient->user, PatientReminderNotification::class, 1);
        Notification::assertSentTo($this->patient->user, PatientReminderNotification::class, fn ($notification, array $channels): bool => $channels === ['database']
            && $notification->type === 'medication_reminder'
            && $notification->message === 'Take Napa 500 mg (1 tablet).');
        Queue::assertPushed(SendFirebasePushNotification::class, 1);
    }

    public function test_a_snoozed_dose_is_announced_again_when_the_snooze_ends(): void
    {
        $dose = $this->dose('2026-12-21 08:00:00');
        $this->artisan('medications:send-dose-reminders');
        $this->actingAs($this->patient->user, 'api')
            ->postJson("/api/v1/patient/medication-logs/{$dose->id}/snooze", ['minutes' => 10])
            ->assertOk();
        Notification::fake();

        $this->travelTo('2026-12-21 08:05:00');
        $this->artisan('medications:send-dose-reminders');
        Notification::assertNothingSent();

        $this->travelTo('2026-12-21 08:10:00');
        $this->artisan('medications:send-dose-reminders');
        Notification::assertSentToTimes($this->patient->user, PatientReminderNotification::class, 1);
    }

    public function test_taken_paused_and_long_past_doses_and_blocked_accounts_get_no_reminder(): void
    {
        $this->dose('2026-12-21 08:00:00')->update(['status' => 'taken']);
        $this->dose('2026-12-21 07:00:00');
        $this->dose('2026-12-21 08:00:00', ['status' => 'paused']);
        $this->artisan('medications:send-dose-reminders');

        $this->dose('2026-12-21 08:00:00');
        $this->patient->user->update(['status' => 'suspended']);
        $this->artisan('medications:send-dose-reminders');

        Notification::assertNothingSent();
    }

    public function test_a_low_medicine_is_announced_every_three_days_until_it_is_refilled(): void
    {
        $medication = $this->medication(['remaining_quantity' => 4, 'refill_threshold' => 5]);
        $this->medication(['remaining_quantity' => 6, 'refill_threshold' => 5]);

        foreach (['2026-12-21', '2026-12-22', '2026-12-24'] as $day) {
            $this->travelTo("{$day} 09:00:00");
            $this->artisan('patients:send-care-reminders');
        }

        Notification::assertSentToTimes($this->patient->user, PatientReminderNotification::class, 2);
        Notification::assertSentTo($this->patient->user, PatientReminderNotification::class, fn ($notification, array $channels): bool => $channels === ['database', 'mail']
            && $notification->message === 'You have 4 left of Napa. Please refill it soon.');

        $this->actingAs($this->patient->user, 'api')
            ->postJson("/api/v1/patient/medications/{$medication->id}/refill", ['quantity' => 30])
            ->assertOk();
        Notification::fake();
        $this->travelTo('2026-12-28 09:00:00');
        $this->artisan('patients:send-care-reminders');
        Notification::assertNothingSent();
    }

    public function test_a_vaccination_is_announced_a_week_before_the_day_before_and_on_the_day(): void
    {
        $vaccine = Vaccine::query()->create(['name' => 'Hepatitis B', 'is_active' => true]);
        $this->patient->vaccinationRecords()->create(['vaccine_id' => $vaccine->id, 'dose_number' => 2, 'scheduled_date' => '2026-12-28', 'status' => 'scheduled']);
        $this->patient->vaccinationRecords()->create(['vaccine_id' => $vaccine->id, 'dose_number' => 1, 'scheduled_date' => '2026-12-28', 'status' => 'completed']);

        foreach (range(21, 29) as $day) {
            $this->travelTo("2026-12-{$day} 09:00:00");
            $this->artisan('patients:send-care-reminders');
            $this->artisan('patients:send-care-reminders');
        }

        $messages = Notification::sent($this->patient->user, PatientReminderNotification::class)->pluck('message')->all();
        $this->assertSame([
            'Hepatitis B vaccine, dose 2, is due on 28 December 2026.',
            'Hepatitis B vaccine, dose 2, is due tomorrow.',
            'Hepatitis B vaccine, dose 2, is due today.',
        ], $messages);
    }

    public function test_reminders_are_not_emailed_to_an_unverified_address(): void
    {
        $this->patient->user->forceFill(['email_verified_at' => null])->save();
        $this->medication(['remaining_quantity' => 0]);

        $this->artisan('patients:send-care-reminders');

        Notification::assertSentTo($this->patient->user, PatientReminderNotification::class, fn ($notification, array $channels): bool => $channels === ['database']);
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function medication(array $attributes = []): PatientMedication
    {
        return $this->patient->medications()->create([
            'medicine_name' => 'Napa',
            'strength'      => '500 mg',
            'start_date'    => '2026-12-20',
            'status'        => 'active',
            ...$attributes,
        ]);
    }

    /**
     * @param  array<string, mixed>  $medication
     */
    private function dose(string $at, array $medication = []): MedicationLog
    {
        $medication = $this->medication($medication);
        $schedule = $medication->schedules()->create([
            'scheduled_time' => substr($at, 11, 5),
            'dose_amount'    => 1,
            'dose_unit'      => 'tablet',
            'start_date'     => '2026-12-20',
            'is_active'      => true,
        ]);

        return MedicationLog::create([
            'patient_id'             => $this->patient->id,
            'patient_medication_id'  => $medication->id,
            'medication_schedule_id' => $schedule->id,
            'scheduled_date'         => substr($at, 0, 10),
            'scheduled_at'           => $at,
            'status'                 => 'upcoming',
        ]);
    }
}
