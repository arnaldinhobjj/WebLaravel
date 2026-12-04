<?php

namespace Database\Factories;

use App\Models\Shipment;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Shipment>
 */
class ShipmentFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'direction' => 'inbound',
            'title' => fake()->words(3, true),
            'status' => 'booked',
            'carrier' => 'DHL',
            'tracking_number' => fake()->bothify('##########'),
            'expected_on' => today(),
        ];
    }

    public function outbound(): static
    {
        return $this->state(['direction' => 'outbound', 'counterparty' => fake()->company()]);
    }
}
