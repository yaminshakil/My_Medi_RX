<?php

namespace Tests\Feature\Api\V1;

use App\Models\Doctor;
use App\Models\MedicalSpecialty;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class MissingRecordTest extends TestCase
{
    use RefreshDatabase;

    private const MISSING_ID = 999999;

    private Doctor $doctor;

    protected function setUp(): void
    {
        parent::setUp();

        $user = User::factory()->create();
        $user->assignRole(Role::firstOrCreate(['name' => 'Doctor', 'guard_name' => 'web']));
        $this->doctor = Doctor::query()->create(['user_id' => $user->id, 'registration_no' => 'A-10001', 'phone' => '01711111111']);
        $this->actingAs($user, 'api');
    }

    public function test_a_doctor_who_does_not_exist_is_reported_as_not_found(): void
    {
        $this->getJson('/api/v1/doctors/'.self::MISSING_ID)
            ->assertNotFound()
            ->assertJsonPath('message', 'Doctor not found.');
    }

    public function test_a_doctor_shows_the_user_id_that_opens_their_profile(): void
    {
        $this->getJson("/api/v1/doctors/{$this->doctor->user_id}")
            ->assertOk()
            ->assertJsonPath('data.id', $this->doctor->id)
            ->assertJsonPath('data.user_id', $this->doctor->user_id);
    }

    public function test_updating_a_doctor_who_does_not_exist_saves_nothing(): void
    {
        $specialty = MedicalSpecialty::query()->create(['name' => 'Cardiology']);

        $this->putJson('/api/v1/doctors/'.self::MISSING_ID, [
            'phone'              => '01822222222',
            'gender'             => 'female',
            'specialization'     => 'Cardiology',
            'working_institute'  => 'City Hospital',
            'designation'        => 'Consultant',
            'qualification'      => 'MBBS',
            'registration_no'    => 'A-10001',
            'specialization_ids' => [$specialty->id],
        ])->assertNotFound();

        $this->assertSame('01711111111', $this->doctor->refresh()->phone);
    }

    public function test_a_patient_who_does_not_exist_is_reported_as_not_found(): void
    {
        $this->getJson('/api/v1/patients/'.self::MISSING_ID)->assertNotFound();
        $this->postJson('/api/v1/patients/'.self::MISSING_ID, ['name' => 'Rahim', 'age' => 30, 'phone' => '01711111111'])->assertNotFound();
    }

    public function test_updating_a_medicine_dose_or_duration_that_does_not_exist_is_reported_as_not_found(): void
    {
        $this->putJson('/api/v1/medicine-durations/'.self::MISSING_ID, ['name' => '7 days', 'days' => 7])->assertNotFound();
        $this->putJson('/api/v1/medicines-doses/'.self::MISSING_ID, ['name' => '1+0+1', 'dose' => '1+0+1'])->assertNotFound();
    }
}
