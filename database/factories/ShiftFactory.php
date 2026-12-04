<?php

namespace Database\Factories;

use App\Models\Shift;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Shift>
 */
class ShiftFactory extends Factory
{
    /**
     * A day shift tomorrow.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'starts_at' => today()->addDay()->setTime(6, 0),
            'ends_at' => today()->addDay()->setTime(14, 0),
            'position' => fake()->randomElement(['Reception', 'Control room', 'Gate', null]),
            'note' => null,
        ];
    }
}
