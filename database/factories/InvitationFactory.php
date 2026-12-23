<?php

namespace Database\Factories;

use App\Models\Invitation;
use App\Models\Member;
use App\Models\Scopes\HouseholdScope;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Invitation>
 */
class InvitationFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'created_by_id' => Member::factory()->admin(),
            'household_id' => fn (array $attributes) => Member::query()
                ->withoutGlobalScope(HouseholdScope::class)
                ->whereKey($attributes['created_by_id'])
                ->sole()
                ->household_id,
            'token_hash' => Invitation::hashToken(Invitation::newToken()),
            'expires_at' => now()->addDays(Invitation::VALID_DAYS),
        ];
    }

    public function from(Member $admin): static
    {
        return $this->state([
            'created_by_id' => $admin->id,
            'household_id' => $admin->household_id,
        ]);
    }

    public function withToken(string $token): static
    {
        return $this->state(['token_hash' => Invitation::hashToken($token)]);
    }
}
