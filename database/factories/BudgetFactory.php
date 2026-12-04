<?php

namespace Database\Factories;

use App\Models\Budget;
use App\Models\Department;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Budget>
 */
class BudgetFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'department_id' => Department::factory(),
            'year' => (int) today()->format('Y'),
            'amount_cents' => 1000000,
        ];
    }
}
