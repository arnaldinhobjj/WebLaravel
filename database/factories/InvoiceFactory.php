<?php

namespace Database\Factories;

use App\Models\Invoice;
use App\Models\Supplier;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Invoice>
 */
class InvoiceFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'supplier_id' => Supplier::factory(),
            'number' => fake()->unique()->bothify('INV-#####'),
            'issued_on' => today()->subDays(5),
            'due_on' => today()->addDays(25),
            'amount_cents' => 10000,
            'status' => 'received',
            'logged_by_id' => User::factory(),
        ];
    }
}
