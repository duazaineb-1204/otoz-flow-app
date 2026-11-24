<?php

namespace Database\Factories;

use App\Models\ShippingAgent;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ShippingAgent>
 */
class ShippingAgentFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => fake()->unique()->company().' Shipping',
            'is_active' => true,
        ];
    }

    public function inactive(): static
    {
        return $this->state(fn () => ['is_active' => false]);
    }
}
