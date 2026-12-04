<?php

namespace Database\Factories;

use App\Models\Supplier;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Supplier>
 */
class SupplierFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => fake()->unique()->company(),
            'category' => 'parts',
            'status' => 'approved',
            'contact_name' => null,
            'email' => null,
            'phone' => null,
            'account_number' => null,
            'notes' => null,
        ];
    }

    public function blocked(): static
    {
        return $this->state(['status' => 'blocked']);
    }
}
