<?php

namespace Tests\Feature;

use App\Models\MedicationLog;
use App\Models\MedicationSchedule;
use App\Models\Patient;
use App\Models\PatientMedication;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class MedicationDoseTrackingTest extends TestCase
{
    use RefreshDatabase;

    private Patient $patient;

    private PatientMedication $medication;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo('2026-12-21 07:00:00');
        $this->patient = Patient::factory()->create(['user_id' => User::factory()->create()->id]);
        $this->medication = $this->patient->medications()->create([
            'medicine_name' => 'Napa',
            'start_date'    => '2026-12-21',
            'status'        => 'active',
        ]);
        $this->actingAs($this->patient->user, 'api');
    }

    public function test_doses_keep_being_created_after_the_first_week(): void
    {
        $this->addSchedule();
        $this->assertSame('2026-12-27 08:00:00', MedicationLog::max('scheduled_at'));

        $this->travelTo('2027-01-10 07:00:00');
        $this->artisan('medications:generate-doses')->assertSuccessful();
        $this->artisan('medications:generate-doses')->assertSuccessful();

        $this->assertSame('2027-01-16 08:00:00', MedicationLog::max('scheduled_at'));
        $this->assertSame(7, MedicationLog::where('scheduled_at', '>=', now())->count());
    }

    public function test_doses_stop_at_the_end_date_and_for_stopped_medicines(): void
    {
        $this->addSchedule(['end_date' => '2026-12-23']);
        $this->assertSame(3, MedicationLog::count());

        $this->putJson("/api/v1/patient/medications/{$this->medication->id}", ['status' => 'paused'])->assertOk();
        $this->artisan('medications:generate-doses');
        $this->assertSame(0, MedicationLog::count());

        $this->putJson("/api/v1/patient/medications/{$this->medication->id}", ['status' => 'active'])->assertOk();
        $this->assertSame(3, MedicationLog::count());
    }

    public function test_changing_the_time_moves_the_doses_to_come(): void
    {
        $schedule = $this->addSchedule();

        $this->putJson("/api/v1/patient/medication-schedules/{$schedule->id}", ['scheduled_time' => '21:30'])->assertOk();

        $this->assertSame(7, MedicationLog::count());
        $this->assertSame('2026-12-21 21:30:00', MedicationLog::min('scheduled_at'));
    }

    public function test_a_sunday_schedule_creates_sunday_doses(): void
    {
        $this->addSchedule(['days_of_week' => [0]]);

        $this->assertSame('2026-12-27 08:00:00', MedicationLog::sole()->scheduled_at->toDateTimeString());
    }

    public function test_a_dose_can_still_be_taken_after_opening_the_dashboard_just_past_its_time(): void
    {
        $this->addSchedule();
        $log = MedicationLog::oldest('scheduled_at')->first();

        $this->travelTo('2026-12-21 08:20:00');
        $this->getJson('/api/v1/patient/medications/dashboard')->assertOk()->assertJsonPath('data.summary.missed', 0);
        $this->postJson("/api/v1/patient/medication-logs/{$log->id}/taken")->assertOk();

        $this->assertSame('taken', $log->fresh()->status);
    }

    public function test_an_unanswered_dose_becomes_missed(): void
    {
        $this->addSchedule();

        $this->travelTo('2026-12-21 10:01:00');
        $this->artisan('medications:send-dose-reminders')->assertSuccessful();

        $this->assertSame('missed', MedicationLog::oldest('scheduled_at')->first()->status);
        $this->assertSame(1, MedicationLog::where('status', 'missed')->count());
    }

    public function test_taking_doses_reduces_the_stock_once_and_counts_half_tablets(): void
    {
        $this->medication->update(['remaining_quantity' => 10]);
        $this->addSchedule(['dose_amount' => 0.5]);
        [$first, $second] = MedicationLog::oldest('scheduled_at')->take(2)->pluck('id');

        $this->postJson("/api/v1/patient/medication-logs/{$first}/taken")->assertOk();
        $this->assertSame(10, $this->medication->fresh()->remaining_quantity);

        $this->postJson("/api/v1/patient/medication-logs/{$second}/taken")->assertOk();
        $this->postJson("/api/v1/patient/medication-logs/{$second}/taken")->assertOk();
        $this->assertSame(9, $this->medication->fresh()->remaining_quantity);
    }

    public function test_the_heatmap_judges_each_day_by_its_own_doses(): void
    {
        $schedule = $this->addSchedule();
        MedicationLog::query()->delete();
        $this->log($schedule, '2026-12-19 08:00:00', 'taken');
        $this->log($schedule, '2026-12-19 20:00:00', 'missed');
        $this->log($schedule, '2026-12-18 08:00:00', 'taken');

        $days = collect($this->getJson('/api/v1/patient/dashboard/heatmap?month=12&year=2026')->assertOk()->json('data.heatmap'))->keyBy('date');

        $this->assertSame('partially_taken', $days['2026-12-19']['status']);
        $this->assertSame('all_taken', $days['2026-12-18']['status']);
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function addSchedule(array $attributes = []): MedicationSchedule
    {
        $id = $this->postJson("/api/v1/patient/medications/{$this->medication->id}/schedules", [
            'scheduled_time' => '08:00',
            'dose_amount'    => 1,
            'dose_unit'      => 'tablet',
            'start_date'     => '2026-12-21',
            ...$attributes,
        ])->assertCreated()->json('data.id');

        return MedicationSchedule::findOrFail($id);
    }

    private function log(MedicationSchedule $schedule, string $at, string $status): void
    {
        MedicationLog::create([
            'patient_id'             => $this->patient->id,
            'patient_medication_id'  => $this->medication->id,
            'medication_schedule_id' => $schedule->id,
            'scheduled_date'         => substr($at, 0, 10),
            'scheduled_at'           => $at,
            'status'                 => $status,
        ]);
    }
}
