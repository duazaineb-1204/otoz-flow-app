<?php

namespace Database\Factories;

use App\Models\Car;
use App\Models\Document;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * A document row (no real file behind it: for rule and screen tests).
 *
 * @extends Factory<Document>
 */
class DocumentFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'car_id' => Car::factory(),
            'type' => 'auction_sheet',
            'disk' => 'local',
            'path' => 'cars/test/'.fake()->uuid().'.pdf',
            'original_name' => 'scan.pdf',
            'mime' => 'application/pdf',
            'size' => 1024,
            'sha256' => hash('sha256', fake()->uuid()),
            'version' => 1,
        ];
    }

    public function type(string $type): static
    {
        return $this->state(['type' => $type]);
    }
}
