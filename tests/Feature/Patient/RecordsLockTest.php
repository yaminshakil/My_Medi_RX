<?php

namespace Tests\Feature\Patient;

use App\Models\Patient;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class RecordsLockTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        Role::firstOrCreate(['name' => 'Patient', 'guard_name' => 'web']);
        $this->user = User::factory()->create(['password' => 'Correct-Horse-1']);
        $this->user->assignRole('Patient');
        Patient::factory()->create(['user_id' => $this->user->id]);
        $this->actingAs($this->user);
    }

    public function test_records_open_normally_without_the_lock(): void
    {
        $this->get('/patient/medicines')->assertOk();
    }

    public function test_the_password_locks_and_unlocks_health_records(): void
    {
        $this->put('/patient/security', ['password' => 'Correct-Horse-1', 'locked' => true])->assertRedirect();
        $this->assertTrue($this->user->fresh()->records_lock);
        $this->get('/patient/medicines')->assertOk();

        $this->travel(16)->minutes();
        $this->get('/patient/medicines')->assertRedirect('/patient/security/unlock');
        $this->getJson('/patient/data/medicines')->assertStatus(423);
        $this->get('/admin/prescriptions')->assertRedirect('/patient/security/unlock');

        $this->post('/patient/security/unlock', ['password' => 'Correct-Horse-1'])->assertRedirect();
        $this->get('/patient/medicines')->assertOk();
    }

    public function test_switching_the_lock_off_needs_the_password(): void
    {
        $this->user->forceFill(['records_lock' => true])->save();

        $this->putJson('/patient/security', ['password' => 'wrong', 'locked' => false])->assertUnprocessable();
        $this->assertTrue($this->user->fresh()->records_lock);
        $this->put('/patient/security', ['password' => 'Correct-Horse-1', 'locked' => false])->assertRedirect();
        $this->assertFalse($this->user->fresh()->records_lock);
    }

    public function test_a_wrong_password_does_not_unlock(): void
    {
        $this->user->forceFill(['records_lock' => true])->save();
        $this->get('/patient/records')->assertRedirect('/patient/security/unlock');

        $this->post('/patient/security/unlock', ['password' => 'wrong'])->assertSessionHasErrors('password');
        $this->post('/patient/security/unlock', ['password' => 'Correct-Horse-1'])->assertRedirect('/patient/records');
        $this->get('/patient/records')->assertOk();
    }
}
