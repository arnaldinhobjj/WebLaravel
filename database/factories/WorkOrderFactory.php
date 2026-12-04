<?php

namespace Database\Factories;

use App\Models\WorkOrder;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<WorkOrder>
 */
class WorkOrderFactory extends Factory
{
    /**
     * An open, normal-priority job nobody has picked up yet.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'title' => fake()->sentence(4),
            'description' => null,
            'priority' => 'normal',
            'status' => 'open',
            'assignee_id' => null,
            'requested_by_id' => null,
            'due_on' => null,
        ];
    }
}
