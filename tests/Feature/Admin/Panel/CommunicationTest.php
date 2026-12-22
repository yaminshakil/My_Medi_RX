<?php

namespace Tests\Feature\Admin\Panel;

use App\Models\Announcement;
use App\Models\User;
use App\Services\Admin\AnnouncementDelivery;
use Illuminate\Support\Facades\Cache;
use Inertia\Testing\AssertableInertia;

class CommunicationTest extends AdminPanelTestCase
{
    /**
     * @param  array<string, mixed>  $changes
     * @return array<string, mixed>
     */
    private function form(array $changes = []): array
    {
        return ['title' => 'Eid holiday', 'body' => 'Closed on Friday.', 'level' => 'info', 'audience' => 'all', 'show_banner' => true, 'send_notification' => true, 'is_draft' => false, ...$changes];
    }

    public function test_a_notification_reaches_only_its_group_and_only_once(): void
    {
        $patient = $this->person('Patient');
        $blocked = $this->person('Patient', ['status' => 'suspended']);
        $doctor = $this->doctor();

        $this->actingAs($this->admin)->post(route('admin.announcements.store'), $this->form(['audience' => 'patients', 'level' => 'critical']))->assertSessionHasNoErrors();
        app(AnnouncementDelivery::class)->sendDue();

        $this->assertSame(1, $patient->notifications()->count());
        $this->assertSame('Eid holiday', $patient->notifications()->first()->data['title']);
        $this->assertSame(0, $doctor->notifications()->count());
        $this->assertSame(0, $blocked->notifications()->count());
        $this->assertSame(1, Announcement::query()->sole()->notified_count);
    }

    public function test_the_banner_is_shown_to_the_group_in_their_language(): void
    {
        Announcement::factory()->create(['title' => 'For doctors', 'title_bn' => 'ডাক্তারদের জন্য', 'audience' => 'doctors']);
        Announcement::factory()->create(['title' => 'Draft', 'is_draft' => true]);
        Announcement::factory()->create(['title' => 'Over', 'starts_at' => now()->subDays(2), 'ends_at' => now()->subDay()]);

        $this->actingAs($this->person('Patient'))->get(route('dashboard'))->assertInertia(fn (AssertableInertia $page) => $page->has('banners', 0));
        $this->actingAs($this->doctor())->withSession(['locale' => 'bn'])->get(route('doctor.profile'))
            ->assertInertia(fn (AssertableInertia $page) => $page->has('banners', 1)->where('banners.0.title', 'ডাক্তারদের জন্য'));
    }

    public function test_a_scheduled_announcement_waits_and_then_goes_out_on_any_visit(): void
    {
        $patient = $this->person('Patient');
        $this->actingAs($this->admin)->post(route('admin.announcements.store'), $this->form(['starts_at' => now()->addHour()->toIso8601String()]))->assertSessionHasNoErrors();
        $this->assertSame(0, $patient->notifications()->count());

        $this->travel(2)->hours();
        Cache::flush();
        $this->actingAs($patient)->get(route('dashboard'))->assertOk();
        $this->assertSame(1, $patient->notifications()->count());
    }

    public function test_the_app_gets_the_same_announcements(): void
    {
        Announcement::factory()->create(['title' => 'All', 'title_bn' => 'সবাই']);
        Announcement::factory()->create(['audience' => 'doctors']);

        $this->getJson('/api/v1/announcements')->assertUnauthorized();
        $this->actingAs($this->person('Patient'), 'api')->getJson('/api/v1/announcements?lang=bn')->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.title', 'সবাই');
    }

    public function test_the_form_refuses_mistakes(): void
    {
        $this->actingAs($this->admin);

        $this->post(route('admin.announcements.store'), $this->form(['link' => 'https://evil.example']))->assertSessionHasErrors('link');
        $this->post(route('admin.announcements.store'), $this->form(['link' => '//evil.example']))->assertSessionHasErrors('link');
        $this->post(route('admin.announcements.store'), $this->form(['show_banner' => false, 'send_notification' => false]))->assertSessionHasErrors('send_notification');
        $this->post(route('admin.announcements.store'), $this->form(['ends_at' => now()->subDay()->toIso8601String()]))->assertSessionHasErrors('ends_at');
        $this->assertSame(0, Announcement::query()->count());
    }

    public function test_the_group_cannot_change_after_sending(): void
    {
        $announcement = Announcement::factory()->create(['audience' => 'patients']);
        app(AnnouncementDelivery::class)->sendDue();

        $this->actingAs($this->admin)->put(route('admin.announcements.update', $announcement), $this->form(['audience' => 'doctors']))->assertSessionHasErrors('audience');
        $this->put(route('admin.announcements.update', $announcement), $this->form(['audience' => 'patients', 'title' => 'Corrected']))->assertSessionHasNoErrors();
        $this->assertSame('Corrected', $announcement->fresh()->title);
        $this->delete(route('admin.announcements.destroy', $announcement));
        $this->assertModelMissing($announcement);
    }

    public function test_maintenance_closes_the_site_for_everyone_but_staff(): void
    {
        $patient = $this->person('Patient');
        $this->actingAs($this->admin)->put(route('admin.maintenance.update'), ['on' => true, 'message' => 'Back at 5 pm', 'until' => now()->addHours(2)->toIso8601String()])->assertSessionHasNoErrors();

        $this->get(route('admin.maintenance.show'))->assertOk();
        $this->actingAs($this->staff(['staff.logs.view']))->get(route('dashboard'))->assertOk();
        $this->actingAs($patient)->get(route('dashboard'))->assertStatus(503)
            ->assertInertia(fn (AssertableInertia $page) => $page->component('Maintenance')->where('notice.message', 'Back at 5 pm'));
        $this->actingAs($patient, 'api')->getJson('/api/v1/notifications')->assertStatus(503)->assertJsonPath('code', 'MAINTENANCE');
        $this->getJson('/api/v1/settings')->assertOk();

        $this->app['auth']->forgetGuards();
        $this->get('/login')->assertOk();

        $this->travel(3)->hours();
        $this->actingAs($patient)->get(route('dashboard'))->assertOk();
    }

    public function test_maintenance_can_be_turned_off(): void
    {
        $this->actingAs($this->admin)->put(route('admin.maintenance.update'), ['on' => true]);
        $this->actingAs($this->person('Patient'))->get(route('dashboard'))->assertStatus(503);
        $this->actingAs($this->admin)->put(route('admin.maintenance.update'), ['on' => false]);
        $this->actingAs(User::query()->whereHas('roles', fn ($query) => $query->where('name', 'Patient'))->first())->get(route('dashboard'))->assertOk();
    }
}
