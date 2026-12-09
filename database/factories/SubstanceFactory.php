<?php

namespace Database\Factories;

use App\Models\Substance;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Substance>
 */
class SubstanceFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => fake()->unique()->randomElement(['Degreaser', 'Bleach', 'Hydraulic oil', 'Acetone', 'Two-pack epoxy', 'Brake cleaner']).' '.fake()->numberBetween(1, 999),
            'supplier' => fake()->company(),
            'hazards' => ['harmful'],
            'stored_at' => 'Chemical store',
            'reviewed_on' => today()->subMonths(2),
        ];
    }
}
