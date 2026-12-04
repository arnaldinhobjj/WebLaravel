<?php

namespace Database\Factories;

use App\Models\Equipment;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Equipment>
 */
class EquipmentFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'asset_tag' => fake()->unique()->bothify('FV-####'),
            'name' => ucfirst(fake()->words(2, true)),
            'category' => 'tools',
            'status' => 'in_use',
        ];
    }
}
