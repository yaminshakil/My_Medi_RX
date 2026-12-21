<?php

namespace Tests\Feature\Patient;

use App\Models\MedicationLog;
use App\Models\Patient;
use App\Models\PatientBackup;
use App\Models\PatientMedication;
use App\Models\User;
use App\Models\VaccinationRecord;
use Database\Seeders\NationalVaccinationScheduleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PatientBackupTest extends TestCase
{
    use RefreshDatabase;

    private const URL = '/api/v1/patient/backups';

    private Patient $patient;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo('2026-12-21 10:00:00');
        $user = User::factory()->create();
        $this->patient = Patient::factory()->create(['user_id' => $user->id]);
        $this->actingAs($user, 'api');
    }

    public function test_a_backup_is_encrypted_and_brings_back_deleted_records(): void
    {
        $this->seed(NationalVaccinationScheduleSeeder::class);
        $medicine = $this->medicine('Napa', takenOn: '2026-12-20');
        $this->postJson('/api/v1/patient/immunizations/children', ['name' => 'Ayesha', 'date_of_birth' => '2026-12-01', 'gender' => 'female'])->assertCreated();
        $vaccinations = VaccinationRecord::query()->count();

        $id = $this->postJson(self::URL)->assertCreated()
            ->assertJsonPath('data.summary.medicines', 1)
            ->assertJsonMissingPath('data.payload')
            ->json('data.id');
        $this->assertStringNotContainsString('Napa', PatientBackup::query()->findOrFail($id)->getRawOriginal('payload'));

        MedicationLog::query()->delete();
        $medicine->schedules()->delete();
        $medicine->forceDelete();
        VaccinationRecord::query()->forceDelete();
        $this->patient->children()->delete();

        $this->postJson(self::URL."/{$id}/restore")->assertOk()->assertJsonPath('data.medicines', 1)->assertJsonPath('data.doses', 1);

        $restored = $this->patient->medications()->sole();
        $this->assertSame('Napa', $restored->medicine_name);
        $this->assertCount(1, $restored->schedules);
        $this->assertSame('taken', $restored->logs()->whereDate('scheduled_date', '2026-12-20')->sole()->status);
        $this->assertTrue($restored->logs()->where('status', 'upcoming')->exists());
        $this->assertSame($vaccinations, VaccinationRecord::query()->where('patient_child_id', $this->patient->children()->sole()->id)->count());
    }

    public function test_restoring_keeps_what_was_recorded_after_the_backup(): void
    {
        $medicine = $this->medicine('Napa', takenOn: '2026-12-19');
        $id = $this->postJson(self::URL)->json('data.id');
        $medicine->update(['medicine_name' => 'Wrong name', 'remaining_quantity' => 3]);
        $later = $this->medicine('Seclo', takenOn: '2026-12-20');

        $this->postJson(self::URL."/{$id}/restore")->assertOk();
        $this->postJson(self::URL."/{$id}/restore")->assertOk()->assertJsonPath('data.doses', 0);

        $this->assertSame('Napa', $medicine->fresh()->medicine_name);
        $this->assertSame(3, $medicine->fresh()->remaining_quantity);
        $this->assertModelExists($later);
        $this->assertSame(2, MedicationLog::query()->where('status', 'taken')->count());
    }

    public function test_the_weekly_backup_skips_patients_with_nothing_new_and_keeps_five(): void
    {
        $this->artisan('patients:backup')->assertSuccessful();
        $this->assertDatabaseCount('patient_backups', 0);

        $medicine = $this->medicine('Napa');
        $this->artisan('patients:backup')->assertSuccessful();
        $this->artisan('patients:backup')->assertSuccessful();
        $this->assertDatabaseCount('patient_backups', 1);

        foreach (range(1, 6) as $number) {
            $medicine->update(['instructions' => "Change {$number}"]);
            $this->artisan('patients:backup')->assertSuccessful();
        }
        $this->assertDatabaseCount('patient_backups', 5);
    }

    public function test_another_patients_backup_cannot_be_opened(): void
    {
        $this->medicine('Napa');
        $id = $this->postJson(self::URL)->json('data.id');
        $stranger = User::factory()->create();
        Patient::factory()->create(['user_id' => $stranger->id]);
        $this->actingAs($stranger, 'api');

        $this->getJson(self::URL)->assertOk()->assertJsonCount(0, 'data');
        $this->postJson(self::URL."/{$id}/restore")->assertNotFound();
        $this->deleteJson(self::URL."/{$id}")->assertNotFound();
        $this->assertDatabaseCount('patient_backups', 1);
    }

    private function medicine(string $name, ?string $takenOn = null): PatientMedication
    {
        $medicine = $this->patient->medications()->create([
            'medicine_name' => $name, 'source' => 'manual', 'start_date' => '2026-12-01', 'status' => 'active', 'remaining_quantity' => 10,
        ]);
        $schedule = $medicine->schedules()->create([
            'scheduled_time' => '20:00', 'dose_amount' => 1, 'dose_unit' => 'tablet', 'start_date' => '2026-12-01', 'is_active' => true,
        ]);

        if ($takenOn) {
            MedicationLog::query()->create([
                'patient_id'             => $this->patient->id,
                'patient_medication_id'  => $medicine->id,
                'medication_schedule_id' => $schedule->id,
                'scheduled_date'         => $takenOn,
                'scheduled_at'           => "{$takenOn} 20:00:00",
                'taken_at'               => "{$takenOn} 20:05:00",
                'status'                 => 'taken',
            ]);
        }

        return $medicine;
    }
}
