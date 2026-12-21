<?php

namespace Tests\Feature\Patient;

use App\Models\Patient;
use App\Models\User;
use App\Models\VaccinationRecord;
use App\Models\VaccinationSchedule;
use App\Models\Vaccine;
use App\Notifications\PatientReminderNotification;
use Database\Seeders\NationalVaccinationScheduleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class ImmunizationPlanTest extends TestCase
{
    use RefreshDatabase;

    private const URL = '/api/v1/patient/immunizations';

    private User $user;

    private Patient $patient;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo('2026-12-21 10:00:00');
        $this->seed(NationalVaccinationScheduleSeeder::class);
        $this->user = User::factory()->create();
        $this->patient = Patient::factory()->create(['user_id' => $this->user->id, 'date_of_birth' => '1990-05-10', 'gender' => 'male']);
        $this->actingAs($this->user, 'api');
    }

    public function test_a_newborn_gets_the_whole_national_plan(): void
    {
        $this->addChild('2026-12-21')->assertCreated();

        $dates = $this->dates();
        $this->assertSame('2026-12-21', $dates['BCG-1']);
        $this->assertSame('2026-12-21', $dates['OPV0-1']);
        $this->assertSame('2027-02-01', $dates['PENTA-1']);
        $this->assertSame('2027-03-01', $dates['PENTA-2']);
        $this->assertSame('2027-03-29', $dates['PENTA-3']);
        $this->assertSame('2027-03-29', $dates['IPV-2']);
        // Never before nine and fifteen full months.
        $this->assertGreaterThanOrEqual('2027-09-21', $dates['MR-1']);
        $this->assertGreaterThanOrEqual('2028-03-21', $dates['MR-2']);
        $this->assertArrayHasKey('TCV-1', $dates);
        $this->assertGreaterThanOrEqual('2036-12-21', $dates['HPV-1']);
        $this->assertArrayNotHasKey('TD-1', $dates);
        $this->assertCount(17, $dates);
    }

    public function test_an_older_child_sees_late_doses_as_overdue_and_no_birth_dose(): void
    {
        $this->addChild('2026-06-21', 'male')->assertCreated();

        $records = collect($this->getJson(self::URL)->assertOk()->json('data.people.1.records'))->keyBy(fn (array $record): string => "{$record['code']}-{$record['dose_number']}");
        $this->assertFalse($records->has('OPV0-1'));
        $this->assertFalse($records->has('HPV-1'));
        $this->assertSame('overdue', $records['PENTA-1']['status']);
        $this->assertSame('scheduled', $records['MR-1']['status']);
    }

    public function test_a_late_dose_moves_the_following_ones(): void
    {
        $this->addChild('2026-10-01', 'male');
        $first = $this->record('PENTA', 1);

        $this->postJson(self::URL."/{$first->id}/complete", ['given_on' => '2026-12-20'])->assertOk();

        $this->assertSame('2027-01-17', $this->record('PENTA', 2)->scheduled_date->toDateString());
        $this->assertSame('2027-02-14', $this->record('PENTA', 3)->scheduled_date->toDateString());
        $this->postJson(self::URL."/{$first->id}/complete", ['given_on' => '2027-01-01'])->assertUnprocessable();
    }

    public function test_a_woman_gets_the_five_tetanus_doses_from_today(): void
    {
        $this->patient->update(['gender' => 'female']);

        $this->postJson(self::URL.'/plan')->assertOk()->assertJsonPath('data.added', 5);
        $this->postJson(self::URL.'/plan')->assertOk()->assertJsonPath('data.added', 0);

        $dates = $this->dates();
        $this->assertSame('2026-12-21', $dates['TD-1']);
        $this->assertSame('2027-01-18', $dates['TD-2']);
        $this->assertSame('2027-07-20', $dates['TD-3']);
    }

    public function test_the_yearly_flu_vaccine_is_planned_again_for_next_year(): void
    {
        $flu = Vaccine::query()->where('code', 'FLU')->firstOrFail();
        $this->postJson(self::URL.'/optional', ['vaccine_id' => $flu->id, 'start_date' => '2026-12-21'])->assertOk();

        $this->postJson(self::URL."/{$this->record('FLU', 1)->id}/complete", ['given_on' => '2026-12-21'])->assertOk();

        $this->assertSame('2027-12-21', $this->record('FLU', 2)->scheduled_date->toDateString());
    }

    public function test_only_optional_adult_vaccines_can_be_added_by_hand(): void
    {
        $bcg = Vaccine::query()->where('code', 'BCG')->firstOrFail();

        $this->postJson(self::URL.'/optional', ['vaccine_id' => $bcg->id, 'start_date' => '2026-12-21'])->assertUnprocessable();
    }

    public function test_a_reminder_names_the_child(): void
    {
        Notification::fake();
        $this->addChild('2026-12-20', 'male');
        VaccinationRecord::query()->update(['scheduled_date' => '2027-01-30']);
        $this->record('PENTA', 1)->update(['scheduled_date' => '2026-12-22']);

        $this->artisan('patients:send-care-reminders');

        Notification::assertSentTo($this->user, PatientReminderNotification::class, fn ($notification): bool => $notification->message === 'Pentavalent vaccine, dose 1, is due tomorrow for Ayesha.');
    }

    public function test_another_patient_cannot_touch_the_plan(): void
    {
        $childId = $this->addChild('2026-12-21')->json('data.id');
        $record = $this->record('BCG', 1);
        $stranger = User::factory()->create();
        Patient::factory()->create(['user_id' => $stranger->id]);
        $this->actingAs($stranger, 'api');

        $this->postJson(self::URL."/{$record->id}/complete", ['given_on' => '2026-12-21'])->assertNotFound();
        $this->deleteJson(self::URL."/children/{$childId}")->assertNotFound();
        $this->postJson(self::URL.'/plan', ['child_id' => $childId])->assertNotFound();
        $this->assertSame('scheduled', $record->fresh()->status);
    }

    public function test_the_seeder_can_run_again_and_keeps_staff_changes(): void
    {
        VaccinationSchedule::query()->where('recommended_age_days', 276)->update(['recommended_age_days' => 280]);
        $count = VaccinationSchedule::query()->count();

        $this->seed(NationalVaccinationScheduleSeeder::class);

        $this->assertSame($count, VaccinationSchedule::query()->count());
        $this->assertDatabaseHas('vaccination_schedules', ['recommended_age_days' => 280]);
    }

    public function test_only_staff_can_change_the_timetable(): void
    {
        foreach (['Admin', 'Patient'] as $role) {
            Role::firstOrCreate(['name' => $role, 'guard_name' => 'web']);
        }
        $schedule = VaccinationSchedule::query()->firstOrFail();
        $this->user->syncRoles(Role::findByName('Patient', 'web'));

        $this->deleteJson("/api/v1/patient/vaccination-schedules/{$schedule->id}")->assertForbidden();
        $this->getJson('/api/v1/patient/vaccination-schedules')->assertOk();
        $this->actingAs($this->user, 'web')->delete("/vaccination-schedules/{$schedule->id}")->assertRedirect(route('dashboard'));
        $this->assertModelExists($schedule);

        $admin = User::factory()->create();
        $admin->assignRole(Role::findByName('Admin', 'web'));
        $this->actingAs($admin, 'web')->get('/vaccination-schedules')->assertOk();
    }

    private function addChild(string $bornOn, string $gender = 'female')
    {
        return $this->postJson(self::URL.'/children', ['name' => 'Ayesha', 'date_of_birth' => $bornOn, 'gender' => $gender]);
    }

    /**
     * @return array<string, string>
     */
    private function dates(): array
    {
        return VaccinationRecord::query()->with('vaccine')->get()
            ->mapWithKeys(fn (VaccinationRecord $record): array => ["{$record->vaccine->code}-{$record->dose_number}" => $record->scheduled_date->toDateString()])
            ->all();
    }

    private function record(string $code, int $dose): VaccinationRecord
    {
        return VaccinationRecord::query()->whereRelation('vaccine', 'code', $code)->where('dose_number', $dose)->firstOrFail();
    }
}
