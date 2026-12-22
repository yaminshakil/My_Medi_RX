<?php

namespace Database\Factories;

use App\Models\AiSymptomRule;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<AiSymptomRule>
 */
class AiSymptomRuleFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return ['name' => fake()->sentence(3), 'symptoms' => [fake()->unique()->word()], 'min_matches' => 1, 'urgency' => 'see_doctor', 'advice' => fake()->sentence()];
    }
}
