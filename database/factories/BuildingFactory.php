<?php

namespace Database\Factories;

use App\Models\Building;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Building>
 */
class BuildingFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => 'Building '.fake()->unique()->bothify('??#'),
            'code' => null,
            'address' => null,
            'floors' => 2,
            'contact_id' => null,
            'notes' => null,
        ];
    }
}
