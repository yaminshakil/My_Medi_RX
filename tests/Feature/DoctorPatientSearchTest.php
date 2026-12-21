<?php

namespace Tests\Feature;

use App\Models\Patient;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia;
use PHPUnit\Framework\Attributes\TestWith;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class DoctorPatientSearchTest extends TestCase
{
    use RefreshDatabase;

    #[TestWith(['01712345678'])]
    #[TestWith(['+880 1712-345678'])]
    #[TestWith(['8801712345678'])]
    #[TestWith(['০১৭১২৩৪৫৬৭৮'])]
    #[TestWith(['345678'])]
    #[TestWith(['rahima'])]
    public function test_a_doctor_finds_a_patient_by_mobile_number(string $search): void
    {
        $patient = Patient::factory()->create(['name' => 'Rahima Begum', 'phone' => '01712-345678', 'date_of_birth' => null]);
        Patient::factory()->create(['name' => 'Karim Uddin', 'phone' => '+8801899999999']);

        $this->actingAs($this->userWithRole('Doctor'))
            ->getJson(route('prescriptions.patients', ['search' => $search]))
            ->assertOk()
            ->assertJsonCount(1)
            ->assertJsonPath('0.id', $patient->id)
            ->assertJsonPath('0.mobile', '01712-345678');
    }

    public function test_a_number_saved_with_the_country_code_is_found_by_its_local_form(): void
    {
        Patient::factory()->create(['phone' => '+8801899999999']);

        $this->actingAs($this->userWithRole('Doctor'))
            ->getJson(route('prescriptions.patients', ['search' => '01899999999']))
            ->assertJsonCount(1);
    }

    #[TestWith([''])]
    #[TestWith(['017'])]
    #[TestWith(['0000'])]
    #[TestWith(['ra'])]
    #[TestWith(['%%%'])]
    public function test_too_little_to_search_for_does_not_list_every_patient(string $search): void
    {
        Patient::factory()->create(['name' => 'Rahima Begum', 'phone' => '01712345678']);

        $this->actingAs($this->userWithRole('Doctor'))
            ->getJson(route('prescriptions.patients', ['search' => $search]))
            ->assertOk()
            ->assertExactJson([]);
    }

    public function test_the_selected_patient_can_be_read_again(): void
    {
        $patient = Patient::factory()->create();
        Patient::factory()->create();

        $this->actingAs($this->userWithRole('Doctor'))
            ->getJson(route('prescriptions.patients', ['patient_id' => $patient->id]))
            ->assertJsonCount(1)
            ->assertJsonPath('0.id', $patient->id);
    }

    public function test_a_doctor_cannot_add_a_patient_anywhere(): void
    {
        $doctor = $this->userWithRole('Doctor');
        $form = ['name' => 'New Patient', 'phone' => '01700000000', 'age' => 30, 'gender' => 'male', 'marital_status' => 'single', 'date_of_birth' => '1996-01-01', 'email' => 'new@example.com'];

        $this->actingAs($doctor);
        $this->get(route('patients.create'))->assertRedirect(route('dashboard'));
        $this->post(route('patients.store'), $form)->assertRedirect(route('dashboard'));
        $this->post(route('patients.profile.store'), $form)->assertForbidden();
        $this->actingAs($doctor, 'api')->postJson('/api/v1/patients', $form)->assertForbidden();

        $this->assertDatabaseCount('patients', 0);
    }

    public function test_only_those_who_may_add_patients_are_offered_it(): void
    {
        $this->actingAs($this->userWithRole('Doctor'))->get(route('patients.index'))->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page->where('canAdd', false));

        $this->actingAs($this->userWithRole('Admin'))->get(route('patients.index'))->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page->where('canAdd', true));
        $this->get(route('patients.create'))->assertOk();
    }

    public function test_a_patient_can_still_create_their_own_profile(): void
    {
        $patient = $this->userWithRole('Patient');

        $this->assertTrue($patient->can('register', Patient::class));
    }

    private function userWithRole(string $role): User
    {
        foreach (['web', 'api'] as $guard) {
            Role::firstOrCreate(['name' => $role, 'guard_name' => $guard]);
        }
        $user = User::factory()->create()->refresh();
        $user->assignRole(Role::findByName($role, 'web'));

        return $user;
    }
}
