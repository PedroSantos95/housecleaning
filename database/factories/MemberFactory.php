<?php

namespace Database\Factories;

use App\Enums\MemberRole;
use App\Models\Household;
use App\Models\Member;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Member>
 */
class MemberFactory extends Factory
{
    /**
     * The colour is the next free one. With `count()` nothing is saved until
     * every member is made, so create members of one household one by one.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'household_id' => Household::factory(),
            'user_id' => User::factory(),
            'name' => fake()->firstName(),
            'role' => MemberRole::Member,
            'color' => fn (array $attributes) => Household::query()
                ->whereKey($attributes['household_id'])
                ->sole()
                ->nextColor(),
            'emoji' => null,
        ];
    }

    public function admin(): static
    {
        return $this->state(['role' => MemberRole::Admin]);
    }

    public function withoutAccount(): static
    {
        return $this->state(['user_id' => null]);
    }
}
