<?php

namespace Tests\Feature\Doctor;

use App\Models\DoctorAttendance;
use App\Models\DoctorChamber;
use App\Models\Hospital;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia;
use Spatie\Permission\Models\Role;
use Tests\SignsWithDevice;
use Tests\TestCase;

class DoctorAttendanceTest extends TestCase
{
    use RefreshDatabase, SignsWithDevice;

    private User $doctor;

    private Hospital $hospital;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        $this->doctor = $this->userWithRole('Doctor');
        $this->hospital = Hospital::factory()->create();
        $this->hospital->forceFill(['latitude' => 23.7806, 'longitude' => 90.4074])->save();
        DoctorChamber::factory()->create(['doctor_id' => $this->doctor->id, 'hospital_id' => $this->hospital->id]);
        $this->addDeviceFor($this->doctor);
    }

    public function test_a_doctor_inside_the_hospital_checks_in_and_out(): void
    {
        $this->checkIn()->assertCreated();
        $this->checkIn()->assertUnprocessable()->assertJsonValidationErrors('attendance');

        $this->travel(3)->hours();
        $this->checkOut()->assertOk();
        $this->checkOut()->assertUnprocessable();

        $visit = DoctorAttendance::query()->sole();
        $this->assertEqualsWithDelta(180, $visit->checked_in_at->diffInMinutes($visit->checked_out_at), 1);
    }

    public function test_attendance_is_refused_outside_the_hospital_or_with_a_vague_location(): void
    {
        $this->checkIn(['latitude' => 23.7900])->assertUnprocessable()->assertJsonValidationErrors('location');
        $this->checkIn(['accuracy' => 500])->assertUnprocessable()->assertJsonValidationErrors('location');

        $this->checkIn()->assertCreated();
        $this->checkOut(['latitude' => 23.7900])->assertUnprocessable();
        $this->assertNull(DoctorAttendance::query()->sole()->checked_out_at);
    }

    public function test_attendance_is_refused_without_a_fresh_fingerprint_or_at_another_hospital(): void
    {
        $answer = $this->deviceAnswer($this->challenge());
        $this->checkIn(['device' => $answer])->assertCreated();
        $this->checkOut(['device' => $answer])->assertUnprocessable();

        $other = Hospital::factory()->create();
        $this->checkIn(['hospital_id' => $other->id])->assertUnprocessable()->assertJsonValidationErrors('hospital_id');
    }

    public function test_a_forgotten_check_out_does_not_block_the_next_day(): void
    {
        $this->checkIn()->assertCreated();
        $this->travel(25)->hours();
        $this->checkIn()->assertCreated();

        $this->assertDatabaseCount('doctor_attendances', 2);
    }

    public function test_a_hospital_sees_only_its_own_visits_and_sets_its_area(): void
    {
        $owner = $this->userWithRole('Hospital');
        $this->hospital->forceFill(['created_by' => $owner->id])->save();
        $mine = DoctorAttendance::factory()->create(['hospital_id' => $this->hospital->id]);
        $other = DoctorAttendance::factory()->create();

        $this->actingAs($owner)->get(route('admin.doctor-attendance.index'))
            ->assertInertia(fn (AssertableInertia $page) => $page->has('visits', 1)->where('visits.0.id', $mine->id));

        $area = ['latitude' => 23.7, 'longitude' => 90.4, 'radius' => 300];
        $this->put(route('admin.doctor-attendance.update'), [...$area, 'hospital_id' => $this->hospital->id])->assertRedirect();
        $this->assertEquals(300, $this->hospital->fresh()->attendance_radius);
        $this->put(route('admin.doctor-attendance.update'), [...$area, 'hospital_id' => $other->hospital_id]);
        $this->assertEquals(200, $other->hospital->fresh()->attendance_radius);
    }

    /**
     * @param  array<string, mixed>  $changes
     */
    private function checkIn(array $changes = []): TestResponse
    {
        return $this->actingAs($this->doctor)->postJson(route('doctor.attendance.store'), [
            'hospital_id' => $this->hospital->id, ...$this->proof($changes),
        ]);
    }

    /**
     * @param  array<string, mixed>  $changes
     */
    private function checkOut(array $changes = []): TestResponse
    {
        return $this->actingAs($this->doctor)->putJson(route('doctor.attendance.update'), $this->proof($changes));
    }

    /**
     * @param  array<string, mixed>  $changes
     * @return array<string, mixed>
     */
    private function proof(array $changes): array
    {
        return [
            'latitude'  => 23.7810,
            'longitude' => 90.4075,
            'accuracy'  => 15,
            // Asking for a new challenge would cancel the one a test has already answered.
            'device' => $changes['device'] ?? $this->deviceAnswer($this->challenge()),
            ...$changes,
        ];
    }

    private function challenge(): string
    {
        return $this->postJson(route('devices.challenge'))->json('challenge');
    }

    private function userWithRole(string $role): User
    {
        foreach (['web', 'api'] as $guard) {
            Role::findOrCreate($role, $guard);
        }

        return User::factory()->create()->refresh()->assignRole(Role::findByName($role, 'web'));
    }
}
