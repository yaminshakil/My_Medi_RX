<?php

namespace Tests\Feature;

use App\Models\Appointment;
use App\Models\Doctor;
use App\Models\Hospital;
use App\Models\Pharmacy;
use App\Models\PharmacyPrescriptionOrder;
use App\Models\Prescription;
use App\Models\User;
use App\Notifications\ApiPostActionNotification;
use App\Notifications\AppointmentBookedNotification;
use App\Notifications\HospitalSubmitted;
use App\Notifications\PharmacyNotice;
use App\Notifications\PostActionNotification;
use App\Notifications\PrescriptionIssuedNotification;
use App\Notifications\UserRegisteredNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia as Assert;
use PHPUnit\Framework\Attributes\TestWith;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class NotificationBoxTest extends TestCase
{
    use RefreshDatabase;

    #[TestWith(['Admin'])]
    #[TestWith(['Doctor'])]
    #[TestWith(['Patient'])]
    #[TestWith(['Pharmacy'])]
    #[TestWith(['Hospital'])]
    public function test_every_role_can_read_its_own_notifications(string $role): void
    {
        $user = $this->user($role);
        $this->tell($user, 'First');
        $this->tell($user, 'Second');
        $first = $user->notifications()->where('data->title', 'First')->sole();

        $this->actingAs($user)->get(route('notifications.index'))->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('Notifications/Index')->has('list.data', 2)->where('notifications.unread_count', 2));

        $this->actingAs($user)->from('/x')->post(route('notifications.read', $first->id))->assertRedirect('/x');
        $this->actingAs($user)->getJson(route('notifications.recent'))->assertOk()
            ->assertJsonPath('unread_count', 1)
            ->assertJsonPath('items.0.title', 'Second')
            ->assertJsonPath('items.0.is_read', false)
            ->assertJsonPath('items.1.is_read', true);
        $this->actingAs($user)->get(route('notifications.index', ['show' => 'unread']))
            ->assertInertia(fn (Assert $page) => $page->has('list.data', 1)->where('list.data.0.title', 'Second')->where('total', 2));
        $this->actingAs($user)->get(route('notifications.index', ['show' => 'read']))
            ->assertInertia(fn (Assert $page) => $page->has('list.data', 1)->where('list.data.0.title', 'First'));

        $this->actingAs($user)->from('/x')->post(route('notifications.unread', $first->id))->assertRedirect('/x');
        $this->assertSame(2, $user->unreadNotifications()->count());

        $this->actingAs($user)->from('/x')->post(route('notifications.read-all'))->assertRedirect('/x');
        $this->actingAs($user)->getJson(route('notifications.recent'))->assertJsonPath('unread_count', 0)->assertJsonCount(2, 'items');
        $this->assertSame(2, $user->notifications()->count());
    }

    public function test_receipts_do_not_hide_what_matters(): void
    {
        $admin = $this->user('Admin');
        $this->tell($admin, 'Hospital waiting for approval');
        $this->travel(1)->hours();
        foreach (range(1, 12) as $number) {
            $admin->notifyNow(new PostActionNotification("Action {$number}", '/'), ['database']);
        }
        $admin->notifyNow(new ApiPostActionNotification('Action'));

        $this->actingAs($admin)->getJson(route('notifications.recent'))
            ->assertJsonPath('unread_count', 1)
            ->assertJsonPath('items.0.title', 'Hospital waiting for approval');
        $this->assertSame(14, $admin->notifications()->count());
    }

    public function test_nobody_can_mark_another_persons_notification(): void
    {
        $owner = $this->user('Patient');
        $this->tell($owner, 'Private');

        $this->actingAs($this->user('Admin'))->post(route('notifications.read', $owner->notifications()->sole()->id))->assertNotFound();
        $this->actingAs($this->user('Admin'))->post(route('notifications.unread', $owner->notifications()->sole()->id))->assertNotFound();
        $this->actingAs($this->user('Doctor'))->post(route('notifications.read-all'));

        $this->assertSame(1, $owner->unreadNotifications()->count());
    }

    public function test_a_doctor_sees_the_appointment_as_it_is_now(): void
    {
        $appointment = Appointment::factory()->create(['appointment_date' => '2026-12-30', 'appointment_time' => '15:30:00']);
        $doctor = $appointment->doctor->assignRole(Role::findOrCreate('Doctor', 'web'));
        $doctor->notifyNow(new AppointmentBookedNotification($appointment), ['database']);
        $appointment->update(['status' => 'cancelled']);

        $details = $this->details($doctor);

        $this->assertSame($appointment->patient->name, $details['patient']);
        $this->assertSame('2026-12-30', $details['date']);
        $this->assertSame('15:30:00', $details['time']);
        $this->assertSame('cancelled', $details['status']);
    }

    public function test_a_record_of_someone_else_is_not_shown(): void
    {
        $appointment = Appointment::factory()->create();
        $hospital = Hospital::factory()->create();
        $stranger = $this->user('Patient');
        $stranger->notifyNow(new AppointmentBookedNotification($appointment), ['database']);
        $stranger->notifyNow(new HospitalSubmitted($hospital), ['database']);
        $stranger->notifyNow(new UserRegisteredNotification($appointment->doctor), ['database']);

        $this->actingAs($stranger)->get(route('notifications.index'))->assertOk()
            ->assertInertia(fn (Assert $page) => $page->has('list.data', 3)
                ->where('list.data.0.details', [])->where('list.data.1.details', [])->where('list.data.2.details', []));
    }

    public function test_an_administrator_sees_who_registered_and_which_facility_waits(): void
    {
        $admin = $this->user('Admin');
        $patient = $this->user('Patient');
        $hospital = Hospital::factory()->create();
        $pharmacy = Pharmacy::factory()->create();
        $doctor = Doctor::query()->where('user_id', $this->user('Doctor')->id)->sole();

        foreach ([
            [new UserRegisteredNotification($patient), 'email', $patient->email],
            [new HospitalSubmitted($hospital), 'name', $hospital->hospital_name],
            [new PharmacyNotice('pharmacy_submitted', 'x', 'x', route('admin.pharmacies.show', $pharmacy->id, false)), 'name', $pharmacy->name],
            [new PharmacyNotice('doctor_documents', 'x', 'x', route('admin.doctor-verifications.show', $doctor->id, false)), 'bmdc', 'A-10001'],
        ] as [$notice, $name, $value]) {
            $admin->notifications()->delete();
            $admin->notifyNow($notice, ['database']);

            $this->assertSame($value, $this->details($admin)[$name]);
        }
    }

    public function test_a_prescription_notification_opens_a_website_page(): void
    {
        $prescription = Prescription::factory()->create();
        $patient = $this->user('Patient');
        $prescription->patient->update(['user_id' => $patient->id]);
        $patient->notifyNow(new PrescriptionIssuedNotification((string) $prescription->id, 'RX-1', 'Rahim', "/api/v1/prescriptions/{$prescription->id}"));

        $this->assertSame((string) $prescription->prescription_number, $this->details($patient)['number']);
        $this->actingAs($patient)->getJson(route('notifications.recent'))->assertJsonPath('items.0.url', '/admin/prescriptions');
    }

    public function test_a_pharmacy_sees_the_prescription_it_received(): void
    {
        $pharmacy = Pharmacy::factory()->create();
        $prescription = Prescription::factory()->create();
        $order = PharmacyPrescriptionOrder::query()->create(['pharmacy_id' => $pharmacy->id, 'prescription_id' => $prescription->id, 'status' => 'received', 'received_at' => now()]);
        $owner = $pharmacy->owner->assignRole(Role::findOrCreate('Pharmacy', 'web'));
        $owner->notifyNow(new PharmacyNotice('pharmacy_prescription_received', 'x', 'x', route('pharmacy.prescriptions.show', $order->id, false)), ['database']);

        $this->assertSame($prescription->patient->name, $this->details($owner)['patient']);
    }

    public function test_a_visitor_gets_no_notifications(): void
    {
        $this->getJson(route('notifications.recent'))->assertUnauthorized();
        $this->get(route('notifications.index'))->assertRedirect(route('login'));
    }

    public function test_administrators_hear_about_a_registration_on_the_website(): void
    {
        Notification::fake([UserRegisteredNotification::class]);
        $admin = $this->user('Admin');
        $patient = $this->user('Patient');

        $this->post(route('register'), [
            'first_name'            => 'Rahima',
            'last_name'             => 'Begum',
            'email'                 => 'rahima@example.test',
            'password'              => 'Str0ng!Pass-word9',
            'password_confirmation' => 'Str0ng!Pass-word9',
            'registration_type'     => 'Patient',
        ])->assertSessionHasNoErrors();

        Notification::assertSentTo($admin, fn (UserRegisteredNotification $notice): bool => $notice->toDatabase($admin)['message'] === 'Rahima Begum registered as a Patient.');
        Notification::assertNotSentTo($patient, UserRegisteredNotification::class);
    }

    /** @return array<string, string> What the page shows about the newest notification */
    private function details(User $user): array
    {
        $page = $this->actingAs($user)->get(route('notifications.index'))->assertOk()->viewData('page');

        return array_column($page['props']['list']['data'][0]['details'], 'value', 'name');
    }

    private function user(string $role): User
    {
        $user = User::factory()->create()->assignRole(Role::findOrCreate($role, 'web'));

        if ($role === 'Doctor') {
            // Still waiting for approval, and notifications work all the same.
            Doctor::query()->create(['user_id' => $user->id, 'registration_no' => 'A-10001']);
        }

        return $user;
    }

    private function tell(User $user, string $title): void
    {
        $user->notifyNow(new PharmacyNotice('x', $title, 'Text', '/'), ['database']);
    }
}
