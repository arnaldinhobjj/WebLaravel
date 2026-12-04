<?php

namespace Database\Factories;

use App\Models\Risk;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Risk>
 */
class RiskFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'title' => fake()->sentence(5),
            'category' => fake()->randomElement(array_keys(Risk::CATEGORIES)),
            'likelihood' => fake()->numberBetween(1, 5),
            'impact' => fake()->numberBetween(1, 5),
            'status' => 'open',
        ];
    }
}
