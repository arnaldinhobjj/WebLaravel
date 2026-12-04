<?php

namespace Database\Factories;

use App\Models\Contract;
use App\Models\Supplier;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Contract>
 */
class ContractFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'supplier_id' => Supplier::factory(),
            'title' => ucfirst(fake()->words(3, true)).' agreement',
            'starts_on' => today()->subYear(),
            'ends_on' => today()->addYear(),
            'notice_days' => 30,
            'auto_renews' => false,
            'renewal_months' => 12,
        ];
    }
}
