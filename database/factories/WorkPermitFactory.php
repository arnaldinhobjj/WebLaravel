<?php

namespace Database\Factories;

use App\Models\User;
use App\Models\WorkPermit;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<WorkPermit>
 */
class WorkPermitFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'type' => 'hot_work',
            'title' => 'Weld a bracket',
            'location' => 'Workshop bay 2',
            'done_by' => 'Tom Achebe',
            'starts_at' => now()->addDay()->setTime(8, 0),
            'ends_at' => now()->addDay()->setTime(16, 0),
            'checks' => WorkPermit::TYPES['hot_work']['checks'],
            'status' => 'requested',
            'requested_by_id' => User::factory(),
        ];
    }

    public function approved(): static
    {
        return $this->state(fn (): array => ['status' => 'approved', 'decided_at' => now()]);
    }
}
