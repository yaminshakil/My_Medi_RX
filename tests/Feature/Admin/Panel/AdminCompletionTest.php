<?php

namespace Tests\Feature\Admin\Panel;

use App\Models\AiSymptomRule;
use App\Models\Hospital;
use App\Models\Patient;
use App\Models\Prescription;
use App\Models\PrescriptionFlag;
use App\Models\Setting;
use App\Services\Hospitals\HospitalRegistration;
use Inertia\Testing\AssertableInertia;

class AdminCompletionTest extends AdminPanelTestCase
{
    public function test_the_only_administrator_cannot_be_removed(): void
    {
        $admin = $this->person('Admin');
        $this->actingAs($this->admin)->delete(route('users.destroy', $admin->id))->assertSessionHas('success');

        $data = ['name' => 'Boss', 'email' => $this->admin->email, 'roles' => ['Patient']];
        $this->put(route('users.update', $this->admin->uuid), $data)->assertSessionHasErrors('roles');
        $this->delete(route('profile.destroy'), ['password' => 'password'])->assertSessionHasErrors('password');

        $this->assertTrue($this->admin->fresh()->hasRole('Admin'));
    }

    public function test_an_administrator_sets_a_mobile_number_nobody_else_has(): void
    {
        $this->person('Patient', ['mobile' => '8801712345678']);
        $user = $this->person('Patient');
        $data = ['name' => 'Rahim Uddin', 'email' => $user->email, 'roles' => ['Patient']];
        $this->actingAs($this->admin);

        $this->put(route('users.update', $user->uuid), [...$data, 'mobile' => '01712-345678'])->assertSessionHasErrors('mobile');
        $this->put(route('users.update', $user->uuid), [...$data, 'mobile' => '12345'])->assertSessionHasErrors('mobile');
        $this->put(route('users.update', $user->uuid), [...$data, 'mobile' => '+880 1812-345678'])->assertSessionHasNoErrors();
        $this->assertSame('01812345678', $user->fresh()->mobile);
    }

    public function test_staff_edit_ordinary_accounts_but_no_colleagues_roles_or_passwords(): void
    {
        $this->actingAs($this->staff(['staff.users.manage']));
        $patient = $this->person('Patient');
        $colleague = $this->staff(['staff.users.view']);
        $password = $patient->password;

        $this->get(route('users.edit', $patient->id))->assertOk()->assertInertia(fn (AssertableInertia $page) => $page->where('roles', null));
        $this->put(route('users.update', $patient->uuid), ['name' => 'New Name', 'email' => $patient->email, 'roles' => ['Admin'], 'password' => 'Str0ng!Passw0rd', 'password_confirmation' => 'Str0ng!Passw0rd'])->assertSessionHasNoErrors();

        $patient->refresh();
        $this->assertSame(['New Name', $password], [$patient->name, $patient->password]);
        $this->assertSame(['Patient'], $patient->getRoleNames()->all());

        $this->get(route('users.edit', $colleague->id))->assertForbidden();
        $this->put(route('users.update', $this->admin->uuid), ['name' => 'X', 'email' => 'x@example.com'])->assertForbidden();
        $this->delete(route('users.destroy', $colleague->id))->assertForbidden();
        $this->delete(route('users.destroy', $patient->id));
        $this->assertSoftDeleted($patient);
    }

    public function test_a_doctor_is_listed_again_when_the_suspension_is_over(): void
    {
        $doctor = $this->doctor();
        $this->actingAs($this->admin)->patch(route('admin.users.status', $doctor->id), ['status' => 'suspended', 'reason' => 'Check', 'until' => now()->addDay()->toDateTimeString()]);
        $this->assertFalse($doctor->doctor->fresh()->active);

        $this->travel(2)->days();
        $this->assertNull($doctor->fresh()->blockedMessage());
        $this->assertTrue($doctor->doctor->fresh()->active);
        $this->assertSame('active', $doctor->fresh()->getRawOriginal('status'));
    }

    public function test_a_deleted_prescription_can_be_flagged(): void
    {
        $prescription = Prescription::factory()->create();
        $prescription->delete();

        $this->actingAs($this->admin)->post(route('admin.prescription-monitor.flag', $prescription->id), ['severity' => 'high', 'reason' => 'Removed quickly'])->assertSessionHasNoErrors();
        $this->assertSame($prescription->id, PrescriptionFlag::query()->sole()->prescription_id);
    }

    public function test_the_chatbot_page_opens_with_the_clinics_own_knowledge_and_obeys_the_switch(): void
    {
        config(['openai.api_key' => null]);
        $user = $this->person('Patient');
        Patient::factory()->create(['user_id' => $user->id]);
        $isOpen = fn (bool $open) => $this->actingAs($user)->get(route('patient.care.assistant'))->assertInertia(fn (AssertableInertia $page) => $page->where('available', $open));
        $isOpen(false);

        AiSymptomRule::query()->create(['name' => 'Fever', 'symptoms' => ['fever'], 'min_matches' => 1, 'urgency' => 'routine', 'advice' => 'Rest and drink.', 'is_active' => true]);
        $isOpen(true);
        $this->postJson(route('patient.care.data.assistant.chat'), ['message' => 'my knee hurts'])->assertOk()->assertJsonPath('data.reply', 'I have no information about this. Please talk to a doctor. In an emergency, call 999.');

        Setting::setValue('chatbot_enabled', '0');
        $isOpen(false);
    }

    public function test_lists_can_be_filtered(): void
    {
        $this->actingAs($this->admin);
        $closed = Hospital::factory()->create(['status' => false]);
        Hospital::factory()->create(['status' => true]);
        $this->get(route('hospital.index', ['status' => '0']))->assertInertia(fn (AssertableInertia $page) => $page->has('hospital.data', 1)->where('hospital.data.0.id', $closed->id)->where('filters.status', '0'));

        $woman = Patient::factory()->create(['gender' => 'female', 'blood_group' => 'O-']);
        Patient::factory()->create(['gender' => 'male', 'blood_group' => 'O-']);
        $this->get(route('patients.index', ['gender' => 'female', 'blood_group' => 'O-']))->assertInertia(fn (AssertableInertia $page) => $page->has('patients.data', 1)->where('patients.data.0.id', $woman->id));

        $waiting = $this->doctor('pending', 'A-20002');
        $this->doctor();
        $this->get(route('doctors.index', ['approval' => 'pending']))->assertInertia(fn (AssertableInertia $page) => $page->has('doctors.data', 1)->where('doctors.data.0.id', $waiting->id));
    }

    public function test_staff_who_approve_hospitals_hear_about_new_ones(): void
    {
        $staff = $this->staff(['staff.facilities.verify']);
        $other = $this->staff(['staff.logs.view']);

        app(HospitalRegistration::class)->tellAdmins(Hospital::factory()->create());

        $this->assertSame([1, 1, 0], [$this->admin->notifications()->count(), $staff->notifications()->count(), $other->notifications()->count()]);
    }
}
