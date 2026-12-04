<?php

namespace Database\Factories;

use App\Models\AccessCredential;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<AccessCredential>
 */
class AccessCredentialFactory extends Factory
{
    /**
     * A badge issued a month ago that never runs out.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'kind' => 'badge',
            'number' => fake()->unique()->numerify('B-####'),
            'all_buildings' => false,
            'issued_on' => today()->subMonth(),
            'expires_on' => null,
        ];
    }
}
