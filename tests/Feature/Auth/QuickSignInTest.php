<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use App\Notifications\LoginCodeNotification;
use App\Notifications\PasswordResetOtpNotification;
use App\Services\WebPush\WebPushCrypto;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use PHPUnit\Framework\Attributes\TestWith;
use Spatie\Permission\Models\Role;
use Tests\SignsWithDevice;
use Tests\TestCase;

class QuickSignInTest extends TestCase
{
    use RefreshDatabase, SignsWithDevice;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        Notification::fake();
        $this->user = User::factory()->create(['mobile' => '01712345678'])->refresh();
        Role::findOrCreate('Doctor', 'web');
        $this->user->assignRole('Doctor');
    }

    #[TestWith(['01712345678'])]
    #[TestWith(['+880 1712-345678'])]
    #[TestWith(['০১৭১২৩৪৫৬৭৮'])]
    public function test_a_mobile_number_and_password_sign_in(string $typed): void
    {
        $this->post('/login', ['email' => $typed, 'password' => 'password']);

        $this->assertAuthenticatedAs($this->user, 'web');
    }

    public function test_a_number_shared_by_two_accounts_signs_in_neither(): void
    {
        User::factory()->create(['mobile' => '+8801712345678']);

        $this->post('/login', ['email' => '01712345678', 'password' => 'password'])->assertSessionHasErrors('email');

        $this->assertGuest('web');
    }

    public function test_the_emailed_code_signs_in_once(): void
    {
        $code = $this->requestCode();

        $this->postJson(route('login.code.use'), ['email' => '01712345678', 'code' => $code])->assertOk()->assertJsonStructure(['redirect']);
        $this->assertAuthenticatedAs($this->user, 'web');

        $this->post('/logout');
        $this->postJson(route('login.code.use'), ['email' => '01712345678', 'code' => $code])->assertUnprocessable();
        $this->assertGuest('web');
    }

    public function test_a_code_stops_working_after_five_wrong_tries_or_ten_minutes(): void
    {
        $code = $this->requestCode();
        $wrong = $code === '111111' ? '222222' : '111111';

        foreach (range(1, 5) as $try) {
            $this->postJson(route('login.code.use'), ['email' => $this->user->email, 'code' => $wrong])->assertUnprocessable();
        }

        $this->postJson(route('login.code.use'), ['email' => $this->user->email, 'code' => $code])->assertUnprocessable();

        $this->travel(11)->minutes();
        $late = $this->requestCode();
        $this->travel(11)->minutes();
        $this->postJson(route('login.code.use'), ['email' => $this->user->email, 'code' => $late])->assertUnprocessable();
        $this->assertGuest('web');
    }

    public function test_asking_for_a_code_does_not_reveal_whether_an_account_exists(): void
    {
        $known = $this->postJson(route('login.code.send'), ['email' => $this->user->email]);
        $unknown = $this->postJson(route('login.code.send'), ['email' => 'nobody@example.com']);

        $this->assertSame($known->assertOk()->getContent(), $unknown->assertOk()->getContent());
        Notification::assertCount(1);
    }

    public function test_a_fingerprint_signs_in_and_another_key_does_not(): void
    {
        $this->addDeviceFor($this->user);
        $this->assertFalse((bool) $this->user->fresh()->records_lock);
        $this->post('/logout');
        $stranger = openssl_pkey_get_private(WebPushCrypto::decode(WebPushCrypto::createKeys()['private']));

        $this->postJson(route('login.device.use'), $this->deviceAnswer($this->loginChallenge(), $stranger))->assertUnprocessable();
        $this->assertGuest('web');

        $this->postJson(route('login.device.use'), $this->deviceAnswer($this->loginChallenge()))->assertOk();
        $this->assertAuthenticatedAs($this->user, 'web');
    }

    public function test_the_password_reset_code_is_never_chosen_by_the_caller(): void
    {
        $url = '/api/v1/auth/password/send-otp';
        $this->postJson($url, ['email' => $this->user->email, 'otp' => '012345'])->assertOk();

        // Codes made by the server never start with zero.
        $saved = DB::table('password_reset_otps')->value('otp');
        $this->assertMatchesRegularExpression('/^[1-9]\d{5}$/', $saved);
        Notification::assertSentTo($this->user, PasswordResetOtpNotification::class, fn (PasswordResetOtpNotification $mail): bool => $mail->toMail($this->user)->viewData['otp'] === $saved);
    }

    public function test_the_password_reset_email_can_be_made_without_an_uploaded_logo(): void
    {
        $email = (string) (new PasswordResetOtpNotification('123456'))->toMail($this->user)->render();

        $this->assertStringContainsString('123456', $email);
        $this->assertStringContainsString('default/logo.png', $email);
    }

    public function test_password_reset_codes_cannot_be_guessed_without_limit(): void
    {
        $this->postJson('/api/v1/auth/password/send-otp', ['email' => $this->user->email])->assertOk();
        $code = DB::table('password_reset_otps')->value('otp');
        $wrong = $code === '111111' ? '222222' : '111111';

        foreach (range(1, 10) as $try) {
            $this->postJson('/api/v1/auth/password/verify-otp', ['email' => $this->user->email, 'otp_code' => $wrong]);
        }

        $reset = [
            'email'                 => $this->user->email,
            'otp_code'              => $code,
            'password'              => 'New-Horse-22!x',
            'password_confirmation' => 'New-Horse-22!x',
        ];
        $this->postJson('/api/v1/auth/password/reset', $reset);
        $this->assertTrue(Hash::check('password', $this->user->fresh()->password));

        $this->travel(11)->minutes();
        $this->postJson('/api/v1/auth/password/send-otp', ['email' => $this->user->email])->assertOk();
        $this->postJson('/api/v1/auth/password/reset', [...$reset, 'otp_code' => DB::table('password_reset_otps')->value('otp')])->assertOk();
        $this->assertTrue(Hash::check('New-Horse-22!x', $this->user->fresh()->password));
    }

    private function requestCode(): string
    {
        $this->postJson(route('login.code.send'), ['email' => $this->user->email])->assertOk();

        return Notification::sent($this->user, LoginCodeNotification::class)->last()->code;
    }

    private function loginChallenge(): string
    {
        return $this->postJson(route('login.device.challenge'))->assertOk()->json('challenge');
    }
}
