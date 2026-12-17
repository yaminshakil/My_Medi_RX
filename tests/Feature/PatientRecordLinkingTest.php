<?php

namespace Tests\Feature;

use App\Models\Patient;
use App\Models\User;
use App\Repositories\Auth\UserRepository;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\URL;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/**
 * Registering with someone's email must not hand over their patient records;
 * the records follow only once the address has been confirmed.
 */
class PatientRecordLinkingTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Role::findOrCreate('Admin', 'web');
        Role::findOrCreate('Patient', 'web');
    }

    public function test_registering_does_not_link_patient_records_until_the_email_is_verified(): void
    {
        Notification::fake();
        $record = Patient::factory()->create(['email' => 'amina@example.com']);

        $this->post('/register', $this->registration('amina@example.com'))->assertRedirect();

        $user = User::query()->where('email', 'amina@example.com')->firstOrFail();
        $this->assertFalse($user->hasVerifiedEmail());
        $this->assertNull($record->fresh()->user_id);
        Notification::assertSentTo($user, VerifyEmail::class);

        $this->actingAs($user)->get(route('dashboard'))->assertRedirect(route('verification.notice'));
    }

    public function test_verifying_the_email_links_the_patient_records(): void
    {
        $user = User::factory()->unverified()->create(['email' => 'amina@example.com']);
        $record = Patient::factory()->create(['email' => 'amina@example.com']);

        $this->actingAs($user)->get($this->verificationUrl($user))->assertRedirect();

        $this->assertTrue($user->fresh()->hasVerifiedEmail());
        $this->assertSame($user->id, $record->fresh()->user_id);
    }

    public function test_verification_never_takes_records_already_linked_to_another_account(): void
    {
        $owner = User::factory()->create();
        $record = Patient::factory()->create(['email' => 'amina@example.com', 'user_id' => $owner->id]);
        $user = User::factory()->unverified()->create(['email' => 'amina@example.com']);

        $this->actingAs($user)->get($this->verificationUrl($user));

        $this->assertSame($owner->id, $record->fresh()->user_id);
    }

    public function test_accounts_created_by_an_admin_are_already_verified(): void
    {
        $user = app(UserRepository::class)->create([
            'name'     => 'Nadia Islam',
            'email'    => 'nadia@example.com',
            'password' => 'password',
            'roles'    => ['Patient'],
        ]);

        $this->assertTrue($user->fresh()->hasVerifiedEmail());
    }

    public function test_the_migration_keeps_existing_accounts_signed_in(): void
    {
        $existing = User::factory()->unverified()->create();

        (require database_path('migrations/2026_12_15_041729_mark_existing_users_as_verified.php'))->up();

        $this->assertTrue($existing->fresh()->hasVerifiedEmail());
    }

    /**
     * @return array<string, string>
     */
    private function registration(string $email): array
    {
        return [
            'first_name'            => 'Amina',
            'last_name'             => 'Rahman',
            'email'                 => $email,
            'password'              => 'Medi-Rx-2026!',
            'password_confirmation' => 'Medi-Rx-2026!',
            'registration_type'     => 'Patient',
        ];
    }

    private function verificationUrl(User $user): string
    {
        return URL::temporarySignedRoute(
            'verification.verify',
            now()->addMinutes(60),
            ['id' => $user->id, 'hash' => sha1($user->email)],
        );
    }
}
