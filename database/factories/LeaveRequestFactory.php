<?php

namespace Database\Factories;

use App\Models\LeaveRequest;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<LeaveRequest>
 */
class LeaveRequestFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $starts = today()->addDays(fake()->numberBetween(7, 60))->startOfWeek();

        return [
            'user_id' => User::factory(),
            'type' => 'annual',
            'starts_on' => $starts,
            'ends_on' => $starts->copy()->addDays(4),
            'days' => 5,
            'status' => 'pending',
        ];
    }

    public function approved(): static
    {
        return $this->state(['status' => 'approved', 'decided_at' => now()]);
    }
}
