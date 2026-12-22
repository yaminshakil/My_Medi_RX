<?php

namespace Tests\Feature;

use App\Enums\QueueTokenStatus;
use App\Models\Appointment;
use App\Models\DoctorChamber;
use App\Models\Hospital;
use App\Models\Patient;
use App\Models\QueueToken;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class OpdQueueTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        // NotifyAdminsOfSuccessfulPost looks up the Admin role after every successful POST.
        Role::firstOrCreate(['name' => 'Admin', 'guard_name' => 'web']);
    }

    public function test_guest_is_redirected_to_login(): void
    {
        $this->get('/admin/opd-queue')->assertRedirect('/login');
    }

    public function test_returns_403_for_a_signed_in_patient(): void
    {
        $this->actingAs($this->userWithRole('Patient'))
            ->get('/admin/opd-queue')
            ->assertForbidden();
    }

    public function test_check_in_numbers_tokens_per_doctor_and_confirms_the_appointment(): void
    {
        [$owner, $hospital] = $this->hospitalAccount();
        $cardiologist = DoctorChamber::factory()->for($hospital)->create();
        $pediatrician = DoctorChamber::factory()->for($hospital)->create();
        $first = Appointment::factory()->for($cardiologist, 'chamber')->create();
        $second = Appointment::factory()->for($cardiologist, 'chamber')->create();
        $otherDoctor = Appointment::factory()->for($pediatrician, 'chamber')->create();

        foreach ([$first, $second, $otherDoctor] as $appointment) {
            $this->actingAs($owner)
                ->post('/admin/opd-queue/check-in', ['appointment_id' => $appointment->id])
                ->assertRedirect()
                ->assertSessionHasNoErrors();
        }

        $this->assertSame(1, QueueToken::query()->where('appointment_id', $first->id)->value('token_number'));
        $this->assertSame(2, QueueToken::query()->where('appointment_id', $second->id)->value('token_number'));
        $this->assertSame(1, QueueToken::query()->where('appointment_id', $otherDoctor->id)->value('token_number'));
        $this->assertSame('confirmed', $first->fresh()->status);
    }

    public function test_refuses_to_check_in_the_same_appointment_twice(): void
    {
        [$owner, $hospital] = $this->hospitalAccount();
        $appointment = Appointment::factory()->for(DoctorChamber::factory()->for($hospital), 'chamber')->create();

        $this->actingAs($owner)->post('/admin/opd-queue/check-in', ['appointment_id' => $appointment->id]);

        $this->actingAs($owner)
            ->post('/admin/opd-queue/check-in', ['appointment_id' => $appointment->id])
            ->assertSessionHasErrors(['appointment_id' => 'This patient is already checked in.']);

        $this->assertSame(1, QueueToken::query()->count());
    }

    public function test_refuses_an_appointment_at_another_hospital(): void
    {
        [$owner] = $this->hospitalAccount();
        $elsewhere = Appointment::factory()->create();

        $this->actingAs($owner)
            ->post('/admin/opd-queue/check-in', ['appointment_id' => $elsewhere->id])
            ->assertSessionHasErrors(['appointment_id' => 'This appointment is not at this hospital.']);

        $this->assertDatabaseCount('queue_tokens', 0);
    }

    public function test_refuses_an_appointment_that_is_not_today(): void
    {
        [$owner, $hospital] = $this->hospitalAccount();
        $tomorrow = Appointment::factory()
            ->for(DoctorChamber::factory()->for($hospital), 'chamber')
            ->create(['appointment_date' => today()->addDay()]);

        $this->actingAs($owner)
            ->post('/admin/opd-queue/check-in', ['appointment_id' => $tomorrow->id])
            ->assertSessionHasErrors(['appointment_id' => 'Only today\'s appointments can be checked in.']);
    }

    public function test_walk_in_gets_the_next_token_and_cannot_join_the_same_queue_twice(): void
    {
        [$owner, $hospital] = $this->hospitalAccount();
        $chamber = DoctorChamber::factory()->for($hospital)->create();
        QueueToken::factory()->for($chamber, 'chamber')->create(['token_number' => 4]);
        $patient = Patient::factory()->create();

        $this->actingAs($owner)
            ->post('/admin/opd-queue/walk-in', ['chamber_id' => $chamber->id, 'patient_id' => $patient->uuid, 'priority' => 'urgent', 'notes' => 'High fever'])
            ->assertSessionHasNoErrors();

        $this->assertDatabaseHas('queue_tokens', [
            'patient_id'     => $patient->id,
            'token_number'   => 5,
            'priority'       => 'urgent',
            'appointment_id' => null,
            'notes'          => 'High fever',
            'created_by'     => $owner->id,
        ]);

        $this->actingAs($owner)
            ->post('/admin/opd-queue/walk-in', ['chamber_id' => $chamber->id, 'patient_id' => $patient->uuid])
            ->assertSessionHasErrors(['patient_id' => 'This patient is already in this doctor\'s queue.']);
    }

    public function test_walk_in_refuses_a_doctor_from_another_hospital(): void
    {
        [$owner] = $this->hospitalAccount();

        $this->actingAs($owner)
            ->post('/admin/opd-queue/walk-in', ['chamber_id' => DoctorChamber::factory()->create()->id, 'patient_id' => Patient::factory()->create()->uuid])
            ->assertSessionHasErrors(['chamber_id' => 'Choose a doctor who sees patients at this hospital.']);
    }

    public function test_walk_in_requires_a_doctor_and_a_patient(): void
    {
        [$owner] = $this->hospitalAccount();

        $this->actingAs($owner)
            ->post('/admin/opd-queue/walk-in', [])
            ->assertSessionHasErrors([
                'chamber_id' => 'Choose the doctor the patient will see.',
                'patient_id' => 'Find and choose the patient first.',
            ]);
    }

    public function test_call_next_serves_urgent_tokens_first_then_the_lowest_number(): void
    {
        [$owner, $hospital] = $this->hospitalAccount();
        $chamber = DoctorChamber::factory()->for($hospital)->create();
        $early = QueueToken::factory()->for($chamber, 'chamber')->create(['token_number' => 1]);
        $urgent = QueueToken::factory()->for($chamber, 'chamber')->urgent()->create(['token_number' => 3]);

        $this->actingAs($owner)
            ->post("/admin/opd-queue/doctors/{$chamber->doctor_id}/call-next", ['room' => 'Room 7'])
            ->assertSessionHasNoErrors();

        $urgent->refresh();
        $this->assertSame(QueueTokenStatus::Called, $urgent->status);
        $this->assertSame('Room 7', $urgent->room_label);
        $this->assertNotNull($urgent->called_at);
        $this->assertSame(QueueTokenStatus::Waiting, $early->fresh()->status);
    }

    public function test_call_next_waits_until_the_doctor_is_free(): void
    {
        [$owner, $hospital] = $this->hospitalAccount();
        $chamber = DoctorChamber::factory()->for($hospital)->create();
        QueueToken::factory()->for($chamber, 'chamber')->inConsultation()->create(['token_number' => 1]);
        $waiting = QueueToken::factory()->for($chamber, 'chamber')->create(['token_number' => 2]);

        $this->actingAs($owner)
            ->post("/admin/opd-queue/doctors/{$chamber->doctor_id}/call-next")
            ->assertSessionHasErrors(['queue' => 'Token 1 is still with the doctor. Finish or skip it first.']);

        $this->assertSame(QueueTokenStatus::Waiting, $waiting->fresh()->status);
    }

    public function test_call_next_reports_an_empty_queue(): void
    {
        [$owner, $hospital] = $this->hospitalAccount();
        $chamber = DoctorChamber::factory()->for($hospital)->create();

        $this->actingAs($owner)
            ->post("/admin/opd-queue/doctors/{$chamber->doctor_id}/call-next")
            ->assertSessionHasErrors(['queue' => 'Nobody is waiting for this doctor.']);
    }

    public function test_consultation_flow_completes_the_linked_appointment(): void
    {
        [$owner, $hospital] = $this->hospitalAccount();
        $chamber = DoctorChamber::factory()->for($hospital)->create();
        $appointment = Appointment::factory()->for($chamber, 'chamber')->confirmed()->create();
        $token = QueueToken::factory()->for($chamber, 'chamber')->called()->create(['appointment_id' => $appointment->id, 'patient_id' => $appointment->patient_id]);

        $this->actingAs($owner)->patch("/admin/opd-queue/tokens/{$token->id}/start")->assertSessionHasNoErrors();
        $this->actingAs($owner)->patch("/admin/opd-queue/tokens/{$token->id}/complete")->assertSessionHasNoErrors();

        $token->refresh();
        $this->assertSame(QueueTokenStatus::Completed, $token->status);
        $this->assertNotNull($token->started_at);
        $this->assertNotNull($token->finished_at);
        $this->assertSame('completed', $appointment->fresh()->status);
    }

    public function test_refuses_a_move_the_status_does_not_allow(): void
    {
        [$owner, $hospital] = $this->hospitalAccount();
        $token = QueueToken::factory()->for(DoctorChamber::factory()->for($hospital), 'chamber')->create(['token_number' => 6]);

        $this->actingAs($owner)
            ->patch("/admin/opd-queue/tokens/{$token->id}/complete")
            ->assertSessionHasErrors(['queue' => 'Token 6 is Waiting and cannot be moved to Completed.']);

        $this->assertSame(QueueTokenStatus::Waiting, $token->fresh()->status);
    }

    public function test_calling_a_specific_token_also_waits_until_the_doctor_is_free(): void
    {
        [$owner, $hospital] = $this->hospitalAccount();
        $chamber = DoctorChamber::factory()->for($hospital)->create();
        QueueToken::factory()->for($chamber, 'chamber')->called()->create(['token_number' => 1]);
        $waiting = QueueToken::factory()->for($chamber, 'chamber')->create(['token_number' => 2]);

        $this->actingAs($owner)
            ->patch("/admin/opd-queue/tokens/{$waiting->id}/call")
            ->assertSessionHasErrors(['queue' => 'Token 1 is still with the doctor. Finish or skip it first.']);
    }

    public function test_putting_a_called_token_back_clears_the_call(): void
    {
        [$owner, $hospital] = $this->hospitalAccount();
        $token = QueueToken::factory()->for(DoctorChamber::factory()->for($hospital), 'chamber')->called()->create(['room_label' => 'Room 2']);

        $this->actingAs($owner)->patch("/admin/opd-queue/tokens/{$token->id}/requeue")->assertSessionHasNoErrors();

        $token->refresh();
        $this->assertSame(QueueTokenStatus::Waiting, $token->status);
        $this->assertNull($token->called_at);
        $this->assertNull($token->room_label);
    }

    public function test_hospital_account_gets_404_for_another_hospitals_queue(): void
    {
        [$owner] = $this->hospitalAccount();
        $otherChamber = DoctorChamber::factory()->create();
        $otherToken = QueueToken::factory()->for($otherChamber, 'chamber')->create();

        $this->actingAs($owner)->patch("/admin/opd-queue/tokens/{$otherToken->id}/skip")->assertNotFound();
        $this->actingAs($owner)->post("/admin/opd-queue/doctors/{$otherChamber->doctor_id}/call-next")->assertNotFound();
        $this->actingAs($owner)->get('/admin/opd-queue?hospital_id='.$otherChamber->hospital_id)->assertNotFound();

        $this->assertSame(QueueTokenStatus::Waiting, $otherToken->fresh()->status);
    }

    public function test_patient_search_matches_partly_only_among_this_hospitals_patients(): void
    {
        [$owner, $hospital] = $this->hospitalAccount();
        $known = Patient::factory()->create(['name' => 'Karim Uddin', 'phone' => '01711111111']);
        Appointment::factory()->for(DoctorChamber::factory()->for($hospital), 'chamber')->for($known)->create();
        $stranger = Patient::factory()->create(['name' => 'Karim Ahmed', 'phone' => '01822222222']);

        $this->actingAs($owner)
            ->getJson('/admin/opd-queue/patients?search=Karim')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $known->id);

        $this->actingAs($owner)
            ->getJson('/admin/opd-queue/patients?search=01822222222')
            ->assertOk()
            ->assertJsonPath('data.0.id', $stranger->id);
    }

    public function test_patient_search_needs_at_least_three_characters(): void
    {
        [$owner] = $this->hospitalAccount();

        $this->actingAs($owner)
            ->getJson('/admin/opd-queue/patients?search=ka')
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['search' => 'Type at least 3 characters.']);
    }

    public function test_board_lists_the_queue_and_appointments_still_to_check_in(): void
    {
        [$owner, $hospital] = $this->hospitalAccount();
        $chamber = DoctorChamber::factory()->for($hospital)->create();
        $checkedIn = Appointment::factory()->for($chamber, 'chamber')->create();
        $notYet = Appointment::factory()->for($chamber, 'chamber')->create();
        QueueToken::factory()->for($chamber, 'chamber')->create(['appointment_id' => $checkedIn->id, 'token_number' => 1]);
        QueueToken::factory()->for($chamber, 'chamber')->called()->create(['token_number' => 2]);

        $this->actingAs($owner)
            ->get('/admin/opd-queue')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Admin/Hospitals/Queue/Index')
                ->where('board.stats.waiting', 1)
                ->where('board.stats.with_doctor', 1)
                ->where('board.doctors.0.current.token_number', 2)
                ->where('board.doctors.0.waiting.0.token_number', 1)
                ->has('board.awaitingCheckIn', 1)
                ->where('board.awaitingCheckIn.0.id', $notYet->id)
            );
    }

    public function test_waiting_room_screen_shows_token_numbers_without_patient_names(): void
    {
        [$owner, $hospital] = $this->hospitalAccount();
        $chamber = DoctorChamber::factory()->for($hospital)->create();
        $patient = Patient::factory()->create(['name' => 'Rahima Begum']);
        QueueToken::factory()->for($chamber, 'chamber')->for($patient)->called()->create(['token_number' => 12]);
        QueueToken::factory()->for($chamber, 'chamber')->create(['token_number' => 13]);

        $this->actingAs($owner)
            ->get('/admin/opd-queue/display')
            ->assertOk()
            ->assertDontSee('Rahima Begum')
            ->assertInertia(fn (Assert $page) => $page
                ->component('Admin/Hospitals/Queue/Display')
                ->where('doctors.0.now_serving', 12)
                ->where('doctors.0.status', 'called')
                ->where('doctors.0.next', [13])
            );
    }

    /**
     * @return array{0: User, 1: Hospital}
     */
    private function hospitalAccount(): array
    {
        $owner = $this->userWithRole('Hospital');

        return [$owner, Hospital::factory()->ownedBy($owner)->create()];
    }

    private function userWithRole(string $roleName): User
    {
        $user = User::factory()->create(['first_name' => $roleName, 'last_name' => 'User']);
        $user->roles()->attach(Role::firstOrCreate(['name' => $roleName, 'guard_name' => 'web']));

        return $user;
    }
}
