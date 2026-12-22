<?php

namespace Tests\Feature\Patient;

use App\Models\Patient;
use App\Models\PatientCaregiver;
use App\Models\Prescription;
use App\Models\User;
use App\Notifications\CaregiverInvitation;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class FamilyAccessTest extends TestCase
{
    use RefreshDatabase;

    private User $holder;

    private Patient $patient;

    private User $daughter;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        Notification::fake();
        $this->holder = $this->patientUser();
        $this->patient = Patient::factory()->create(['user_id' => $this->holder->id]);
        $this->daughter = $this->patientUser();
    }

    public function test_an_invited_person_sees_active_prescriptions_only_after_accepting(): void
    {
        $issued = Prescription::factory()->create(['patient_id' => $this->patient->id, 'status' => 'issued']);
        $draft = Prescription::factory()->create(['patient_id' => $this->patient->id, 'status' => 'draft']);
        $this->actingAs($this->holder)
            ->post(route('patient.care.family.store'), ['email' => strtoupper($this->daughter->email), 'relationship' => 'Daughter'])
            ->assertSessionHasNoErrors();
        Notification::assertSentOnDemand(CaregiverInvitation::class);
        $access = PatientCaregiver::query()->sole();

        $this->actingAs($this->daughter);
        $this->get(route('patient.care.family.show', $access->id))->assertNotFound();
        $this->get(route('eprescription.pdf', $issued->uuid))->assertForbidden();

        $this->post(route('patient.care.family.accept', $access->id))->assertRedirect();
        $this->get(route('patient.care.family.show', $access->id))
            ->assertInertia(fn (AssertableInertia $page) => $page->has('prescriptions', 1)->where('prescriptions.0.uuid', $issued->uuid));
        $this->get(route('eprescription.pdf', $issued->uuid))->assertOk();
        $this->get(route('eprescription.pdf', $draft->uuid))->assertForbidden();

        $this->actingAs($this->holder)->delete(route('patient.care.family.destroy', $access->id))->assertRedirect();
        $this->actingAs($this->daughter)->get(route('eprescription.pdf', $issued->uuid))->assertForbidden();
    }

    public function test_only_the_invited_address_can_accept_and_strangers_cannot_remove(): void
    {
        $access = PatientCaregiver::factory()->create(['patient_id' => $this->patient->id, 'email' => $this->daughter->email]);

        $this->actingAs($this->patientUser());
        $this->post(route('patient.care.family.accept', $access->id))->assertNotFound();
        $this->delete(route('patient.care.family.destroy', $access->id))->assertNotFound();
        $this->assertNull($access->fresh()->accepted_at);
    }

    private function patientUser(): User
    {
        foreach (['web', 'api'] as $guard) {
            Role::findOrCreate('Patient', $guard);
        }

        return User::factory()->create()->refresh()->assignRole(Role::findByName('Patient', 'web'));
    }
}
