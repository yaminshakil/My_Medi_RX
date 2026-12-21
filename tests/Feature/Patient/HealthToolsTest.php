<?php

namespace Tests\Feature\Patient;

use App\Jobs\SendWebPushNotification;
use App\Models\AiChatSession;
use App\Models\Hospital;
use App\Models\Patient;
use App\Models\Pharmacy;
use App\Models\User;
use App\Modules\BloodBank\Models\BloodDonor;
use App\Modules\BloodBank\Models\EmergencyRequest;
use App\Modules\BloodBank\Models\StorageUnit;
use App\Services\WebPush\WebPushCrypto;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Inertia\Testing\AssertableInertia;
use OpenAI\Laravel\Facades\OpenAI;
use OpenAI\Resources\Responses;
use OpenAI\Responses\Responses\CreateResponse;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class HealthToolsTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        Role::firstOrCreate(['name' => 'Patient', 'guard_name' => 'web']);
        $this->user = User::factory()->create();
        $this->user->assignRole('Patient');
        Patient::factory()->create(['user_id' => $this->user->id]);
        $this->actingAs($this->user, 'api');
    }

    public function test_places_near_a_point_come_nearest_first_with_contact_details(): void
    {
        Hospital::factory()->create(['hospital_name' => 'Far Hospital', 'latitude' => 23.80, 'longitude' => 90.40, 'status' => 1]);
        Hospital::factory()->create(['hospital_name' => 'Other City Hospital', 'latitude' => 22.35, 'longitude' => 91.78, 'status' => 1]);
        $this->pharmacy('Corner Pharmacy', 'approved', 23.781, 90.40);
        $this->pharmacy('Waiting Pharmacy', 'pending', 23.781, 90.40);

        $this->getJson('/api/v1/nearest-medical/facilities?lat=23.78&lng=90.40&radius=5')
            ->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('data.0.name', 'Corner Pharmacy')
            ->assertJsonPath('data.0.type', 'pharmacy')
            ->assertJsonPath('data.0.phone', '01700000000')
            ->assertJsonPath('data.1.name', 'Far Hospital');
    }

    public function test_the_assistant_remembers_a_chat_until_it_is_deleted(): void
    {
        config(['openai.api_key' => 'test']);
        OpenAI::fake([CreateResponse::fake(), CreateResponse::fake()]);

        $id = $this->postJson('/api/v1/ai-assistant/chat', ['message' => 'I have a headache'])->assertOk()->json('data.sessionId');
        $this->postJson('/api/v1/ai-assistant/chat', ['message' => 'Since yesterday', 'sessionId' => $id])->assertOk();

        OpenAI::assertSent(Responses::class, fn (string $method, array $parameters): bool => $parameters['store'] === false
            && collect($parameters['input'])->pluck('content')->contains('I have a headache'));
        $this->getJson('/api/v1/ai-assistant/sessions')->assertOk()->assertJsonPath('data.0.title', 'I have a headache');

        $this->actingAs(User::factory()->create(), 'api');
        $this->getJson("/api/v1/ai-assistant/history/{$id}")->assertNotFound();
        $this->deleteJson("/api/v1/ai-assistant/history/{$id}")->assertNotFound();
        $this->actingAs($this->user, 'api')->deleteJson("/api/v1/ai-assistant/history/{$id}")->assertOk();
        $this->assertSame(0, AiChatSession::query()->count());
    }

    public function test_the_phone_app_can_ask_for_blood_and_opening_the_alert_does_not_answer_it(): void
    {
        $keys = WebPushCrypto::createKeys();
        config(['services.web_push.public_key' => $keys['public'], 'services.web_push.private_key' => $keys['private']]);
        Notification::fake();
        Queue::fake([SendWebPushNotification::class]);
        $hospital = Hospital::factory()->create(['verification_status' => 'approved', 'latitude' => 23.78, 'longitude' => 90.40]);
        StorageUnit::query()->create(['hospital_id' => $hospital->id, 'name' => 'Fridge', 'code' => 'FR-1', 'type' => 'refrigerator', 'capacity' => 100, 'is_active' => true, 'min_temp' => 2, 'max_temp' => 6]);
        $donorUser = User::factory()->create();
        $donorUser->pushSubscriptions()->create(['endpoint' => 'https://fcm.googleapis.com/x', 'endpoint_hash' => 'x', 'public_key' => 'x', 'auth_token' => 'x']);
        $donor = BloodDonor::query()->create(['user_id' => $donorUser->id, 'name' => 'Karim', 'phone' => '01711111111', 'blood_group' => 'O+', 'latitude' => 23.78, 'longitude' => 90.40, 'is_verified' => true, 'is_available' => true]);

        $this->postJson('/api/v1/patient/blood-bank/emergency', [
            'hospital_id' => $hospital->id, 'blood_group' => 'O+', 'component' => 'packed_red_cells', 'units_needed' => 1, 'urgency' => 'urgent', 'radius_km' => 10,
        ])->assertSuccessful();

        $request = EmergencyRequest::query()->sole();
        $link = Queue::pushed(SendWebPushNotification::class)->sole()->message['url'];
        $answers = null;
        $this->get($link)->assertOk()->assertInertia(function (AssertableInertia $page) use (&$answers): void {
            $page->component('BloodBank/Public/DonorResponse', false)->where('response', 'ask')->where('recorded', true);
            $answers = $page->toArray()['props']['links'];
        });
        $this->assertSame('pending', $request->donors()->whereKey($donor->id)->first()->pivot->response);

        $this->get($answers['accepted'])->assertOk();
        $this->assertSame('accepted', $request->donors()->whereKey($donor->id)->first()->pivot->response);
        $this->getJson('/api/v1/patient/blood-bank')->assertOk()->assertJsonPath('data.requests.0.donors.0.phone', '01711111111');
    }

    public function test_the_chosen_language_is_kept_for_reminders(): void
    {
        $this->actingAs($this->user)->get('/language/bn');

        $this->assertSame('bn', $this->user->fresh()->locale);
    }

    private function pharmacy(string $name, string $status, float $latitude, float $longitude): void
    {
        $pharmacy = Pharmacy::query()->create(['user_id' => User::factory()->create()->id, 'name' => $name, 'slug' => str($name)->slug(), 'phone' => '01700000000', 'status' => $status]);
        $pharmacy->address()->create(['division' => 'Dhaka', 'district' => 'Dhaka', 'upazila' => 'Gulshan', 'address_line_1' => 'Road 1', 'latitude' => $latitude, 'longitude' => $longitude]);
    }
}
