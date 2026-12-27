<?php

namespace Tests\Feature;

use App\Models\Doctor;
use App\Models\User;
use App\Notifications\ApiPostActionNotification;
use App\Notifications\PharmacyNotice;
use App\Notifications\PostActionNotification;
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
            ->assertJsonPath('items.0.title', 'Second');

        $this->actingAs($user)->from('/x')->post(route('notifications.read-all'))->assertRedirect('/x');
        $this->actingAs($user)->getJson(route('notifications.recent'))->assertJson(['unread_count' => 0, 'items' => []]);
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
        $this->actingAs($this->user('Doctor'))->post(route('notifications.read-all'));

        $this->assertSame(1, $owner->unreadNotifications()->count());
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
