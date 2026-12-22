<?php

namespace Tests\Feature\Doctor;

use App\Models\Appointment;
use App\Models\Doctor;
use App\Models\DoctorEducation;
use App\Models\DoctorExperience;
use App\Models\Patient;
use App\Models\Prescription;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia;
use PHPUnit\Framework\Attributes\TestWith;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class DoctorDataAccessTest extends TestCase
{
    use RefreshDatabase;

    private User $doctor;

    private User $otherDoctor;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        Notification::fake();
        $this->doctor = $this->userWithRole('Doctor');
        Doctor::query()->create(['user_id' => $this->doctor->id, 'registration_no' => 'A-11111']);
        $this->otherDoctor = $this->userWithRole('Doctor');
        Doctor::query()->create(['user_id' => $this->otherDoctor->id, 'registration_no' => 'A-22222']);
    }

    #[TestWith(['education'])]
    #[TestWith(['experience'])]
    public function test_a_doctor_cannot_touch_another_doctors_entries(string $kind): void
    {
        $theirs = $this->entry($kind, $this->otherDoctor);
        $web = $kind === 'education' ? 'doctor.educations' : 'doctor.experiences';

        $this->actingAs($this->doctor, 'api');
        $this->putJson("/api/v1/doctors/$kind/$theirs->id", $this->form($kind))->assertNotFound();
        $this->deleteJson("/api/v1/doctors/$kind/$theirs->id")->assertNotFound();

        $this->actingAs($this->doctor, 'web');
        $this->post(route("$web.update", $theirs->id), $this->form($kind))->assertNotFound();
        $this->delete(route("$web.destroy", $theirs->id))->assertNotFound();

        $this->assertEquals($theirs->getAttributes(), $theirs->fresh()->getAttributes());
    }

    #[TestWith(['education', 'doctor_educations'])]
    #[TestWith(['experience', 'doctor_experiences'])]
    public function test_a_doctor_manages_their_own_entries_whatever_doctor_id_is_sent(string $kind, string $table): void
    {
        $this->actingAs($this->doctor, 'api');
        $form = $this->form($kind) + ['doctor_id' => $this->otherDoctor->doctor->id];

        $this->postJson("/api/v1/doctors/$kind", $form)->assertOk();
        $this->postJson("/api/v1/doctors/$kind", $this->form($kind))->assertOk();
        $this->assertDatabaseCount($table, 2);
        $this->assertDatabaseMissing($table, ['doctor_id' => $this->otherDoctor->doctor->id]);

        $mine = $this->entry($kind, $this->doctor);
        $this->putJson("/api/v1/doctors/$kind/$mine->id", $form)->assertOk();
        $this->assertDatabaseHas($table, ['id' => $mine->id, 'doctor_id' => $this->doctor->doctor->id] + $this->form($kind));
        $this->deleteJson("/api/v1/doctors/$kind/$mine->id")->assertOk();
        $this->assertModelMissing($mine);
    }

    public function test_a_doctor_browses_only_their_own_patients(): void
    {
        [$booked, $prescribed, $stranger] = $this->patients();

        $names = $this->actingAs($this->doctor, 'api')->getJson('/api/v1/patients')->assertOk()->json('data.patients.*.name');
        $this->assertEqualsCanonicalizing([$booked->name, $prescribed->name], $names);

        $response = $this->getJson("/api/v1/appointments/avalabletimeline/{$this->doctor->id}")->assertOk();
        $this->assertEqualsCanonicalizing([$booked->name, $prescribed->name], $response->json('data.patients.*.name'));
        $this->assertStringNotContainsString($stranger->phone, $response->getContent());

        $this->actingAs($this->doctor, 'web')->get(route('patients.index'))
            ->assertInertia(fn (AssertableInertia $page) => $page->has('patients.data', 2));
        $this->get(route('appointments.create'))
            ->assertInertia(fn (AssertableInertia $page) => $page->has('patients', 2));
    }

    #[TestWith(['01755555555', 1])]
    #[TestWith(['Stranger', 1])]
    #[TestWith(['P-STRANGER', 1])]
    #[TestWith(['017', 0])]
    #[TestWith(['Sylhet', 0])]
    #[TestWith(['%', 0])]
    public function test_a_doctor_finds_someone_new_only_by_a_real_search(string $search, int $found): void
    {
        Patient::factory()->create([
            'name' => 'Stranger Person', 'phone' => '01755555555', 'patient_number' => 'P-STRANGER', 'city' => 'Sylhet',
        ]);

        $this->actingAs($this->doctor, 'api')->getJson('/api/v1/patients?'.http_build_query(['search' => $search]))
            ->assertOk()->assertJsonCount($found, 'data.patients');
    }

    public function test_an_administrator_still_lists_every_patient(): void
    {
        $this->patients();

        $this->actingAs($this->userWithRole('Admin'), 'api')->getJson('/api/v1/patients')
            ->assertOk()->assertJsonCount(3, 'data.patients');
    }

    /**
     * @return array{0: Patient, 1: Patient, 2: Patient}
     */
    private function patients(): array
    {
        $booked = Patient::factory()->create(['name' => 'Booked Person', 'phone' => '01711111111']);
        Appointment::factory()->create(['doctor_id' => $this->doctor->id, 'patient_id' => $booked->id]);
        $prescribed = Patient::factory()->create(['name' => 'Prescribed Person', 'phone' => '01722222222']);
        Prescription::factory()->create(['doctor_id' => $this->doctor->id, 'patient_id' => $prescribed->id]);
        $stranger = Patient::factory()->create(['name' => 'Stranger Person', 'phone' => '01755555555']);
        Appointment::factory()->create(['doctor_id' => $this->otherDoctor->id, 'patient_id' => $stranger->id]);

        return [$booked, $prescribed, $stranger];
    }

    private function entry(string $kind, User $owner): DoctorEducation|DoctorExperience
    {
        $data = ['doctor_id' => $owner->doctor->id] + array_map(fn (): string => '2001', $this->form($kind));

        return $kind === 'education'
            ? DoctorEducation::query()->create($data)->fresh()
            : DoctorExperience::query()->create($data)->fresh();
    }

    /**
     * @return array<string, string>
     */
    private function form(string $kind): array
    {
        return $kind === 'education'
            ? ['degree' => 'MBBS', 'institute' => 'Dhaka Medical College', 'year' => '2015', 'country' => 'Bangladesh']
            : ['hospital_name' => 'City Hospital', 'position' => 'Registrar', 'from_year' => '2015', 'to_year' => '2020'];
    }

    private function userWithRole(string $role): User
    {
        $user = User::factory()->create()->refresh();
        $user->assignRole(Role::firstOrCreate(['name' => $role, 'guard_name' => 'web']));

        return $user;
    }
}
