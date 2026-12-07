<?php

namespace Database\Factories;

use App\Models\SiteKey;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<SiteKey>
 */
class SiteKeyFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'code' => fake()->unique()->bothify('K-###'),
            'opens' => fake()->randomElement(['Server room', 'Plant room', 'Roof hatch', 'Stores cage', 'Comms cupboard']),
            'copies' => 1,
            'restricted' => false,
        ];
    }
}
