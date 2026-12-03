<?php

namespace Database\Factories;

use App\Models\User;
use App\Models\Visitor;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Visitor>
 */
class VisitorFactory extends Factory
{
    /**
     * An expected visitor, due later today.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => fake()->name(),
            'company' => fake()->company(),
            'host_id' => User::factory(),
            'purpose' => fake()->sentence(4),
            'badge' => null,
            'expected_at' => now()->addHour(),
            'arrived_at' => null,
            'left_at' => null,
        ];
    }

    public function onSite(): static
    {
        return $this->state(fn (): array => ['arrived_at' => now()->subMinutes(30), 'badge' => 'V-'.fake()->numberBetween(100, 999)]);
    }

    public function left(): static
    {
        return $this->state(fn (): array => ['arrived_at' => now()->subHours(3), 'left_at' => now()->subHour()]);
    }
}
