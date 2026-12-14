<?php

namespace Tests\Feature;

use App\Models\Appointment;
use App\Models\Department;
use App\Models\DischargeSummary;
use App\Models\DoctorChamber;
use App\Models\Hospital;
use App\Models\Patient;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class DischargeSummaryTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        // NotifyAdminsOfSuccessfulPost looks up the Admin role after every successful POST.
        Role::firstOrCreate(['name' => 'Admin', 'guard_name' => 'web']);
    }

    public function test_saves_a_draft_and_drops_empty_medicine_rows(): void
    {
        [$owner, $hospital, $chamber] = $this->hospitalWithDoctor();
        $patient = $this->visitedPatient($chamber);
        $department = Department::factory()->for($hospital)->create();

        $this->actingAs($owner)
            ->post("/admin/patient-records/{$patient->uuid}/discharge-summaries", $this->validSummary([
                'doctor_id'             => $chamber->doctor_id,
                'department_id'         => $department->id,
                'discharge_medications' => [
                    ['name' => 'Paracetamol 500 mg', 'dose' => '1 tablet', 'frequency' => 'Every 8 hours', 'duration' => '3 days', 'instructions' => ''],
                    ['name' => '', 'dose' => '', 'frequency' => '', 'duration' => '', 'instructions' => ''],
                ],
            ]))
            ->assertRedirect("/admin/patient-records/{$patient->uuid}")
            ->assertSessionHasNoErrors();

        $summary = DischargeSummary::query()->sole();
        $this->assertSame(DischargeSummary::STATUS_DRAFT, $summary->status);
        $this->assertSame($hospital->id, $summary->hospital_id);
        $this->assertSame($department->id, $summary->department_id);
        $this->assertSame($owner->id, $summary->created_by);
        $this->assertCount(1, $summary->discharge_medications);
        $this->assertSame('Paracetamol 500 mg', $summary->discharge_medications[0]['name']);
        $this->assertNull($summary->finalized_at);
    }

    public function test_finalizing_needs_the_attending_doctor(): void
    {
        [$owner, , $chamber] = $this->hospitalWithDoctor();
        $patient = $this->visitedPatient($chamber);

        $this->actingAs($owner)
            ->post("/admin/patient-records/{$patient->uuid}/discharge-summaries", $this->validSummary(['finalize' => true]))
            ->assertSessionHasErrors(['doctor_id' => 'Choose the attending doctor before finalizing.']);

        $this->assertDatabaseCount('discharge_summaries', 0);
    }

    public function test_a_finalized_summary_is_locked(): void
    {
        [$owner, $hospital, $chamber] = $this->hospitalWithDoctor();
        $patient = $this->visitedPatient($chamber);
        $summary = DischargeSummary::factory()->for($hospital)->for($patient)->create(['doctor_id' => $chamber->doctor_id]);

        $this->actingAs($owner)
            ->put("/admin/patient-records/discharge-summaries/{$summary->uuid}", $this->validSummary([
                'doctor_id' => $chamber->doctor_id,
                'finalize'  => true,
            ]))
            ->assertSessionHasNoErrors();

        $summary->refresh();
        $this->assertTrue($summary->isFinalized());
        $this->assertSame($owner->id, $summary->finalized_by);

        $this->actingAs($owner)
            ->put("/admin/patient-records/discharge-summaries/{$summary->uuid}", $this->validSummary(['final_diagnosis' => 'Changed']))
            ->assertSessionHasErrors(['summary' => 'This discharge summary is finalized and can no longer be changed.']);
        $this->actingAs($owner)
            ->delete("/admin/patient-records/discharge-summaries/{$summary->uuid}")
            ->assertSessionHasErrors(['summary' => 'A finalized discharge summary cannot be deleted.']);
        $this->actingAs($owner)
            ->get("/admin/patient-records/discharge-summaries/{$summary->uuid}/edit")
            ->assertRedirect(route('hospital.records.summaries.pdf', $summary));

        $this->assertSame('Typhoid fever', $summary->fresh()->final_diagnosis);
        $this->assertNotSoftDeleted($summary);
    }

    public function test_a_draft_can_be_deleted(): void
    {
        [$owner, $hospital, $chamber] = $this->hospitalWithDoctor();
        $summary = DischargeSummary::factory()->for($hospital)->for($this->visitedPatient($chamber))->create();

        $this->actingAs($owner)
            ->delete("/admin/patient-records/discharge-summaries/{$summary->uuid}")
            ->assertRedirect()
            ->assertSessionHas('success', 'Draft discharge summary deleted.');

        $this->assertSoftDeleted($summary);
    }

    public function test_refuses_a_doctor_or_department_from_another_hospital(): void
    {
        [$owner, , $chamber] = $this->hospitalWithDoctor();
        $patient = $this->visitedPatient($chamber);

        $this->actingAs($owner)
            ->post("/admin/patient-records/{$patient->uuid}/discharge-summaries", $this->validSummary([
                'doctor_id' => DoctorChamber::factory()->create()->doctor_id,
            ]))
            ->assertSessionHasErrors(['doctor_id' => 'Choose a doctor who works at this hospital.']);

        $this->actingAs($owner)
            ->post("/admin/patient-records/{$patient->uuid}/discharge-summaries", $this->validSummary([
                'department_id' => Department::factory()->create()->id,
            ]))
            ->assertSessionHasErrors(['department_id' => 'Choose a department of this hospital.']);

        $this->assertDatabaseCount('discharge_summaries', 0);
    }

    public function test_validates_the_dates(): void
    {
        [$owner, , $chamber] = $this->hospitalWithDoctor();
        $patient = $this->visitedPatient($chamber);

        $this->actingAs($owner)
            ->post("/admin/patient-records/{$patient->uuid}/discharge-summaries", $this->validSummary([
                'admission_date' => today()->subDays(2)->toDateString(),
                'discharge_date' => today()->subDays(5)->toDateString(),
                'follow_up_date' => today()->subDays(6)->toDateString(),
            ]))
            ->assertSessionHasErrors([
                'discharge_date' => 'The discharge date must be on or after the admission date.',
                'follow_up_date' => 'The follow-up date must be on or after the discharge date.',
            ]);

        $this->actingAs($owner)
            ->post("/admin/patient-records/{$patient->uuid}/discharge-summaries", $this->validSummary([
                'admission_date' => today()->addDay()->toDateString(),
                'discharge_date' => today()->addDays(2)->toDateString(),
            ]))
            ->assertSessionHasErrors([
                'admission_date' => 'The admission date cannot be in the future.',
                'discharge_date' => 'The discharge date cannot be in the future.',
            ]);
    }

    public function test_edit_form_offers_only_this_hospitals_doctors(): void
    {
        [$owner, $hospital, $chamber] = $this->hospitalWithDoctor();
        DoctorChamber::factory()->create();
        $summary = DischargeSummary::factory()->for($hospital)->for($this->visitedPatient($chamber))->create();

        $this->actingAs($owner)
            ->get("/admin/patient-records/discharge-summaries/{$summary->uuid}/edit")
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Admin/Hospitals/PatientRecords/DischargeForm')
                ->has('doctors', 1)
                ->where('doctors.0.id', $chamber->doctor_id)
                ->where('summary.uuid', $summary->uuid)
            );
    }

    public function test_pdf_is_generated_for_the_hospitals_own_summary_only(): void
    {
        [$owner, $hospital, $chamber] = $this->hospitalWithDoctor();
        $ours = DischargeSummary::factory()->for($hospital)->for($this->visitedPatient($chamber))->finalized()->create();
        $theirs = DischargeSummary::factory()->create();

        $this->actingAs($owner)
            ->get("/admin/patient-records/discharge-summaries/{$ours->uuid}/pdf")
            ->assertOk()
            ->assertHeader('Content-Type', 'application/pdf');

        $this->actingAs($owner)->get("/admin/patient-records/discharge-summaries/{$theirs->uuid}/pdf")->assertNotFound();
        $this->actingAs($owner)->get("/admin/patient-records/discharge-summaries/{$theirs->uuid}/edit")->assertNotFound();
        $this->actingAs($owner)
            ->put("/admin/patient-records/discharge-summaries/{$theirs->uuid}", $this->validSummary())
            ->assertNotFound();
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function validSummary(array $overrides = []): array
    {
        return [
            'admission_date'         => today()->subDays(6)->toDateString(),
            'discharge_date'         => today()->subDay()->toDateString(),
            'final_diagnosis'        => 'Typhoid fever',
            'hospital_course'        => 'Treated with IV ceftriaxone for five days; fever settled on day three.',
            'condition_at_discharge' => 'improved',
            'follow_up_date'         => today()->addWeek()->toDateString(),
            ...$overrides,
        ];
    }

    /**
     * @return array{0: User, 1: Hospital, 2: DoctorChamber}
     */
    private function hospitalWithDoctor(): array
    {
        $owner = User::factory()->create();
        $owner->roles()->attach(Role::firstOrCreate(['name' => 'Hospital', 'guard_name' => 'web']));
        $hospital = Hospital::factory()->ownedBy($owner)->create();

        return [$owner, $hospital, DoctorChamber::factory()->for($hospital)->create()];
    }

    private function visitedPatient(DoctorChamber $chamber): Patient
    {
        $patient = Patient::factory()->create();
        Appointment::factory()->for($chamber, 'chamber')->for($patient)->create();

        return $patient;
    }
}
