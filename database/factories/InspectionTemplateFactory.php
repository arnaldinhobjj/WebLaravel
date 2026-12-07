<?php

namespace Database\Factories;

use App\Models\InspectionTemplate;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<InspectionTemplate>
 */
class InspectionTemplateFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => ucfirst(fake()->unique()->words(3, true)).' check',
            'description' => null,
            'items' => ['Fire exits clear', 'Extinguishers in date', 'First aid kit stocked'],
        ];
    }
}
