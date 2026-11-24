<?php

namespace Database\Factories;

use App\Models\Yard;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Yard>
 */
class YardFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => fake()->unique()->city().' Yard',
            'is_active' => true,
        ];
    }

    public function inactive(): static
    {
        return $this->state(fn () => ['is_active' => false]);
    }
}
