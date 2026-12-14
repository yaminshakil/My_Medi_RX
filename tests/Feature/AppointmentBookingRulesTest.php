<?php

namespace Tests\Feature;

use App\Models\Appointment;
use App\Models\Department;
use App\Models\DoctorAvailability;
use App\Models\DoctorChamber;
use App\Models\DoctorLeave;
use App\Models\DoctorRoster;
use App\Models\Hospital;
use App\Models\Patient;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class AppointmentBookingRulesTest extends TestCase
{
    use RefreshDatabase;

    private const DAY = '2026-12-22';

    private User $doctor;

    private Hospital $hospital;

    private DoctorChamber $chamber;

    private Patient $patient;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo('2026-12-15 09:00:00');
        Role::firstOrCreate(['name' => 'Admin', 'guard_name' => 'web']);

        $this->doctor = User::factory()->create(['first_name' => 'Nadia', 'last_name' => 'Islam']);
        $this->doctor->assignRole(Role::firstOrCreate(['name' => 'Doctor', 'guard_name' => 'web']));
        $this->hospital = Hospital::factory()->create();
        $this->chamber = DoctorChamber::factory()->for($this->hospital)->create(['doctor_id' => $this->doctor->id]);
        $this->patient = Patient::factory()->create();
    }

    public function test_a_taken_slot_cannot_be_booked_again(): void
    {
        $this->book(['appointment_time' => '10:00:00'])->assertSessionHasNoErrors();

        $this->book(['patient_id' => Patient::factory()->create()->id, 'appointment_time' => '10:00:00'])
            ->assertSessionHasErrors(['appointment_time' => 'Nadia Islam already has an appointment at 10:00 on 22 Dec 2026. Please choose another time.']);

        $this->book(['patient_id' => Patient::factory()->create()->id, 'appointment_time' => '10:15:00'])
            ->assertSessionHasNoErrors();

        $this->assertSame(2, Appointment::query()->count());
    }

    public function test_a_cancelled_or_missed_appointment_frees_its_slot(): void
    {
        Appointment::factory()->for($this->chamber, 'chamber')->cancelled()->create($this->slot('10:00:00'));
        Appointment::factory()->for($this->chamber, 'chamber')->noShow()->create($this->slot('10:30:00'));

        $this->book(['appointment_time' => '10:00:00'])->assertSessionHasNoErrors();
        $this->book(['patient_id' => Patient::factory()->create()->id, 'appointment_time' => '10:30:00'])->assertSessionHasNoErrors();
    }

    public function test_a_patient_cannot_be_booked_twice_with_the_same_doctor_on_one_day(): void
    {
        $this->book(['appointment_time' => '10:00:00'])->assertSessionHasNoErrors();

        $this->book(['appointment_time' => '16:00:00'])
            ->assertSessionHasErrors(['patient_id' => 'This patient already has an appointment with Nadia Islam on 22 Dec 2026.']);
    }

    public function test_a_doctor_on_full_day_leave_cannot_be_booked(): void
    {
        $this->leave();

        $this->book(['appointment_time' => '10:00:00'])
            ->assertSessionHasErrors(['appointment_date' => 'Nadia Islam is on leave on 22 Dec 2026. Please choose another day.']);
        $this->assertSame(0, Appointment::query()->count());
    }

    public function test_part_day_leave_only_blocks_its_hours_and_unapproved_leave_blocks_nothing(): void
    {
        $this->leave(['start_time' => '09:00:00', 'end_time' => '12:00:00']);
        $this->leave(['status' => 'pending', 'start_time' => null, 'end_time' => null]);

        $this->book(['appointment_time' => '11:00:00'])
            ->assertSessionHasErrors(['appointment_time' => 'Nadia Islam is on leave from 09:00 to 12:00 on 22 Dec 2026. Please choose another time.']);
        $this->book(['appointment_time' => '12:00:00'])->assertSessionHasNoErrors();
    }

    public function test_bookings_must_fall_inside_the_rostered_shift(): void
    {
        $this->roster('09:00', '13:00');
        $this->roster('17:00', '20:00');

        $this->book(['appointment_time' => '14:00:00'])
            ->assertSessionHasErrors(['appointment_time' => 'Nadia Islam works 09:00–13:00, 17:00–20:00 on 22 Dec 2026. Please choose a time within those hours.']);
        $this->book(['appointment_time' => '13:00:00'])->assertSessionHasErrors('appointment_time');
        $this->book(['appointment_time' => '17:30:00'])->assertSessionHasNoErrors();
    }

    public function test_a_day_without_a_shift_is_closed_once_the_hospital_rosters_the_doctor(): void
    {
        $this->roster('09:00', '13:00', ['roster_date' => '2026-12-21']);

        $this->book(['appointment_time' => '10:00:00'])
            ->assertSessionHasErrors(['appointment_date' => 'Nadia Islam is not scheduled at this hospital on Tuesday, 22 Dec 2026. Please choose another day.']);
    }

    public function test_a_cancelled_shift_closes_the_day_even_with_weekly_hours(): void
    {
        $this->weeklyHours('09:00:00', '17:00:00');
        $this->roster('09:00', '13:00', ['status' => 'cancelled']);

        $this->book(['appointment_time' => '10:00:00'])->assertSessionHasErrors('appointment_date');
    }

    public function test_weekly_hours_apply_when_the_day_has_no_roster(): void
    {
        $this->weeklyHours('15:00:00', '19:00:00');

        $this->book(['appointment_time' => '10:00:00'])
            ->assertSessionHasErrors(['appointment_time' => 'Nadia Islam works 15:00–19:00 on 22 Dec 2026. Please choose a time within those hours.']);
        $this->book(['appointment_time' => '15:00:00'])->assertSessionHasNoErrors();
    }

    public function test_doctors_without_a_hospital_schedule_can_be_booked_at_any_time(): void
    {
        $privateChamber = DoctorChamber::factory()->create(['doctor_id' => $this->doctor->id, 'hospital_id' => null]);

        $this->book(['appointment_time' => '23:00:00'])->assertSessionHasNoErrors();
        $this->book([
            'chamber_id'       => $privateChamber->id,
            'patient_id'       => Patient::factory()->create()->id,
            'appointment_time' => '06:00:00',
        ])->assertSessionHasNoErrors();
    }

    public function test_the_api_rejects_a_chamber_that_is_not_the_doctors(): void
    {
        $patientUser = User::factory()->create();
        $patientUser->assignRole(Role::firstOrCreate(['name' => 'Patient', 'guard_name' => 'web']));
        $otherChamber = DoctorChamber::factory()->create();

        $this->actingAs($patientUser, 'api')
            ->postJson('/api/v1/appointments', [
                'doctor_id'        => $this->doctor->id,
                'patient_id'       => $this->patient->id,
                'chamber_id'       => $otherChamber->id,
                'appointment_date' => self::DAY,
                'appointment_time' => '10:00:00',
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['chamber_id' => 'This chamber does not belong to the selected doctor.']);
    }

    public function test_moving_an_appointment_into_a_taken_slot_is_refused(): void
    {
        Appointment::factory()->for($this->chamber, 'chamber')->create($this->slot('10:00:00'));
        $mine = Appointment::factory()->for($this->chamber, 'chamber')->create([
            ...$this->slot('11:00:00'),
            'patient_id' => Patient::factory()->create()->id,
        ]);

        $this->actingAs($this->doctor)
            ->put(route('appointments.update', $mine->id), $this->payload([
                'patient_id'       => $mine->patient_id,
                'appointment_time' => '10:00:00',
            ]))
            ->assertSessionHasErrors('appointment_time');

        $this->assertSame('11:00', $mine->fresh()->appointment_time->format('H:i'));
    }

    public function test_saving_an_unchanged_appointment_is_not_blocked_by_later_schedule_changes(): void
    {
        $appointment = Appointment::factory()->for($this->chamber, 'chamber')->create($this->slot('10:00:00'));
        $this->leave();

        $this->actingAs($this->doctor)
            ->put(route('appointments.update', $appointment->id), $this->payload([
                'appointment_time' => '10:00:00',
                'notes'            => 'Bring previous reports',
            ]))
            ->assertSessionHasNoErrors();

        $this->assertSame('Bring previous reports', $appointment->fresh()->notes);
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    private function book(array $overrides = []): TestResponse
    {
        return $this->actingAs($this->doctor)->post(route('appointments.store'), $this->payload($overrides));
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function payload(array $overrides = []): array
    {
        return [
            'doctor_id'        => $this->doctor->id,
            'patient_id'       => $this->patient->id,
            'chamber_id'       => $this->chamber->id,
            'appointment_date' => self::DAY,
            ...$overrides,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function slot(string $time): array
    {
        return [
            'doctor_id'        => $this->doctor->id,
            'patient_id'       => $this->patient->id,
            'appointment_date' => self::DAY,
            'appointment_time' => $time,
        ];
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function leave(array $attributes = []): void
    {
        DoctorLeave::query()->create([
            'hospital_id' => $this->hospital->id,
            'doctor_id'   => $this->doctor->id,
            'start_date'  => '2026-12-21',
            'end_date'    => '2026-12-23',
            'leave_type'  => 'annual',
            'status'      => 'approved',
            ...$attributes,
        ]);
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function roster(string $from, string $to, array $attributes = []): void
    {
        DoctorRoster::query()->create([
            'hospital_id'   => $this->hospital->id,
            'department_id' => Department::factory()->for($this->hospital)->create()->id,
            'doctor_id'     => $this->doctor->id,
            'roster_date'   => self::DAY,
            'start_time'    => "{$from}:00",
            'end_time'      => "{$to}:00",
            'status'        => 'scheduled',
            ...$attributes,
        ]);
    }

    private function weeklyHours(string $from, string $to): void
    {
        DoctorAvailability::query()->create([
            'hospital_id'   => $this->hospital->id,
            'department_id' => Department::factory()->for($this->hospital)->create()->id,
            'doctor_id'     => $this->doctor->id,
            'day_of_week'   => 2,
            'start_time'    => $from,
            'end_time'      => $to,
        ]);
    }
}
