<?php

namespace Tests\Feature\Auth;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class RegistrationTest extends TestCase
{
    use RefreshDatabase;

    public function test_registration_screen_can_be_rendered(): void
    {
        $response = $this->get('/register');

        $response->assertStatus(200);
    }

    public function test_new_users_can_register(): void
    {
        Role::findOrCreate('Patient', 'web');

        $response = $this->post('/register', [
            'first_name'            => 'Test',
            'last_name'             => 'User',
            'registration_type'     => 'Patient',
            'email'                 => 'test@example.com',
            'password'              => 'Medi-Rx-2026!',
            'password_confirmation' => 'Medi-Rx-2026!',
        ]);

        $this->assertAuthenticated();
        $response->assertRedirect(route('dashboard', absolute: false));
    }
}
