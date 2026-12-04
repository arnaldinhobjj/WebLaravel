<?php

namespace Database\Factories;

use App\Models\TrainingCourse;
use App\Models\TrainingRecord;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<TrainingRecord>
 */
class TrainingRecordFactory extends Factory
{
    /**
     * A completion last month that is valid for another eleven.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'training_course_id' => TrainingCourse::factory(),
            'completed_on' => today()->subMonth(),
            'expires_on' => today()->addMonths(11),
            'note' => null,
        ];
    }
}
