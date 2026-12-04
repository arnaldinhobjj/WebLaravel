<?php

namespace Database\Factories;

use App\Models\LostItem;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<LostItem>
 */
class LostItemFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'description' => fake()->randomElement(['Black umbrella', 'Blue rucksack', 'Phone charger', 'Reading glasses']),
            'category' => 'other',
            'found_at' => now()->subDays(fake()->numberBetween(0, 30)),
            'status' => 'held',
        ];
    }
}
