<?php

namespace Tests\Feature;

use App\Models\Doctor;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class RegistrationValidationTest extends TestCase
{
    use RefreshDatabase;

    private const STRONG_PASSWORD = 'Medi-Rx-2026!';

    protected function setUp(): void
    {
        parent::setUp();

        foreach (['Admin', 'Patient', 'Doctor'] as $role) {
            Role::findOrCreate($role, 'web');
            Role::findOrCreate($role, 'api');
        }
    }

    /**
     * @return array<string, array{0: string, 1: string}>
     */
    public static function weakPasswords(): array
    {
        return [
            'too short'     => ['Ab1!', 'at least 8 characters long'],
            'no upper case' => ['medirx-2026!', 'both uppercase and lowercase letters'],
            'no lower case' => ['MEDIRX-2026!', 'both uppercase and lowercase letters'],
            'no number'     => ['Medi-Rx-Pass!', 'include at least one number'],
            'no symbol'     => ['MediRx2026', 'include at least one symbol'],
        ];
    }

    #[DataProvider('weakPasswords')]
    public function test_weak_passwords_are_refused_with_a_message_saying_what_is_missing(string $password, string $expected): void
    {
        $this->post('/register', $this->form(['password' => $password, 'password_confirmation' => $password]))
            ->assertSessionHasErrors('password');

        $this->assertStringContainsString($expected, session('errors')->first('password'));
        $this->assertGuest();
    }

    public function test_a_strong_password_is_accepted(): void
    {
        $this->post('/register', $this->form())->assertSessionHasNoErrors();

        $this->assertAuthenticated();
    }

    public function test_doctors_must_give_a_bmdc_number_in_the_official_format(): void
    {
        $this->post('/register', $this->form(['registration_type' => 'Doctor']))
            ->assertSessionHasErrors(['bmdc_number' => 'Please enter your BMDC registration number. It is required for doctor accounts.']);

        $this->post('/register', $this->form(['registration_type' => 'Doctor', 'bmdc_number' => '12-ABC']))
            ->assertSessionHasErrors('bmdc_number');
        $this->assertStringContainsString('for example A-12345', session('errors')->first('bmdc_number'));
    }

    public function test_the_bmdc_number_is_stored_in_one_format_however_it_was_typed(): void
    {
        $this->post('/register', $this->form(['registration_type' => 'Doctor', 'bmdc_number' => ' a 12345 ']))
            ->assertSessionHasNoErrors();

        $this->assertSame('A-12345', Doctor::query()->sole()->registration_no);
    }

    public function test_the_same_bmdc_number_cannot_be_registered_twice_in_any_format(): void
    {
        $this->post('/register', $this->form(['registration_type' => 'Doctor', 'bmdc_number' => 'A-12345']));
        auth()->logout();

        $this->post('/register', $this->form([
            'email'             => 'second@example.com',
            'registration_type' => 'Doctor',
            'bmdc_number'       => 'a12345',
        ]))->assertSessionHasErrors(['bmdc_number' => 'This BMDC registration number is already registered. If it is yours, please contact support.']);
    }

    public function test_a_bmdc_number_left_over_from_switching_account_type_is_ignored(): void
    {
        $this->post('/register', $this->form(['registration_type' => 'Patient', 'bmdc_number' => 'not a number']))
            ->assertSessionHasNoErrors();

        $this->assertSame(0, Doctor::query()->count());
    }

    public function test_errors_explain_how_to_fix_the_problem(): void
    {
        User::factory()->create(['email' => 'taken@example.com']);

        $this->post('/register', $this->form([
            'email'                 => 'Taken@Example.com',
            'password_confirmation' => 'Something-else-1',
        ]))->assertSessionHasErrors([
            'email'                 => 'An account with this email address already exists. Please log in or reset your password.',
            'password_confirmation' => 'The passwords do not match. Please enter the same password in both fields.',
        ]);
    }

    public function test_the_mobile_api_uses_the_same_rules(): void
    {
        $this->postJson('/api/v1/auth/register', $this->form([
            'registration_type'     => 'Doctor',
            'bmdc_number'           => '12-ABC',
            'password'              => 'password',
            'password_confirmation' => 'password',
            'mobile'                => '01700000000',
        ]))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['bmdc_number', 'password']);
    }

    /**
     * @param  array<string, string>  $overrides
     * @return array<string, string>
     */
    private function form(array $overrides = []): array
    {
        return $overrides + [
            'first_name'            => 'Amina',
            'last_name'             => 'Rahman',
            'email'                 => 'amina@example.com',
            'password'              => self::STRONG_PASSWORD,
            'password_confirmation' => self::STRONG_PASSWORD,
            'registration_type'     => 'Patient',
        ];
    }
}
