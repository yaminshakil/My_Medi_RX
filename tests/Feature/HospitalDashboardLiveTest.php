<?php

namespace Tests\Feature;

use App\Models\Appointment;
use App\Models\Department;
use App\Models\DischargeSummary;
use App\Models\DoctorChamber;
use App\Models\DoctorLeave;
use App\Models\DoctorRoster;
use App\Models\Hospital;
use App\Models\Patient;
use App\Models\PatientDocument;
use App\Models\Prescription;
use App\Models\QueueToken;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class HospitalDashboardLiveTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo('2026-12-15 10:00:00');
    }

    public function test_metrics_count_this_hospitals_patients_appointments_and_queue(): void
    {
        [$owner, $hospital, $chamber] = $this->hospitalWithDoctor();
        Appointment::factory()->for($chamber, 'chamber')->completed()->create(['appointment_date' => today()]);
        Appointment::factory()->for($chamber, 'chamber')->confirmed()->create(['appointment_date' => today()]);
        Appointment::factory()->for($chamber, 'chamber')->create(['appointment_date' => today(), 'status' => 'pending']);
        Appointment::factory()->for($chamber, 'chamber')->cancelled()->create(['appointment_date' => today()]);
        Appointment::factory()->for($chamber, 'chamber')->create(['appointment_date' => today()->subDays(3)]);
        QueueToken::factory()->for($chamber, 'chamber')->create(['token_number' => 1]);
        QueueToken::factory()->for($chamber, 'chamber')->create(['token_number' => 2]);
        QueueToken::factory()->for($chamber, 'chamber')->inConsultation()->create(['token_number' => 3]);
        PatientDocument::factory()->for($hospital)->create();
        Appointment::factory()->create(['appointment_date' => today()]);

        $this->actingAs($owner)
            ->get(route('dashboard'))
            ->assertInertia(fn (Assert $page) => $page
                ->where('live.metrics.registeredPatients', 9)
                ->where('live.metrics.appointmentsToday', 4)
                ->where('live.metrics.completedToday', 1)
                ->where('live.metrics.remainingToday', 2)
                ->where('live.metrics.waitingNow', 2)
                ->where('live.metrics.withDoctorNow', 1)
            );
    }

    public function test_on_duty_marks_each_rostered_shift_against_the_current_time(): void
    {
        [$owner, $hospital] = $this->hospitalWithDoctor();
        $department = Department::factory()->for($hospital)->create(['name' => 'Cardiology']);
        $now = $this->doctor('Nadia', 'Islam');
        $later = $this->doctor('Rafiq', 'Ahmed');
        $finished = $this->doctor('Sumi', 'Das');
        $onLeave = $this->doctor('Karim', 'Uddin');
        $cancelled = $this->doctor('Tania', 'Haque');

        $this->roster($hospital, $department, $now, '08:00', '12:00', ['room_label' => 'Room 4']);
        $this->roster($hospital, $department, $later, '14:00', '18:00');
        $this->roster($hospital, $department, $finished, '06:00', '09:00');
        $this->roster($hospital, $department, $onLeave, '09:00', '13:00');
        $this->roster($hospital, $department, $cancelled, '09:00', '13:00', ['status' => 'cancelled']);
        $this->roster(Hospital::factory()->create(), Department::factory()->create(), $this->doctor('Other', 'Hospital'), '09:00', '13:00');
        $this->leave($hospital, $onLeave, 'approved');
        $this->leave($hospital, $later, 'pending');

        $this->actingAs($owner)
            ->get(route('dashboard'))
            ->assertInertia(fn (Assert $page) => $page
                ->has('live.onDuty', 4)
                ->where('live.onDuty.0.doctor', 'Nadia Islam')
                ->where('live.onDuty.0.state', 'on_duty')
                ->where('live.onDuty.0.room', 'Room 4')
                ->where('live.onDuty.0.department', 'Cardiology')
                ->where('live.onDuty.1.doctor', 'Rafiq Ahmed')
                ->where('live.onDuty.1.state', 'later')
                ->where('live.onDuty.2.doctor', 'Sumi Das')
                ->where('live.onDuty.2.state', 'finished')
                ->where('live.onDuty.3.doctor', 'Karim Uddin')
                ->where('live.onDuty.3.state', 'on_leave')
                ->where('live.metrics.doctorsOnDutyNow', 1)
                ->where('live.metrics.doctorsRosteredToday', 3)
                ->where('live.metrics.doctorsOnLeave', 1)
            );
    }

    public function test_a_doctor_on_leave_without_a_shift_is_still_listed(): void
    {
        [$owner, $hospital] = $this->hospitalWithDoctor();
        $this->leave($hospital, $this->doctor('Mina', 'Roy'), 'approved');

        $this->actingAs($owner)
            ->get(route('dashboard'))
            ->assertInertia(fn (Assert $page) => $page
                ->has('live.onDuty', 1)
                ->where('live.onDuty.0.doctor', 'Mina Roy')
                ->where('live.onDuty.0.state', 'on_leave')
            );
    }

    public function test_activity_feed_lists_recent_events_newest_first(): void
    {
        [$owner, $hospital, $chamber] = $this->hospitalWithDoctor();
        $patient = Patient::factory()->create(['name' => 'Rahima Begum']);

        $this->travelTo('2026-12-15 08:00:00');
        Appointment::factory()->for($chamber, 'chamber')->for($patient)->create(['appointment_date' => today()]);
        $this->travelTo('2026-12-15 08:30:00');
        QueueToken::factory()->for($chamber, 'chamber')->for($patient)->create(['checked_in_at' => now(), 'token_number' => 7]);
        $this->travelTo('2026-12-15 09:00:00');
        QueueToken::factory()->for($chamber, 'chamber')->for($patient)->create(['status' => 'completed', 'finished_at' => now(), 'checked_in_at' => now()->subHours(3), 'token_number' => 8]);
        $this->travelTo('2026-12-15 09:10:00');
        Prescription::factory()->for($patient)->create(['chamber_id' => $chamber->id]);
        $this->travelTo('2026-12-15 09:20:00');
        PatientDocument::factory()->for($hospital)->for($patient)->create(['title' => 'Chest X-ray', 'category' => 'imaging']);
        $this->travelTo('2026-12-15 09:40:00');
        DischargeSummary::factory()->for($hospital)->for($patient)->finalized()->create(['final_diagnosis' => 'Pneumonia']);
        $this->travelTo('2026-12-15 10:00:00');

        Appointment::factory()->create();
        $this->travelTo('2026-12-05 10:00:00');
        Appointment::factory()->for($chamber, 'chamber')->create();
        $this->travelTo('2026-12-15 10:00:00');

        $this->actingAs($owner)
            ->get(route('dashboard'))
            ->assertInertia(fn (Assert $page) => $page
                ->has('live.activity', 7)
                ->where('live.activity.0.type', 'discharge')
                ->where('live.activity.0.title', 'Patient discharged: Rahima Begum')
                ->where('live.activity.0.detail', 'Pneumonia')
                ->where('live.activity.1.type', 'document')
                ->where('live.activity.1.title', 'Imaging (X-ray, CT, MRI, ultrasound) uploaded: Chest X-ray')
                ->where('live.activity.2.type', 'prescription')
                ->where('live.activity.3.type', 'consultation')
                ->where('live.activity.4.type', 'check_in')
                ->where('live.activity.4.title', 'Checked in: Rahima Begum (token 7)')
                ->where('live.activity.5.type', 'booking')
                ->where('live.activity.6.title', 'Checked in: Rahima Begum (token 8)')
            );
    }

    public function test_polling_reloads_only_the_live_data(): void
    {
        [$owner] = $this->hospitalWithDoctor();

        $this->actingAs($owner)
            ->get(route('dashboard'))
            ->assertInertia(fn (Assert $page) => $page
                ->has('live.metrics')
                ->reloadOnly('live', fn (Assert $reload) => $reload
                    ->has('live.activity')
                    ->missing('stats')
                    ->missing('chambers')
                )
            );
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

    private function doctor(string $firstName, string $lastName): User
    {
        return User::factory()->create(['first_name' => $firstName, 'last_name' => $lastName]);
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function roster(Hospital $hospital, Department $department, User $doctor, string $from, string $to, array $attributes = []): void
    {
        DoctorRoster::query()->create([
            'hospital_id'   => $hospital->id,
            'department_id' => $department->id,
            'doctor_id'     => $doctor->id,
            'roster_date'   => today(),
            'start_time'    => "{$from}:00",
            'end_time'      => "{$to}:00",
            'status'        => 'scheduled',
            ...$attributes,
        ]);
    }

    private function leave(Hospital $hospital, User $doctor, string $status): void
    {
        DoctorLeave::query()->create([
            'hospital_id' => $hospital->id,
            'doctor_id'   => $doctor->id,
            'start_date'  => today()->subDay(),
            'end_date'    => today()->addDay(),
            'leave_type'  => 'sick',
            'status'      => $status,
        ]);
    }
}
