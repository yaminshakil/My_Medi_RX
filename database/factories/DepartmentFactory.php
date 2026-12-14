<?php

namespace Database\Factories;

use App\Models\Department;
use App\Models\Hospital;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<Department>
 */
class DepartmentFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'uuid'        => (string) Str::uuid(),
            'hospital_id' => Hospital::factory(),
            'name'        => fake()->unique()->randomElement(['Cardiology', 'Pediatrics', 'Orthopedics', 'Neurology', 'Dermatology', 'Oncology']),
            'status'      => true,
        ];
    }
}
