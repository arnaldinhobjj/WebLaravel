<?php

namespace Database\Factories;

use App\Models\Vehicle;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Vehicle>
 */
class VehicleFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'registration' => mb_strtoupper(fake()->unique()->bothify('??##???')),
            'make_model' => fake()->randomElement(['Ford Transit', 'VW Caddy', 'Toyota Hilux', 'Nissan Leaf']),
            'kind' => 'van',
            'status' => 'active',
            'mot_due_on' => today()->addMonths(6),
            'service_due_on' => today()->addMonths(4),
        ];
    }
}
