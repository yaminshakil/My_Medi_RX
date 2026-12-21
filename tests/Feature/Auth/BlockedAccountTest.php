<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\TestCase;

class BlockedAccountTest extends TestCase
{
    use RefreshDatabase;

    #[TestWith(['suspended'])]
    #[TestWith(['inactive'])]
    public function test_a_blocked_account_cannot_sign_in(string $status): void
    {
        $user = User::factory()->create(['status' => $status]);

        $this->post('/login', ['email' => $user->email, 'password' => 'password'])
            ->assertSessionHasErrors(['email' => __("auth.{$status}")]);

        $this->assertGuest();
    }

    public function test_a_wrong_password_does_not_reveal_that_the_account_is_blocked(): void
    {
        $user = User::factory()->create(['status' => 'suspended']);

        $this->post('/login', ['email' => $user->email, 'password' => 'wrong-password'])
            ->assertSessionHasErrors(['email' => __('auth.failed')]);
    }

    public function test_an_account_blocked_while_signed_in_is_signed_out(): void
    {
        $user = User::factory()->create();
        $this->post('/login', ['email' => $user->email, 'password' => 'password']);
        $this->assertAuthenticated();

        $user->update(['status' => 'suspended']);
        $this->app['auth']->forgetGuards();

        $this->get(route('dashboard'))
            ->assertRedirect(route('login'))
            ->assertSessionHas('status', __('auth.suspended'));
        $this->assertGuest();
    }

    public function test_a_mobile_token_stops_working_once_the_account_is_blocked(): void
    {
        $user = User::factory()->create()->refresh();
        $token = auth('api')->login($user);

        $this->withToken($token)->getJson('/api/v1/notifications')->assertOk();

        $user->update(['status' => 'suspended']);
        $this->app['auth']->forgetGuards();

        $this->withToken($token)->getJson('/api/v1/notifications')
            ->assertUnauthorized()
            ->assertJsonPath('message', __('auth.suspended'));
    }
}
