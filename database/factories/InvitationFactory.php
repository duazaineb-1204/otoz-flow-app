<?php

namespace Database\Factories;

use App\Models\Invitation;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<Invitation>
 */
class InvitationFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'email' => fake()->unique()->safeEmail(),
            'name' => fake()->name(),
            'is_admin' => false,
            'token_hash' => Invitation::hashToken(Str::random(64)),
            'invited_by_user_id' => null,
            'expires_at' => now()->addDays(Invitation::VALID_DAYS),
        ];
    }

    /**
     * Use a known token, so a test can open the invitation link.
     */
    public function withToken(string $token): static
    {
        return $this->state(fn () => ['token_hash' => Invitation::hashToken($token)]);
    }

    public function expired(): static
    {
        return $this->state(fn () => ['expires_at' => now()->subMinute()]);
    }

    public function revoked(): static
    {
        return $this->afterMaking(fn (Invitation $invitation) => $invitation->revoked_at = now());
    }

    public function accepted(): static
    {
        return $this->afterMaking(fn (Invitation $invitation) => $invitation->accepted_at = now());
    }
}
