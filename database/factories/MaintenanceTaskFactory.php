<?php

namespace Database\Factories;

use App\Models\MaintenanceTask;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<MaintenanceTask>
 */
class MaintenanceTaskFactory extends Factory
{
    /**
     * A monthly task due in ten days.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => fake()->sentence(3),
            'asset' => 'Building A',
            'every_days' => 30,
            'next_due_on' => today()->addDays(10),
            'last_done_on' => null,
            'assignee_id' => null,
            'instructions' => null,
        ];
    }
}
