<?php

namespace Database\Factories;

use App\Models\Room;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Room>
 */
class RoomFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => fake()->unique()->randomElement(['Board room', 'Training room', 'Quiet room', 'Meeting room 1', 'Meeting room 2', 'Gatehouse office']).' '.fake()->unique()->numberBetween(1, 9999),
            'capacity' => fake()->numberBetween(4, 20),
        ];
    }
}
