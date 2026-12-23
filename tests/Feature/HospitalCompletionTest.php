<?php

namespace Tests\Feature;

use App\Models\Appointment;
use App\Models\Department;
use App\Models\DoctorAvailability;
use App\Models\DoctorChamber;
use App\Models\DoctorLeave;
use App\Models\DoctorRoster;
use App\Models\Hospital;
use App\Models\HospitalStaff;
use App\Models\Patient;
use App\Models\QueueToken;
use App\Models\User;
use App\Notifications\HospitalStaffInvited;
use App\Services\Eprescriptions\AppointmentBookingRules;
use Carbon\CarbonImmutable;
use Database\Seeders\HospitalStaffingSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia as Assert;
use PHPUnit\Framework\Attributes\DataProvider;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class HospitalCompletionTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private Hospital $hospital;

    private Department $department;

    private DoctorChamber $chamber;

    protected function setUp(): void
    {
        parent::setUp();

        foreach (['Admin', 'Hospital', 'Doctor', 'Patient', 'Receptionist', 'Nurse'] as $role) {
            Role::firstOrCreate(['name' => $role, 'guard_name' => 'web']);
        }

        $this->seed(HospitalStaffingSeeder::class);
        Notification::fake();
        $this->travelTo('2026-12-21 10:00:00'); // A Monday.

        $this->owner = $this->userWithRole('Hospital');
        $this->hospital = Hospital::factory()->ownedBy($this->owner)->create();
        $this->department = Department::factory()->for($this->hospital)->create();
        $this->chamber = DoctorChamber::factory()->for($this->hospital)->create([
            'doctor_id' => $this->userWithRole('Doctor')->id,
            'schedules' => [],
        ]);
        $this->department->doctors()->attach($this->chamber->doctor_id);
    }

    public function test_a_hospital_adds_a_receptionist_who_works_only_on_the_desk_pages(): void
    {
        $this->withoutDefer();
        $this->actingAs($this->owner)->post(route('hospital.staff.store'), ['name' => 'Rina', 'email' => 'rina@example.test', 'job' => 'Receptionist'])
            ->assertSessionHasNoErrors();

        $rina = User::query()->where('email', 'rina@example.test')->firstOrFail();
        Notification::assertSentTo($rina, HospitalStaffInvited::class);
        $rina->markEmailAsVerified();

        $this->actingAs($rina)->get(route('dashboard'))->assertRedirect(route('hospital.queue.index'));
        $this->actingAs($rina)->get(route('hospital.queue.index'))->assertOk()
            ->assertInertia(fn (Assert $page) => $page->where('hospital.id', $this->hospital->id));
        $this->actingAs($rina)->get(route('hospital.appointments.index'))->assertOk();
        $this->actingAs($rina)->get(route('hospital.records.index'))->assertForbidden();
        $this->actingAs($rina)->get(route('hospital.staff.index'))->assertForbidden();
        $this->actingAs($rina)->get(route('hospital.export', ['list' => 'appointments', 'format' => 'csv']))->assertForbidden();
    }

    public function test_a_nurse_adds_to_records_of_their_own_hospital_only_and_removes_nothing(): void
    {
        $nurse = $this->member('Nurse');
        $known = Appointment::factory()->for($this->chamber, 'chamber')->create()->patient;
        $stranger = Patient::factory()->create();

        $this->actingAs($nurse)->get(route('hospital.records.show', $known))->assertOk()
            ->assertInertia(fn (Assert $page) => $page->where('canManage', false));
        $this->actingAs($nurse)->get(route('hospital.records.show', $stranger))->assertNotFound();
        $this->actingAs($nurse)->get(route('hospital.records.summaries.create', $known))->assertForbidden();
        $this->actingAs($nurse)->get(route('hospital.queue.index', ['hospital_id' => Hospital::factory()->create()->id]))->assertNotFound();
        $this->actingAs($nurse)->get(route('hospital.appointments.index'))->assertForbidden();
    }

    public function test_a_removed_team_member_can_no_longer_sign_in_and_others_stay_out_of_reach(): void
    {
        $nurse = $this->member('Nurse');
        $theirs = HospitalStaff::factory()->create();

        $this->actingAs($this->owner)->delete(route('hospital.staff.destroy', $theirs->id))->assertNotFound();
        $this->actingAs($this->owner)->delete(route('hospital.staff.destroy', $nurse->hospitalStaff->id))->assertSessionHasNoErrors();
        $this->assertSoftDeleted($nurse);
        $this->assertDatabaseMissing('hospital_staff', ['user_id' => $nurse->id]);
    }

    public function test_only_the_hospitals_own_doctors_join_its_departments(): void
    {
        $outsider = $this->userWithRole('Doctor');

        $this->actingAs($this->owner)
            ->post(route('department.doctors.store', $this->department), ['user_id' => $outsider->id, 'is_department_head' => false, 'status' => true])
            ->assertSessionHasErrors('user_id');
        $this->assertFalse($this->department->doctors()->whereKey($outsider->id)->exists());
    }

    public function test_a_cancelled_token_lets_the_patient_check_in_again_with_a_new_number(): void
    {
        $appointment = Appointment::factory()->for($this->chamber, 'chamber')->create();
        $checkIn = fn () => $this->actingAs($this->owner)->post(route('hospital.queue.check-in'), ['appointment_id' => $appointment->id]);

        $checkIn()->assertSessionHasNoErrors();
        $first = QueueToken::query()->sole();
        $first->update(['status' => 'cancelled']);

        $checkIn()->assertSessionHasNoErrors();
        $this->assertNull($first->fresh()->appointment_id);
        $this->assertSame(2, QueueToken::query()->where('appointment_id', $appointment->id)->value('token_number'));
    }

    public function test_an_appointment_left_in_an_earlier_days_queue_can_be_settled(): void
    {
        $appointment = Appointment::factory()->confirmed()->for($this->chamber, 'chamber')->create(['appointment_date' => '2026-12-20', 'appointment_time' => '10:00:00']);
        $token = QueueToken::factory()->for($this->chamber, 'chamber')->create(['appointment_id' => $appointment->id, 'patient_id' => $appointment->patient_id, 'queue_date' => '2026-12-20']);

        $this->actingAs($this->owner)->patch(route('hospital.appointments.status', $appointment), ['status' => 'completed'])->assertSessionHasNoErrors();
        $this->assertSame('completed', $appointment->fresh()->status);
        $this->assertSame('completed', $token->fresh()->status->value);
    }

    public function test_walk_ins_the_doctor_has_seen_count_as_visits_but_not_as_appointments(): void
    {
        Appointment::factory()->for($this->chamber, 'chamber')->create(['status' => 'completed', 'appointment_date' => '2026-12-21']);
        Appointment::factory()->for($this->chamber, 'chamber')->create(['status' => 'cancelled', 'appointment_date' => '2026-12-21']);

        foreach (['completed', 'cancelled'] as $status) {
            QueueToken::factory()->for($this->chamber, 'chamber')->create([
                'hospital_id' => $this->hospital->id, 'doctor_id' => $this->chamber->doctor_id, 'appointment_id' => null, 'queue_date' => '2026-12-21', 'status' => $status,
            ]);
        }

        $this->actingAs($this->owner)->get(route('hospital.reports.index', ['from' => '2026-12-21', 'to' => '2026-12-21']))
            ->assertInertia(fn (Assert $page) => $page
                ->where('report.summary.appointments', 2)
                ->where('report.summary.completed', 2)
                ->where('report.summary.walk_ins', 1)
                ->where('report.summary.unique_patients', 2)
                ->where('report.summary.new_patients', 2)
                ->where('report.summary.fulfilment_rate', fn ($rate): bool => (float) $rate === 50.0)
                ->where('report.doctors.0.completed', 2)
                ->where('report.departments.0.share_of_visits', fn ($share): bool => (float) $share === 100.0));
    }

    public function test_a_night_shift_is_on_duty_and_bookable_on_both_sides_of_midnight(): void
    {
        $this->roster('2026-12-21', '22:00', '02:00');
        $times = fn (string $date): array => array_column(app(AppointmentBookingRules::class)->slotsFor($this->chamber, CarbonImmutable::parse($date))['slots'], 'time');

        $this->assertSame(['22:00:00', '23:45:00'], [$times('2026-12-21')[0], last($times('2026-12-21'))]);
        $this->assertSame(['00:00:00', '01:45:00'], [$times('2026-12-22')[0], last($times('2026-12-22'))]);

        foreach (['2026-12-21 23:00' => 'on_duty', '2026-12-22 01:00' => 'on_duty', '2026-12-22 03:00' => 'finished'] as $now => $state) {
            $this->travelTo($now);
            $this->actingAs($this->owner)->get(route('hospital.doctors.index'))
                ->assertInertia(fn (Assert $page) => $page->where('doctors.data.0.state', $state));
        }
    }

    #[DataProvider('dutiesAroundANightShift')]
    public function test_duties_may_not_overlap_across_midnight(string $date, string $from, string $to, bool $isAllowed): void
    {
        $this->roster('2026-12-22', '22:00', '06:00');

        $response = $this->actingAs($this->owner)->post(route('admin.doctor-rosters.store'), $this->duty(['roster_date' => $date, 'start_time' => $from, 'end_time' => $to]));

        $isAllowed ? $response->assertSessionHasNoErrors() : $response->assertSessionHasErrors('start_time');
        $this->assertSame($isAllowed ? 2 : 1, DoctorRoster::query()->count());
    }

    /**
     * @return array<string, array{string, string, string, bool}>
     */
    public static function dutiesAroundANightShift(): array
    {
        return [
            'the next morning, before it ends'  => ['2026-12-23', '05:00', '09:00', false],
            'the next morning, after it ends'   => ['2026-12-23', '06:00', '09:00', true],
            'the night before, into the shift'  => ['2026-12-21', '23:00', '22:30', false],
            'the same evening, before it opens' => ['2026-12-22', '17:00', '22:00', true],
        ];
    }

    public function test_weekly_hours_may_not_overlap_from_saturday_night_into_sunday(): void
    {
        $hours = fn (int $day, string $from, string $to) => $this->actingAs($this->owner)->post(route('admin.doctor-availabilities.store'), [
            'hospital_id' => $this->hospital->id, 'department_id' => $this->department->id, 'doctor_id' => $this->chamber->doctor_id,
            'day_of_week' => $day, 'start_time' => $from, 'end_time' => $to, 'slot_duration' => 15, 'is_available' => true,
        ]);

        $hours(6, '20:00', '02:00')->assertSessionHasNoErrors();
        $hours(0, '01:00', '04:00')->assertSessionHasErrors('start_time');
        $hours(0, '02:00', '04:00')->assertSessionHasNoErrors();
        $this->assertSame(2, DoctorAvailability::query()->count());
    }

    public function test_a_duty_can_be_corrected_but_not_moved_to_another_hospital(): void
    {
        $duty = $this->roster('2026-12-22', '09:00', '12:00');
        $save = fn (array $changes) => $this->actingAs($this->owner)->put(route('admin.doctor-rosters.update', $duty), $this->duty($changes));

        $save(['end_time' => '13:00', 'room_label' => '204'])->assertSessionHasNoErrors();
        $this->assertSame(['13:00', '204'], [substr($duty->fresh()->end_time, 0, 5), $duty->fresh()->room_label]);
        $save(['hospital_id' => Hospital::factory()->create()->id])->assertSessionHasErrors('roster');
        $save(['department_id' => Department::factory()->create()->id])->assertSessionHasErrors('roster');
    }

    public function test_approving_leave_warns_about_booked_patients_first(): void
    {
        Appointment::factory()->confirmed()->for($this->chamber, 'chamber')->create(['doctor_id' => $this->chamber->doctor_id, 'appointment_date' => '2026-12-28']);
        $leave = DoctorLeave::query()->create(['hospital_id' => $this->hospital->id, 'doctor_id' => $this->chamber->doctor_id, 'start_date' => '2026-12-27', 'end_date' => '2026-12-29', 'leave_type' => 'sick', 'status' => 'pending']);

        $this->actingAs($this->owner)->get(route('admin.doctor-roster.index'))->assertInertia(fn (Assert $page) => $page->where('leaves.data.0.booked', 1));
        $this->actingAs($this->owner)->patch(route('admin.doctor-leaves.approve', $leave))->assertSessionHasErrors('leave');
        $this->assertSame('pending', $leave->fresh()->status);
        $this->actingAs($this->owner)->patch(route('admin.doctor-leaves.approve', $leave), ['confirmed' => true])->assertSessionHasNoErrors();
        $this->assertSame('approved', $leave->fresh()->status);
    }

    #[DataProvider('lists')]
    public function test_the_hospital_downloads_its_own_lists(string $list): void
    {
        $mine = Appointment::factory()->for($this->chamber, 'chamber')->create(['appointment_date' => '2026-12-21']);
        $theirs = Appointment::factory()->create(['appointment_date' => '2026-12-21']);
        $this->roster('2026-12-21', '22:00', '02:00');

        $csv = $this->actingAs($this->owner)->get(route('hospital.export', ['list' => $list, 'format' => 'csv', 'from' => '2026-12-21', 'to' => '2026-12-21']))->assertOk()->streamedContent();
        $this->assertStringStartsWith("\xEF\xBB\xBF", $csv);
        $this->actingAs($this->owner)->get(route('hospital.export', ['list' => $list, 'format' => 'pdf']))->assertOk()->assertHeader('Content-Type', 'application/pdf');

        if ($list === 'appointments') {
            $this->assertStringContainsString($mine->appointment_number, $csv);
            $this->assertStringNotContainsString($theirs->appointment_number, $csv);
        }

        if ($list === 'roster') {
            $this->assertStringContainsString('02:00 (next day)', $csv);
        }
    }

    /**
     * @return array<string, array{string}>
     */
    public static function lists(): array
    {
        return ['appointments' => ['appointments'], 'queue' => ['queue'], 'roster' => ['roster'], 'blood stock' => ['blood-stock'], 'blood issues' => ['blood-issues']];
    }

    public function test_a_list_with_bangla_opens_as_a_page_to_print(): void
    {
        $patient = Patient::factory()->create(['name' => 'করিম উদ্দিন']);
        Appointment::factory()->for($this->chamber, 'chamber')->for($patient)->create(['appointment_date' => '2026-12-21']);

        $this->actingAs($this->owner)->get(route('hospital.export', ['list' => 'appointments', 'format' => 'pdf']))->assertOk()->assertSee('করিম উদ্দিন')->assertSee('window.print()', false);
    }

    private function roster(string $date, string $from, string $to): DoctorRoster
    {
        return DoctorRoster::query()->create($this->duty(['roster_date' => $date, 'start_time' => $from, 'end_time' => $to]));
    }

    /**
     * @param  array<string, mixed>  $changes
     * @return array<string, mixed>
     */
    private function duty(array $changes): array
    {
        return [
            'hospital_id' => $this->hospital->id, 'department_id' => $this->department->id, 'doctor_id' => $this->chamber->doctor_id,
            'roster_date' => '2026-12-22', 'start_time' => '09:00', 'end_time' => '12:00', 'status' => 'scheduled', ...$changes,
        ];
    }

    private function member(string $job): User
    {
        $user = $this->userWithRole($job);
        HospitalStaff::factory()->for($this->hospital)->for($user)->create();

        return $user;
    }

    private function userWithRole(string $role): User
    {
        $user = User::factory()->create();
        $user->assignRole($role);

        return $user;
    }
}
