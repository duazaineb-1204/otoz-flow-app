<?php

namespace Database\Factories;

use App\Models\Car;
use App\Models\Make;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Car>
 */
class CarFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'folder_no' => now()->format('y').'-'.fake()->unique()->numberBetween(1, 99999),
            'reference_no' => 'REF-'.fake()->unique()->numberBetween(1000, 999999),
            'chassis_no' => strtoupper(fake()->unique()->bothify('???##-#######')),
            'make_id' => Make::factory(),
            'purchase_date' => fake()->dateTimeBetween('-60 days')->format('Y-m-d'),
            'purchase_price' => fake()->numberBetween(300, 3000) * 1000,
            'purchase_currency' => 'JPY',
        ];
    }
}
