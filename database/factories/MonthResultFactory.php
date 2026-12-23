<?php

namespace Database\Factories;

use App\Models\MonthlyPrize;
use App\Models\MonthResult;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<MonthResult>
 */
class MonthResultFactory extends Factory
{
    /**
     * The current month, closed without a winner. Give the household with
     * `for()`.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return ['month' => MonthlyPrize::monthKey(now()), 'prize' => null, 'standings' => [], 'closed_at' => now()];
    }
}
