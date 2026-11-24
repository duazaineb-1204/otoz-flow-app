<?php

namespace Database\Factories;

use App\Models\InlandCompany;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<InlandCompany>
 */
class InlandCompanyFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => fake()->unique()->company().' Logistics',
            'email' => fake()->companyEmail(),
            'phone' => null,
            'channel' => 'both',
            'is_active' => true,
        ];
    }

    public function inactive(): static
    {
        return $this->state(fn () => ['is_active' => false]);
    }
}
