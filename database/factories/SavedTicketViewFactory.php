<?php

namespace Database\Factories;

use App\Models\SavedTicketView;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<SavedTicketView>
 */
class SavedTicketViewFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'name' => ucfirst(fake()->words(2, true)),
            'filters' => ['priority' => 'urgent'],
        ];
    }
}
