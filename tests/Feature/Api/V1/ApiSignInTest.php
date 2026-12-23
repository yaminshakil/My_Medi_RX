<?php

namespace Tests\Feature\Api\V1;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ApiSignInTest extends TestCase
{
    use RefreshDatabase;

    public function test_guessing_a_password_is_stopped_after_five_tries(): void
    {
        $user = User::factory()->create();
        $try = fn (string $password) => $this->postJson('/api/v1/auth/login', ['identifier' => $user->email, 'password' => $password]);

        foreach (range(1, 5) as $ignored) {
            $try('wrong')->assertUnauthorized();
        }

        $try('password')->assertTooManyRequests();
        $this->travel(61)->seconds();
        $try('password')->assertOk();
    }

    public function test_a_token_that_has_run_out_can_still_be_renewed(): void
    {
        $user = User::factory()->create();
        $token = auth('api')->login($user);
        $this->app['auth']->forgetGuards();
        $this->travel(2)->hours();

        $new = $this->withToken($token)->postJson('/api/v1/refresh-token')->assertOk()->json('data.tokens.accessToken');
        $this->assertNotSame($token, $new);
    }

    public function test_a_made_up_token_is_not_renewed(): void
    {
        $this->withToken('nonsense')->postJson('/api/v1/refresh-token')->assertUnauthorized();
    }

    public function test_a_suspended_account_cannot_renew_its_token(): void
    {
        $user = User::factory()->create();
        $token = auth('api')->login($user);
        $user->update(['status' => 'suspended']);
        $this->app['auth']->forgetGuards();

        $this->withToken($token)->postJson('/api/v1/refresh-token')->assertUnauthorized();
    }
}
