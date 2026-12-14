<?php

namespace Tests\Feature\Api\V1;

use App\Models\Hospital;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class HospitalApiAccessTest extends TestCase
{
    use RefreshDatabase;

    public function test_returns_403_and_keeps_the_hospital_when_a_patient_deletes_it(): void
    {
        $patient = User::factory()->create(['first_name' => 'Patient', 'last_name' => 'User']);
        $patient->roles()->attach(Role::firstOrCreate(['name' => 'Patient', 'guard_name' => 'api']));
        $hospital = Hospital::create([
            'hospital_name' => 'Dhaka General Hospital',
            'mobile_number' => '0123456789',
            'address'       => '1 Hospital Road',
            'created_by'    => $patient->id,
        ]);

        $this->actingAs($patient, 'api')
            ->deleteJson("/api/v1/hospitals/{$hospital->id}")
            ->assertForbidden();

        $this->assertDatabaseHas('hospitals', ['id' => $hospital->id]);
    }
}
