<?php

namespace Tests\Feature\Api\V1;

use App\Models\Doctor;
use App\Models\Hospital;
use App\Models\Manufacturer;
use App\Models\MedicalSpecialty;
use App\Models\Medicine;
use App\Models\MedicineDose;
use App\Models\MedicineDuration;
use App\Models\Patient;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\TestWith;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class AppListTest extends TestCase
{
    use RefreshDatabase;

    private function userWithRole(string $role): User
    {
        Role::findOrCreate($role, 'web');

        return User::factory()->create()->assignRole($role);
    }

    /** @param  array<string, mixed>  $details */
    private function doctor(array $details = []): Doctor
    {
        $doctor = (new Doctor)->forceFill([
            'user_id'             => $this->userWithRole('Doctor')->id,
            'phone'               => '01711111111',
            'active'              => true,
            'verification_status' => 'approved',
            ...$details,
        ]);
        $doctor->save();

        return $doctor->refresh();
    }

    public function test_a_patient_sees_the_doctors_who_can_be_booked_without_their_contact_details(): void
    {
        $doctor = $this->doctor();
        $this->doctor(['verification_status' => 'pending']);
        $this->doctor(['active' => false]);
        $this->doctor()->user->forceFill(['status' => 'inactive'])->save();
        $this->actingAs($this->userWithRole('Patient'), 'api');

        $this->getJson('/api/v1/doctors')->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.user_id', $doctor->user_id)
            ->assertJsonPath('data.0.name', $doctor->user->name)
            ->assertJsonPath('data.0.email', null)
            ->assertJsonPath('data.0.mobile', null);
        $this->getJson("/api/v1/doctors/{$doctor->user_id}")->assertOk()
            ->assertJsonPath('data.email', null)
            ->assertJsonPath('data.mobile', null);
    }

    public function test_a_doctor_still_sees_every_doctor_with_contact_details(): void
    {
        $this->doctor(['verification_status' => 'pending']);
        $me = $this->doctor();

        $this->actingAs($me->user, 'api')->getJson('/api/v1/doctors')->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('data.1.email', $me->user->email)
            ->assertJsonPath('data.1.mobile', '01711111111');
    }

    public function test_a_patient_sees_the_specialties_but_cannot_change_a_doctor_profile(): void
    {
        $parent = MedicalSpecialty::query()->create(['name' => 'Medicine']);
        MedicalSpecialty::query()->create(['name' => 'Cardiology', 'parent_id' => $parent->id]);
        $this->actingAs($this->userWithRole('Patient'), 'api');

        $this->getJson('/api/v1/medical-specialties')->assertOk()->assertJsonPath('data.0.options.0.label', 'Cardiology');
        $this->postJson('/api/v1/doctors', [])->assertForbidden()->assertJsonPath('success', false);
    }

    public function test_the_lists_are_not_open_without_signing_in(): void
    {
        foreach (['doctors', 'doctors/1', 'medical-specialties', 'hospitals'] as $path) {
            $this->getJson("/api/v1/{$path}")->assertUnauthorized();
        }
    }

    public function test_a_patient_finds_approved_hospitals_but_not_what_administrators_noted(): void
    {
        $owner = $this->userWithRole('Hospital');
        $open = Hospital::factory()->create();
        $open->forceFill(['created_by' => $owner->id, 'verification_status' => 'approved', 'status' => 1, 'verification_note' => 'Checked by phone'])->save();
        $waiting = Hospital::factory()->create();
        $waiting->forceFill(['created_by' => $this->userWithRole('Hospital')->id, 'verification_status' => 'pending', 'status' => 0])->save();

        $this->actingAs($this->userWithRole('Patient'), 'api');
        $this->getJson('/api/v1/hospitals')->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $open->id)
            ->assertJsonPath('data.0.verification_note', null)
            ->assertJsonPath('data.0.created_by', null)
            ->assertJsonPath('pagination.total', 1);

        foreach ([$open->id, $open->uuid] as $key) {
            $this->getJson("/api/v1/hospitals/{$key}")->assertOk()->assertJsonPath('data.0.id', $open->id);
        }
        $this->getJson("/api/v1/hospitals/{$waiting->uuid}")->assertNotFound();
        $this->getJson('/api/v1/hospitals/999999')->assertNotFound();

        $this->actingAs(User::query()->findOrFail($waiting->created_by), 'api');
        $this->getJson('/api/v1/hospitals')->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $waiting->id);
        $this->getJson("/api/v1/hospitals/{$waiting->id}")->assertOk();
    }

    #[TestWith(['medicines', 'data'])]
    #[TestWith(['medicines-doses', 'data.doses'])]
    #[TestWith(['medicine-durations', 'data.durations'])]
    #[TestWith(['patients', 'data.patients'])]
    public function test_a_list_says_how_much_more_there_is(string $path, string $items): void
    {
        $doctor = $this->doctor()->user;
        $maker = Manufacturer::query()->create(['company_name' => 'Incepta', 'doctor_id' => $doctor->id]);

        foreach (range(1, 3) as $number) {
            Medicine::query()->forceCreate(['brand_name' => "Napa {$number}", 'generic_name' => 'Paracetamol', 'strength' => '500 mg', 'type' => 'Tablet', 'manufacturer_id' => $maker->id, 'doctor_id' => $doctor->id]);
            MedicineDose::query()->forceCreate(['name' => "Dose {$number}", 'doctor_id' => $doctor->id]);
            MedicineDuration::query()->forceCreate(['name' => "{$number} days", 'days' => $number, 'doctor_id' => $doctor->id]);
            Patient::factory()->create();
        }

        $this->actingAs($path === 'patients' ? $this->userWithRole('Admin') : $doctor, 'api')
            ->getJson("/api/v1/{$path}?per_page=2&page=2")->assertOk()
            ->assertJsonCount(1, $items)
            ->assertJsonPath('pagination', ['current_page' => 2, 'last_page' => 2, 'per_page' => 2, 'total' => 3]);
    }

    public function test_the_prescription_list_takes_the_same_page_size_name_as_the_others(): void
    {
        $this->actingAs($this->doctor()->user, 'api')
            ->getJson('/api/v1/patient/prescriptions?per_page=3')->assertOk()->assertJsonPath('data.per_page', 3);
    }
}
