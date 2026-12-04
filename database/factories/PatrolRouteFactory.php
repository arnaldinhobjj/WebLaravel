<?php

namespace Database\Factories;

use App\Models\PatrolRoute;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<PatrolRoute>
 */
class PatrolRouteFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => fake()->unique()->words(2, true).' round',
            'description' => null,
            'building_id' => null,
            'every_hours' => null,
        ];
    }

    /**
     * A route with these checkpoints, in order.
     */
    public function withCheckpoints(string ...$names): static
    {
        return $this->afterCreating(fn (PatrolRoute $route) => $route->syncCheckpoints($names));
    }
}
