<?php

namespace Database\Factories;

use App\Enums\TaskFrequency;
use App\Models\Household;
use App\Models\Task;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Task>
 */
class TaskFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'household_id' => Household::factory(),
            'name' => 'Tarefa '.fake()->unique()->numerify('####'),
            'emoji' => null,
            'points' => 3,
            'interval_days' => TaskFrequency::Weekly->value,
            'active' => true,
        ];
    }

    public function inactive(): static
    {
        return $this->state(['active' => false]);
    }
}
