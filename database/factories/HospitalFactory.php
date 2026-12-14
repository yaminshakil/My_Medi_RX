<?php

namespace Database\Factories;

use App\Models\Hospital;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Hospital>
 */
class HospitalFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'hospital_name' => fake()->company().' Hospital',
            'mobile_number' => fake()->numerify('017########'),
            'address'       => fake()->streetAddress(),
        ];
    }

    /**
     * The hospital belongs to (was registered by) the given hospital account.
     */
    public function ownedBy(User $user): static
    {
        return $this->state(fn (): array => ['created_by' => $user->id]);
    }
}
