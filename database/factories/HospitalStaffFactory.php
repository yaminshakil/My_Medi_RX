<?php

namespace Database\Factories;

use App\Models\Hospital;
use App\Models\HospitalStaff;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<HospitalStaff>
 */
class HospitalStaffFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return ['hospital_id' => Hospital::factory(), 'user_id' => User::factory()];
    }
}
