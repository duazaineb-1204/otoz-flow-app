<?php

namespace Database\Factories;

use App\Models\AuctionSite;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<AuctionSite>
 */
class AuctionSiteFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => fake()->unique()->company().' Auction',
            'is_active' => true,
        ];
    }

    public function inactive(): static
    {
        return $this->state(fn () => ['is_active' => false]);
    }
}
