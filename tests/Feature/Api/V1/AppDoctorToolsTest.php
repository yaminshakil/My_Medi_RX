<?php

namespace Tests\Feature\Api\V1;

use App\Models\ClinicalNote;
use App\Models\Doctor;
use App\Models\DoctorAttendance;
use App\Models\DoctorChamber;
use App\Models\Hospital;
use App\Models\Patient;
use App\Models\PatientCaregiver;
use App\Models\User;
use App\Notifications\LoginCodeNotification;
use App\Services\WebPush\WebPushCrypto;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Spatie\Permission\Models\Role;
use Tests\SignsWithDevice;
use Tests\TestCase;

class AppDoctorToolsTest extends TestCase
{
    use RefreshDatabase;
    use SignsWithDevice;

    private User $doctor;

    protected function setUp(): void
    {
        parent::setUp();

        foreach (['Doctor', 'Patient'] as $role) {
            Role::firstOrCreate(['name' => $role, 'guard_name' => 'web']);
        }

        Notification::fake();
        $this->doctor = User::factory()->create();
        $this->doctor->assignRole('Doctor');
        Doctor::query()->create(['user_id' => $this->doctor->id, 'registration_no' => 'A-12345', 'phone' => '01712345678']);
    }

    public function test_a_doctor_signs_in_with_a_code_that_works_once(): void
    {
        $this->withoutDefer();
        $this->postJson('/api/v1/auth/otp/send', ['identifier' => $this->doctor->email])->assertOk();
        $this->postJson('/api/v1/auth/otp/send', ['identifier' => 'nobody@example.test'])->assertOk();

        $code = '';
        Notification::assertSentTo($this->doctor, LoginCodeNotification::class, function (LoginCodeNotification $sent) use (&$code): bool {
            preg_match('/\d{6}/', json_encode($sent->toMail($this->doctor)->toArray()), $found);
            $code = $found[0];

            return true;
        });

        $use = fn (string $typed) => $this->postJson('/api/v1/auth/otp/verify', ['identifier' => $this->doctor->email, 'code' => $typed]);
        $use($code === '111111' ? '222222' : '111111')->assertUnauthorized();
        $token = $use($code)->assertOk()->json('data.tokens.accessToken');
        $this->withToken($token)->getJson('/api/v1/doctor/reports')->assertOk();
        $use($code)->assertUnauthorized();
    }

    public function test_a_phone_added_in_the_app_signs_in_and_marks_attendance(): void
    {
        config(['app.url' => 'https://medirx.test']);
        $hospital = Hospital::factory()->create(['latitude' => 23.8103, 'longitude' => 90.4125]);
        DoctorChamber::factory()->for($hospital)->create(['doctor_id' => $this->doctor->id]);
        $this->deviceKey = openssl_pkey_get_private(WebPushCrypto::decode(WebPushCrypto::createKeys()['private']));
        $publicKey = openssl_pkey_get_details($this->deviceKey)['key'];

        $challenge = $this->actingAs($this->doctor, 'api')->postJson('/api/v1/auth/devices/challenge')->assertOk()->json('data');
        $device = [
            'challenge_id'       => $challenge['challenge_id'],
            'credential_id'      => 'device-1',
            'public_key'         => WebPushCrypto::encode(base64_decode(preg_replace('/-----[^-]+-----|\s/', '', $publicKey))),
            'client_data'        => $this->clientData('webauthn.create', $challenge['challenge']),
            'authenticator_data' => WebPushCrypto::encode($this->authenticatorData()),
        ];
        $this->postJson('/api/v1/auth/devices', [...$device, 'password' => 'wrong'])->assertUnprocessable();
        $this->postJson('/api/v1/auth/devices', [...$device, 'password' => 'password'])->assertCreated();

        $challenge = $this->postJson('/api/v1/auth/devices/challenge')->json('data');
        $here = ['latitude' => 23.8103, 'longitude' => 90.4125, 'accuracy' => 10, 'hospital_id' => $hospital->id, 'challenge_id' => $challenge['challenge_id'], 'device' => $this->deviceAnswer($challenge['challenge'])];
        $this->postJson('/api/v1/doctor/attendance', $here)->assertCreated();
        $this->postJson('/api/v1/doctor/attendance', $here)->assertUnprocessable();
        $this->assertSame(1, DoctorAttendance::query()->count());
        $this->getJson('/api/v1/doctor/attendance')->assertOk()->assertJsonPath('data.hasDevice', true)->assertJsonCount(1, 'data.visits');

        $this->app['auth']->forgetGuards();
        $challenge = $this->postJson('/api/v1/auth/device/challenge')->assertOk()->json('data');
        $answer = ['challenge_id' => $challenge['challenge_id'], ...$this->deviceAnswer($challenge['challenge'])];
        $this->postJson('/api/v1/auth/device/login', $answer)->assertOk()->assertJsonPath('data.user.id', $this->doctor->id);
        $this->postJson('/api/v1/auth/device/login', $answer)->assertUnprocessable();
    }

    public function test_only_the_published_app_may_answer_for_the_website(): void
    {
        $this->getJson('/.well-known/assetlinks.json')->assertNotFound();
        config(['mobile_app.android_package' => 'com.medirx.app', 'mobile_app.android_fingerprints' => ['AB:CD']]);
        $this->getJson('/.well-known/assetlinks.json')->assertOk()->assertJsonPath('0.target.package_name', 'com.medirx.app');
    }

    public function test_notes_belong_to_the_doctor_who_wrote_them(): void
    {
        $patient = Patient::factory()->create();
        $theirs = ClinicalNote::factory()->create(['patient_id' => $patient->id]);
        $this->actingAs($this->doctor, 'api');

        $id = $this->postJson("/api/v1/doctor/patients/{$patient->id}/notes", ['note' => 'Watch the pressure', 'is_flagged' => true, 'follow_up_on' => '2027-01-05'])->assertCreated()->json('data.id');
        $this->getJson("/api/v1/doctor/patients/{$patient->id}/notes")->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.note', 'Watch the pressure');
        $this->getJson('/api/v1/doctor/reports')->assertOk()->assertJsonPath('data.follow_ups.0.id', $id);
        $this->putJson("/api/v1/doctor/notes/{$theirs->id}", ['note' => 'Changed'])->assertNotFound();
        $this->deleteJson("/api/v1/doctor/notes/{$id}")->assertOk();
        $this->assertSoftDeleted('clinical_notes', ['id' => $id]);
    }

    public function test_a_doctor_saves_a_signature_and_sees_a_patients_adherence(): void
    {
        Storage::fake('local');
        $patient = Patient::factory()->create();
        $this->actingAs($this->doctor, 'api');

        $this->postJson('/api/v1/doctor/signature', ['signature' => UploadedFile::fake()->create('a.pdf', 10)])->assertUnprocessable();
        $this->postJson('/api/v1/doctor/signature', ['signature' => UploadedFile::fake()->image('sign.png', 300, 100)])->assertOk();
        $this->assertStringStartsWith('data:image/png', $this->getJson('/api/v1/doctor/signature')->json('data.image'));
        $this->deleteJson('/api/v1/doctor/signature')->assertOk();
        $this->getJson("/api/v1/doctor/patients/{$patient->id}/adherence")->assertOk();
        $this->getJson("/api/v1/doctor/patients/{$patient->id}/adherence/month?month=12&year=2026")->assertOk();
    }

    public function test_a_doctor_adds_a_new_patient_once(): void
    {
        $this->actingAs($this->doctor, 'api');
        $person = ['name' => 'Karim', 'phone' => '01812345678', 'gender' => 'male', 'age' => 40];

        $this->postJson('/api/v1/doctor/new-patient', $person)->assertCreated();
        $this->postJson('/api/v1/doctor/new-patient', $person)->assertConflict();
        $this->assertSame(1, Patient::query()->count());
    }

    public function test_doctor_tools_are_closed_to_patients(): void
    {
        $patient = User::factory()->create();
        $patient->assignRole('Patient');

        $this->actingAs($patient, 'api')->getJson('/api/v1/doctor/reports')->assertForbidden();
        $this->getJson('/api/v1/doctor/patients/1/notes')->assertForbidden();
        $this->postJson('/api/v1/doctor/new-patient', [])->assertForbidden();
    }

    public function test_a_patient_shares_medicines_with_family_until_they_end_it(): void
    {
        $owner = User::factory()->create();
        $patient = Patient::factory()->create(['user_id' => $owner->id]);
        $daughter = User::factory()->create(['email' => 'daughter@example.test']);
        $stranger = User::factory()->create();

        $id = $this->actingAs($owner, 'api')->postJson('/api/v1/patient/family', ['email' => 'Daughter@example.test', 'relationship' => 'Daughter'])->assertCreated()->json('data.id');
        $this->actingAs($stranger, 'api')->postJson("/api/v1/patient/family/{$id}/accept")->assertNotFound();
        $this->actingAs($daughter, 'api')->getJson("/api/v1/patient/family/{$id}")->assertNotFound();
        $this->postJson("/api/v1/patient/family/{$id}/accept")->assertOk();
        $this->getJson("/api/v1/patient/family/{$id}")->assertOk()->assertJsonPath('data.name', $patient->name);
        $this->actingAs($owner, 'api')->deleteJson("/api/v1/patient/family/{$id}")->assertOk();
        $this->assertSame(0, PatientCaregiver::query()->count());
    }
}
