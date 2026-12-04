<?php

namespace Database\Factories;

use App\Models\Incident;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Incident>
 */
class IncidentFactory extends Factory
{
    /**
     * An open near miss reported this morning.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'title' => fake()->sentence(4),
            'type' => 'near_miss',
            'severity' => 'low',
            'status' => 'open',
            'location' => 'Warehouse B',
            'occurred_at' => now()->subHours(2),
            'description' => fake()->paragraph(),
            'reported_by_id' => User::factory(),
            'owner_id' => null,
        ];
    }
}
