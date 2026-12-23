<?php

namespace Database\Factories;

use App\Models\Completion;
use App\Models\Member;
use App\Models\Task;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<Completion>
 */
class CompletionFactory extends Factory
{
    /**
     * A record of a task by a member. Give both, from the same household, with
     * `by()`.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'done_on' => now()->toDateString(),
            'idempotency_key' => Str::random(32),
        ];
    }

    public function by(Member $member, Task $task): static
    {
        return $this->state([
            'household_id' => $task->household_id,
            'task_id' => $task->id,
            'member_id' => $member->id,
            'logged_by_member_id' => $member->id,
            'task_name' => $task->name,
            'points' => $task->points,
        ]);
    }
}
