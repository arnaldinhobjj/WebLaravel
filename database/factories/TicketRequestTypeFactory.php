<?php

namespace Database\Factories;

use App\Models\TicketRequestType;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<TicketRequestType>
 */
class TicketRequestTypeFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => 'New starter laptop',
            'description' => 'A laptop and accounts for someone joining.',
            'category' => 'it',
            'priority' => 'normal',
            'fields' => [
                ['label' => 'Who is starting', 'type' => 'text', 'options' => [], 'required' => true],
                ['label' => 'Start date', 'type' => 'date', 'options' => [], 'required' => true],
                ['label' => 'Laptop', 'type' => 'choice', 'options' => ['Standard', 'Developer'], 'required' => true],
                ['label' => 'Needs a phone', 'type' => 'yes/no', 'options' => [], 'required' => false],
            ],
            'is_active' => true,
        ];
    }
}
