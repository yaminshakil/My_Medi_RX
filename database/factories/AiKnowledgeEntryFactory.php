<?php

namespace Database\Factories;

use App\Models\AiKnowledgeEntry;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<AiKnowledgeEntry>
 */
class AiKnowledgeEntryFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return ['title' => fake()->sentence(3), 'keywords' => [fake()->unique()->word()], 'content' => fake()->paragraph()];
    }
}
