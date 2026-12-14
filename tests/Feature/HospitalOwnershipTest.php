<?php

namespace Tests\Feature;

use App\Models\Department;
use App\Models\DoctorLeave;
use App\Models\DoctorRoster;
use App\Models\Hospital;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/**
 * Hospital accounts that are granted the department and roster permissions
 * may only manage their own hospital.
 */
class HospitalOwnershipTest extends TestCase
{
    use RefreshDatabase;

    private const PERMISSIONS = [
        'manage departments',
        'delete departments',
        'assign department doctors',
        'view doctor availability',
        'manage doctor rosters',
        'request doctor leave',
        'approve doctor leaves',
    ];

    private User $owner;

    private Hospital $hospital;

    private Hospital $otherHospital;

    protected function setUp(): void
    {
        parent::setUp();

        Role::firstOrCreate(['name' => 'Admin', 'guard_name' => 'web']);
        $hospitalRole = Role::firstOrCreate(['name' => 'Hospital', 'guard_name' => 'web']);

        foreach (self::PERMISSIONS as $permission) {
            $hospitalRole->givePermissionTo(Permission::firstOrCreate(['name' => $permission, 'guard_name' => 'web']));
        }

        $this->owner = $this->userWithRole('Hospital');
        $this->hospital = Hospital::factory()->ownedBy($this->owner)->create();
        $this->otherHospital = Hospital::factory()->ownedBy($this->userWithRole('Hospital'))->create();
    }

    public function test_patients_and_doctors_cannot_open_department_or_roster_pages(): void
    {
        foreach (['Patient', 'Doctor'] as $role) {
            $user = $this->userWithRole($role);

            $this->actingAs($user)->get('/admin/departments')->assertForbidden();
            $this->actingAs($user)->get('/admin/doctor-roster')->assertForbidden();
            $this->actingAs($user)->getJson("/admin/api/hospitals/{$this->hospital->id}/departments")->assertForbidden();
        }
    }

    public function test_a_hospital_cannot_create_change_or_delete_another_hospitals_department(): void
    {
        $theirs = Department::factory()->for($this->otherHospital)->create(['name' => 'Cardiology']);

        $this->actingAs($this->owner)
            ->post('/admin/departments', ['hospital_id' => $this->otherHospital->id, 'name' => 'Sneaky', 'status' => true])
            ->assertForbidden();
        $this->actingAs($this->owner)
            ->put("/admin/departments/{$theirs->id}", ['hospital_id' => $this->otherHospital->id, 'name' => 'Renamed', 'status' => true])
            ->assertForbidden();
        $this->actingAs($this->owner)
            ->put("/admin/departments/{$theirs->id}", ['hospital_id' => $this->hospital->id, 'name' => 'Stolen', 'status' => true])
            ->assertForbidden();
        $this->actingAs($this->owner)->delete("/admin/departments/{$theirs->id}")->assertForbidden();
        $this->actingAs($this->owner)->get("/admin/departments/{$theirs->id}")->assertForbidden();

        $this->assertSame('Cardiology', $theirs->fresh()->name);
        $this->assertSame($this->otherHospital->id, $theirs->fresh()->hospital_id);
        $this->assertSame(0, Department::query()->where('name', 'Sneaky')->count());
    }

    public function test_a_hospital_can_manage_its_own_departments(): void
    {
        $mine = Department::factory()->for($this->hospital)->create(['name' => 'Cardiology']);

        $this->actingAs($this->owner)
            ->put("/admin/departments/{$mine->id}", ['hospital_id' => $this->hospital->id, 'name' => 'Heart Centre', 'status' => true])
            ->assertRedirect();

        $this->assertSame('Heart Centre', $mine->fresh()->name);
    }

    public function test_the_department_list_only_shows_the_hospitals_own_departments(): void
    {
        Department::factory()->for($this->hospital)->create(['name' => 'Cardiology']);
        Department::factory()->for($this->otherHospital)->create(['name' => 'Neurology']);

        $this->actingAs($this->owner)
            ->get("/admin/departments?hospital_id={$this->otherHospital->id}")
            ->assertInertia(fn (Assert $page) => $page
                ->has('items.data', 1)
                ->where('items.data.0.name', 'Cardiology')
                ->has('hospitals', 1)
                ->where('hospitals.0.id', $this->hospital->id)
            );
    }

    public function test_only_doctors_can_be_assigned_to_a_department(): void
    {
        $department = Department::factory()->for($this->hospital)->create();
        $patient = $this->userWithRole('Patient');
        $doctor = $this->userWithRole('Doctor');
        $assignment = ['room_number' => '204', 'extension_number' => '1204', 'is_department_head' => false, 'status' => true];

        $this->actingAs($this->owner)
            ->post("/admin/departments/{$department->id}/doctors", ['user_id' => $patient->id, ...$assignment])
            ->assertSessionHasErrors(['user_id' => 'Only doctors can be assigned to a department.']);

        $this->actingAs($this->owner)
            ->post("/admin/departments/{$department->id}/doctors", ['user_id' => $doctor->id, ...$assignment])
            ->assertSessionHasNoErrors();

        $this->assertSame([$doctor->id], $department->doctors()->pluck('users.id')->all());
    }

    public function test_a_hospital_cannot_touch_another_hospitals_rosters_or_leave(): void
    {
        [$department, $doctor] = $this->staffedDepartment($this->otherHospital);
        $roster = $this->roster($this->otherHospital, $department, $doctor);
        $leave = $this->leave($this->otherHospital, $doctor);

        $this->actingAs($this->owner)
            ->post('/admin/doctor-rosters', [
                'hospital_id'   => $this->otherHospital->id,
                'department_id' => $department->id,
                'doctor_id'     => $doctor->id,
                'roster_date'   => '2026-12-20',
                'start_time'    => '09:00',
                'end_time'      => '13:00',
                'status'        => 'scheduled',
            ])
            ->assertForbidden();
        $this->actingAs($this->owner)->delete("/admin/doctor-rosters/{$roster->id}")->assertForbidden();
        $this->actingAs($this->owner)->patch("/admin/doctor-leaves/{$leave->id}/approve")->assertForbidden();
        $this->actingAs($this->owner)->getJson("/admin/api/hospitals/{$this->otherHospital->id}/departments")->assertForbidden();

        $this->assertModelExists($roster);
        $this->assertSame('pending', $leave->fresh()->status);
    }

    public function test_a_hospital_can_approve_leave_for_its_own_doctor(): void
    {
        [, $doctor] = $this->staffedDepartment($this->hospital);
        $leave = $this->leave($this->hospital, $doctor);

        $this->actingAs($this->owner)->patch("/admin/doctor-leaves/{$leave->id}/approve")->assertRedirect();

        $this->assertSame('approved', $leave->fresh()->status);
    }

    public function test_leave_can_only_be_recorded_for_the_hospitals_own_doctors(): void
    {
        [, $strangerDoctor] = $this->staffedDepartment($this->otherHospital);

        $this->actingAs($this->owner)
            ->post('/admin/doctor-leaves', [
                'hospital_id' => $this->hospital->id,
                'doctor_id'   => $strangerDoctor->id,
                'start_date'  => '2026-12-20',
                'end_date'    => '2026-12-21',
                'leave_type'  => 'sick',
            ])
            ->assertStatus(422);

        $this->assertSame(0, DoctorLeave::query()->count());
    }

    public function test_the_roster_page_only_shows_the_hospitals_own_data(): void
    {
        [$myDepartment, $myDoctor] = $this->staffedDepartment($this->hospital);
        [$theirDepartment, $theirDoctor] = $this->staffedDepartment($this->otherHospital);
        $this->roster($this->hospital, $myDepartment, $myDoctor);
        $this->roster($this->otherHospital, $theirDepartment, $theirDoctor);

        $this->actingAs($this->owner)
            ->get("/admin/doctor-roster?hospital_id={$this->otherHospital->id}")
            ->assertInertia(fn (Assert $page) => $page
                ->has('rosters.data', 1)
                ->where('rosters.data.0.hospital_id', $this->hospital->id)
                ->has('hospitals', 1)
            );
    }

    public function test_an_account_without_a_hospital_sees_nothing(): void
    {
        Department::factory()->for($this->otherHospital)->create();
        [$department, $doctor] = $this->staffedDepartment($this->otherHospital);
        $this->roster($this->otherHospital, $department, $doctor);
        $unlinked = $this->userWithRole('Hospital');

        $this->actingAs($unlinked)
            ->get('/admin/departments')
            ->assertInertia(fn (Assert $page) => $page->has('items.data', 0)->has('hospitals', 0));
        $this->actingAs($unlinked)
            ->get('/admin/doctor-roster')
            ->assertInertia(fn (Assert $page) => $page->has('rosters.data', 0)->has('hospitals', 0));
    }

    public function test_platform_admins_can_manage_any_hospital(): void
    {
        $theirs = Department::factory()->for($this->otherHospital)->create(['name' => 'Cardiology']);

        $this->actingAs($this->userWithRole('Admin'))
            ->put("/admin/departments/{$theirs->id}", ['hospital_id' => $this->otherHospital->id, 'name' => 'Heart Centre', 'status' => true])
            ->assertRedirect();

        $this->assertSame('Heart Centre', $theirs->fresh()->name);
    }

    /**
     * @return array{0: Department, 1: User}
     */
    private function staffedDepartment(Hospital $hospital): array
    {
        $department = Department::factory()->for($hospital)->create();
        $doctor = $this->userWithRole('Doctor');
        $department->doctors()->attach($doctor->id, ['status' => true, 'is_department_head' => false]);

        return [$department, $doctor];
    }

    private function roster(Hospital $hospital, Department $department, User $doctor): DoctorRoster
    {
        return DoctorRoster::query()->create([
            'hospital_id'   => $hospital->id,
            'department_id' => $department->id,
            'doctor_id'     => $doctor->id,
            'roster_date'   => '2026-12-28',
            'start_time'    => '09:00:00',
            'end_time'      => '13:00:00',
            'status'        => 'scheduled',
        ]);
    }

    private function leave(Hospital $hospital, User $doctor): DoctorLeave
    {
        return DoctorLeave::query()->create([
            'hospital_id' => $hospital->id,
            'doctor_id'   => $doctor->id,
            'start_date'  => '2026-12-30',
            'end_date'    => '2026-12-31',
            'leave_type'  => 'annual',
            'status'      => 'pending',
        ]);
    }

    private function userWithRole(string $roleName): User
    {
        $user = User::factory()->create();
        $user->assignRole(Role::firstOrCreate(['name' => $roleName, 'guard_name' => 'web']));

        return $user;
    }
}
