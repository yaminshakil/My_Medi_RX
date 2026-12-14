<?php

namespace Tests\Feature;

use App\Models\Appointment;
use App\Models\DoctorChamber;
use App\Models\Hospital;
use App\Models\Patient;
use App\Models\PatientMedicalHistory;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class PatientMedicalHistoryTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        // NotifyAdminsOfSuccessfulPost looks up the Admin role after every successful POST.
        Role::firstOrCreate(['name' => 'Admin', 'guard_name' => 'web']);
    }

    public function test_staff_can_add_a_chronic_condition_to_a_patient_they_have_seen(): void
    {
        [$owner, $hospital] = $this->hospitalAccount();
        $patient = $this->visitedPatient($hospital);

        $this->actingAs($owner)
            ->post("/admin/patient-records/{$patient->uuid}/medical-history", [
                'category'   => 'chronic_condition',
                'title'      => '  Type 2 diabetes ',
                'status'     => 'controlled',
                'since_year' => 2018,
                'notes'      => 'On metformin 500 mg twice daily',
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $entry = PatientMedicalHistory::query()->sole();
        $this->assertSame('Type 2 diabetes', $entry->title);
        $this->assertSame('controlled', $entry->status);
        $this->assertSame(2018, $entry->since_year);
        $this->assertSame($hospital->id, $entry->hospital_id);
        $this->assertSame($owner->id, $entry->recorded_by);
    }

    public function test_the_record_page_groups_history_and_lists_current_allergies(): void
    {
        [$owner, $hospital] = $this->hospitalAccount();
        $patient = $this->visitedPatient($hospital);
        PatientMedicalHistory::factory()->for($patient)->for($hospital)->create(['title' => 'Hypertension']);
        PatientMedicalHistory::factory()->for($patient)->for($hospital)->allergy('Penicillin', 'severe')->create();
        PatientMedicalHistory::factory()->for($patient)->for($hospital)->allergy('Aspirin', 'mild')->resolved()->create();

        $this->actingAs($owner)
            ->get("/admin/patient-records/{$patient->uuid}")
            ->assertInertia(fn (Assert $page) => $page
                ->component('Admin/Hospitals/PatientRecords/Show')
                ->where('history.total', 3)
                ->where('history.sections.0.category', 'chronic_condition')
                ->where('history.sections.0.entries.0.title', 'Hypertension')
                ->where('history.sections.0.entries.0.canEdit', true)
                ->where('history.sections.1.category', 'allergy')
                ->has('history.sections.1.entries', 2)
                ->where('history.sections.1.entries.0.title', 'Penicillin')
                ->has('history.allergies', 1)
                ->where('history.allergies.0.severityLabel', 'Severe')
                ->has('historyOptions.categories', 5)
            );
    }

    public function test_history_follows_the_patient_but_only_the_recording_hospital_may_change_it(): void
    {
        [$owner, $hospital] = $this->hospitalAccount();
        [, $otherHospital] = $this->hospitalAccount();
        $patient = $this->visitedPatient($hospital);
        $entry = PatientMedicalHistory::factory()->for($patient)->for($otherHospital)->create(['title' => 'Asthma']);

        $this->actingAs($owner)
            ->get("/admin/patient-records/{$patient->uuid}")
            ->assertInertia(fn (Assert $page) => $page
                ->where('history.sections.0.entries.0.title', 'Asthma')
                ->where('history.sections.0.entries.0.canEdit', false)
                ->where('history.sections.0.entries.0.recordedAt', $otherHospital->hospital_name)
            );

        $this->actingAs($owner)
            ->put("/admin/patient-records/medical-history/{$entry->id}", $this->validEntry(['title' => 'Changed']))
            ->assertNotFound();
        $this->actingAs($owner)
            ->delete("/admin/patient-records/medical-history/{$entry->id}")
            ->assertNotFound();

        $this->assertSame('Asthma', $entry->fresh()->title);
    }

    public function test_the_recording_hospital_can_update_and_remove_its_entry(): void
    {
        [$owner, $hospital] = $this->hospitalAccount();
        $patient = $this->visitedPatient($hospital);
        $entry = PatientMedicalHistory::factory()->for($patient)->for($hospital)->create(['title' => 'Asthma']);

        $this->actingAs($owner)
            ->put("/admin/patient-records/medical-history/{$entry->id}", $this->validEntry(['title' => 'Asthma', 'status' => 'resolved']))
            ->assertSessionHasNoErrors();
        $this->assertSame('resolved', $entry->fresh()->status);
        $this->assertSame($owner->id, $entry->fresh()->updated_by);

        $this->actingAs($owner)
            ->delete("/admin/patient-records/medical-history/{$entry->id}")
            ->assertRedirect();
        $this->assertSoftDeleted($entry);
    }

    public function test_a_patient_unknown_to_the_hospital_cannot_be_given_history(): void
    {
        [$owner] = $this->hospitalAccount();
        $stranger = Patient::factory()->create();

        $this->actingAs($owner)
            ->post("/admin/patient-records/{$stranger->uuid}/medical-history", $this->validEntry())
            ->assertNotFound();

        $this->assertSame(0, PatientMedicalHistory::query()->count());
    }

    public function test_the_same_item_cannot_be_recorded_twice(): void
    {
        [$owner, $hospital] = $this->hospitalAccount();
        $patient = $this->visitedPatient($hospital);
        PatientMedicalHistory::factory()->for($patient)->for($hospital)->allergy('Penicillin')->create();

        $this->actingAs($owner)
            ->post("/admin/patient-records/{$patient->uuid}/medical-history", $this->validEntry([
                'category' => 'allergy',
                'title'    => 'penicillin',
            ]))
            ->assertSessionHasErrors(['title' => '"penicillin" is already on this patient\'s history. Edit the existing entry instead.']);

        $this->assertSame(1, PatientMedicalHistory::query()->count());
    }

    public function test_entries_are_validated(): void
    {
        [$owner, $hospital] = $this->hospitalAccount();
        $patient = $this->visitedPatient($hospital);

        $this->actingAs($owner)
            ->post("/admin/patient-records/{$patient->uuid}/medical-history", [
                'category'   => 'hobby',
                'title'      => '',
                'status'     => 'cured',
                'severity'   => 'extreme',
                'since_year' => now()->year + 1,
            ])
            ->assertSessionHasErrors(['category', 'title', 'status', 'severity', 'since_year']);
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function validEntry(array $overrides = []): array
    {
        return [
            'category' => 'chronic_condition',
            'title'    => 'Hypertension',
            'status'   => 'active',
            ...$overrides,
        ];
    }

    /**
     * @return array{0: User, 1: Hospital}
     */
    private function hospitalAccount(): array
    {
        $owner = User::factory()->create();
        $owner->roles()->attach(Role::firstOrCreate(['name' => 'Hospital', 'guard_name' => 'web']));

        return [$owner, Hospital::factory()->ownedBy($owner)->create()];
    }

    private function visitedPatient(Hospital $hospital): Patient
    {
        $patient = Patient::factory()->create();
        Appointment::factory()->for(DoctorChamber::factory()->for($hospital), 'chamber')->for($patient)->create();

        return $patient;
    }
}
