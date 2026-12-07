<?php

namespace Database\Factories;

use App\Models\ParkingPermit;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ParkingPermit>
 */
class ParkingPermitFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'registration' => mb_strtoupper(fake()->unique()->bothify('??##???')),
            'user_id' => User::factory(),
            'car_park' => 'main',
            'valid_from' => today()->subMonth(),
            'valid_until' => today()->addYear(),
        ];
    }
}
