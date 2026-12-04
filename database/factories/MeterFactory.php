<?php

namespace Database\Factories;

use App\Models\Meter;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Meter>
 */
class MeterFactory extends Factory
{
    /**
     * A monthly electricity meter.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => fake()->unique()->words(2, true).' meter',
            'utility' => 'electricity',
            'unit' => 'kWh',
            'building_id' => null,
            'serial' => null,
            'read_every_days' => 30,
        ];
    }
}
