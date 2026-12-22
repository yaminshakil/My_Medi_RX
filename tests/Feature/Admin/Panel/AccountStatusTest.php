<?php

namespace Tests\Feature\Admin\Panel;

use Illuminate\Support\Facades\Hash;
use Inertia\Testing\AssertableInertia;

class AccountStatusTest extends AdminPanelTestCase
{
    public function test_a_suspended_account_is_signed_out_everywhere_and_can_return(): void
    {
        $patient = $this->person('Patient', ['password' => Hash::make('Safe-Secret-42!')]);

        $this->actingAs($this->admin)->patch(route('admin.users.status', $patient->id), ['status' => 'suspended'])->assertSessionHasErrors('reason');
        $this->patch(route('admin.users.status', $patient->id), ['status' => 'suspended', 'reason' => 'Fake account'])->assertSessionHasNoErrors();
        $patient->refresh();
        $this->assertSame(['suspended', 'Fake account'], [$patient->status, $patient->suspension_reason]);

        $this->actingAs($patient)->get(route('dashboard'))->assertRedirect(route('login'));
        $this->postJson('/api/v1/auth/login', ['identifier' => $patient->email, 'password' => 'Safe-Secret-42!'])->assertUnauthorized();

        $this->actingAs($this->admin)->patch(route('admin.users.status', $patient->id), ['status' => 'active'])->assertSessionHasNoErrors();
        $this->actingAs($patient->refresh())->get(route('dashboard'))->assertOk();
        $this->assertNull($patient->suspension_reason);
    }

    public function test_a_suspension_with_an_end_date_ends_by_itself(): void
    {
        $patient = $this->person('Patient');
        $this->actingAs($this->admin)->patch(route('admin.users.status', $patient->id), ['status' => 'suspended', 'reason' => 'Spam', 'until' => now()->addDays(3)->toIso8601String()])->assertSessionHasNoErrors();

        $this->actingAs($patient->refresh())->get(route('dashboard'))->assertRedirect(route('login'));
        $this->travel(4)->days();
        $this->actingAs($patient->fresh())->get(route('dashboard'))->assertOk();

        $this->actingAs($this->admin)->get(route('users.index', ['status' => 'suspended']))->assertInertia(fn (AssertableInertia $page) => $page->has('users.data', 0));
    }

    public function test_the_list_filters_by_status_and_finds_a_mobile_number(): void
    {
        $this->person('Patient', ['status' => 'suspended', 'mobile' => '01811112222']);
        $this->actingAs($this->admin);

        $this->get(route('users.index', ['status' => 'suspended']))->assertInertia(fn (AssertableInertia $page) => $page->has('users.data', 1)->where('users.data.0.status', 'suspended'));
        $this->get(route('users.index', ['search' => '01811112222']))->assertInertia(fn (AssertableInertia $page) => $page->has('users.data', 1)->where('users.data.0.mobile', '01811112222'));
    }

    public function test_an_admin_cannot_suspend_or_delete_their_own_account(): void
    {
        $this->actingAs($this->admin)->patch(route('admin.users.status', $this->admin->id), ['status' => 'suspended', 'reason' => 'x'])->assertForbidden();
        $this->delete(route('users.destroy', $this->admin->id));
        $this->assertModelExists($this->admin);
    }

    public function test_support_staff_do_not_see_a_doctors_patients(): void
    {
        $doctor = $this->doctor();

        $this->actingAs($this->staff(['staff.users.view']))->get(route('users.show', $doctor->id))
            ->assertInertia(fn (AssertableInertia $page) => $page->where('doctorAnalytics', null)->where('can.manage', false)->where('can.suspend', false));
    }
}
