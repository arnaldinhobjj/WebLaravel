<?php

namespace Database\Factories;

use App\Models\CorrectiveAction;
use App\Models\Incident;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<CorrectiveAction>
 */
class CorrectiveActionFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'incident_id' => Incident::factory(),
            'title' => fake()->randomElement(['Fit a guard to the conveyor', 'Brief the night shift', 'Re-mark the walkway', 'Replace the ladder']),
            'owner_id' => User::factory(),
            'due_on' => today()->addWeeks(2),
        ];
    }
}
