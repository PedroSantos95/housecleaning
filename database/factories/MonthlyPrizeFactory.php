<?php

namespace Database\Factories;

use App\Models\Member;
use App\Models\MonthlyPrize;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<MonthlyPrize>
 */
class MonthlyPrizeFactory extends Factory
{
    /**
     * The prize of the current month. Give the admin who set it with `by()`.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return ['month' => MonthlyPrize::monthKey(now()), 'description' => 'Chocolates'];
    }

    public function by(Member $member): static
    {
        return $this->state([
            'household_id' => $member->household_id,
            'updated_by_member_id' => $member->id,
        ]);
    }
}
