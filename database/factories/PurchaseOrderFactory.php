<?php

namespace Database\Factories;

use App\Models\PurchaseOrder;
use App\Models\Supplier;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<PurchaseOrder>
 */
class PurchaseOrderFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'title' => fake()->words(3, true),
            'supplier_id' => Supplier::factory(),
            'status' => 'draft',
            'requested_by_id' => User::factory(),
            'total_cents' => 0,
        ];
    }

    /**
     * A submitted order with one line.
     */
    public function submitted(int $unitPriceCents = 10000): static
    {
        return $this->state(['status' => 'submitted', 'submitted_at' => now()])
            ->afterCreating(fn (PurchaseOrder $order) => $order->replaceLines([['description' => 'Widget', 'quantity' => 2, 'unit_price_cents' => $unitPriceCents]]));
    }
}
