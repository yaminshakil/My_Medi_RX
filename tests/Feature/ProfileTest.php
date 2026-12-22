<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ProfileTest extends TestCase
{
    use RefreshDatabase;

    public function test_profile_page_is_displayed(): void
    {
        $user = User::factory()->create();

        $response = $this
            ->actingAs($user)
            ->get('/admin/settings/profile');

        $response->assertOk();
    }

    public function test_profile_information_can_be_updated(): void
    {
        $user = User::factory()->create();

        $response = $this
            ->actingAs($user)
            ->patch('/admin/settings/profile', [
                'first_name' => 'Test',
                'last_name'  => 'User',
                'email'      => 'test@example.com',
            ]);

        $response
            ->assertSessionHasNoErrors()
            ->assertRedirect('/admin/settings/profile');

        $user->refresh();

        $this->assertSame('Test User', $user->name);
        $this->assertSame('test@example.com', $user->email);
        $this->assertNull($user->email_verified_at);
    }

    public function test_email_verification_status_is_unchanged_when_the_email_address_is_unchanged(): void
    {
        $user = User::factory()->create();

        $response = $this
            ->actingAs($user)
            ->patch('/admin/settings/profile', [
                'first_name' => 'Test',
                'last_name'  => 'User',
                'email'      => $user->email,
            ]);

        $response
            ->assertSessionHasNoErrors()
            ->assertRedirect('/admin/settings/profile');

        $this->assertNotNull($user->refresh()->email_verified_at);
    }

    public function test_user_can_delete_their_account(): void
    {
        $user = User::factory()->create();

        $response = $this
            ->actingAs($user)
            ->delete('/admin/settings/profile', [
                'password' => 'password',
            ]);

        $response
            ->assertSessionHasNoErrors()
            ->assertRedirect('/');

        $this->assertGuest();
        $this->assertNull($user->fresh());
    }

    public function test_correct_password_must_be_provided_to_delete_account(): void
    {
        $user = User::factory()->create();

        $response = $this
            ->actingAs($user)
            ->from('/admin/settings/profile')
            ->delete('/admin/settings/profile', [
                'password' => 'wrong-password',
            ]);

        $response
            ->assertSessionHasErrors('password')
            ->assertRedirect('/admin/settings/profile');

        $this->assertNotNull($user->fresh());
    }

    public function test_a_mobile_number_is_saved_in_one_form_and_belongs_to_one_account(): void
    {
        $user = User::factory()->create();
        $details = ['first_name' => 'Test', 'last_name' => 'User', 'email' => $user->email];

        $this->actingAs($user)
            ->patch('/admin/settings/profile', [...$details, 'mobile' => '+880 1712-345678'])
            ->assertSessionHasNoErrors();
        $this->assertSame('01712345678', $user->refresh()->mobile);

        User::factory()->create(['mobile' => '8801812345678']);

        foreach (['01812345678', '12345'] as $refused) {
            $this->patch('/admin/settings/profile', [...$details, 'mobile' => $refused])
                ->assertSessionHasErrors('mobile');
        }
        $this->assertSame('01712345678', $user->refresh()->mobile);
    }
}
