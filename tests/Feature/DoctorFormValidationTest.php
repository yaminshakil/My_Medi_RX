<?php

namespace Tests\Feature;

use App\Models\Doctor;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class DoctorFormValidationTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_wrongly_written_bmdc_number_is_explained_on_both_forms(): void
    {
        $doctor = $this->doctor('A-11111');

        $this->actingAs($doctor->user)->post(route('doctor.profile.update'), ['registration_no' => '542242'])
            ->assertSessionHasErrors('registration_no');
        $this->assertStringContainsString('for example A-12345', session('errors')->first('registration_no'));

        $this->actingAs($this->admin())->post(route('doctors.store'), ['registration_no' => '542242'])
            ->assertSessionHasErrors('registration_no');
    }

    public function test_a_number_used_by_another_doctor_is_refused_however_it_is_typed(): void
    {
        $this->doctor('A-12345');
        $doctor = $this->doctor('A-11111');

        $this->actingAs($doctor->user)->post(route('doctor.profile.update'), ['registration_no' => 'a 12345'])
            ->assertSessionHasErrors(['registration_no' => 'This BMDC registration number is already registered to another doctor. Please check the number and try again.']);
    }

    public function test_a_doctor_can_save_a_profile_with_their_own_number(): void
    {
        foreach (['A-11111', 'OLD/542242'] as $number) {
            $this->actingAs($this->doctor($number)->user)->post(route('doctor.profile.update'), ['registration_no' => $number])
                ->assertSessionDoesntHaveErrors('registration_no');
        }
    }

    public function test_messages_name_the_field_and_sit_beside_it(): void
    {
        $this->actingAs($this->doctor('A-11111')->user)
            ->post(route('doctor.profile.update'), ['social' => ['facebook' => 'my page']])
            ->assertSessionHasErrors([
                'phone'           => 'Please enter a phone number.',
                'qualification'   => 'Please enter the qualifications, for example MBBS, FCPS.',
                'social.facebook' => 'Please enter the full Facebook link, starting with https://.',
            ]);

        $form = ['password' => 'Medi-Rx-2026!', 'password_confirmation' => 'Medi-Rx-2027!'];
        foreach (['doctors.store', 'users.store'] as $route) {
            $this->actingAs($this->admin())->post(route($route), $form)
                ->assertSessionHasErrors(['password_confirmation' => 'The passwords do not match. Please enter the same password in both fields.'])
                ->assertSessionDoesntHaveErrors('password');
        }
    }

    public function test_an_admin_can_edit_a_doctor_without_changing_the_password(): void
    {
        $doctor = $this->doctor('A-11111');

        $this->actingAs($this->admin())
            ->post(route('doctors.update', $doctor), ['name' => 'Dr Test', 'email' => 'dr@example.com', 'password' => '', 'password_confirmation' => ''])
            ->assertSessionDoesntHaveErrors(['name', 'email', 'password', 'password_confirmation']);
    }

    private function doctor(string $number): Doctor
    {
        return Doctor::query()->create([
            'user_id'         => $this->userWithRole('Doctor')->id,
            'registration_no' => $number,
            'active'          => true,
        ])->load('user');
    }

    private function admin(): User
    {
        return $this->userWithRole('Admin');
    }

    private function userWithRole(string $role): User
    {
        Role::firstOrCreate(['name' => $role, 'guard_name' => 'web']);
        $user = User::factory()->create()->refresh();
        $user->assignRole($role);

        return $user;
    }
}
