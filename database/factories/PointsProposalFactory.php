<?php

namespace Database\Factories;

use App\Models\Member;
use App\Models\PointsProposal;
use App\Models\Task;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<PointsProposal>
 */
class PointsProposalFactory extends Factory
{
    /**
     * An open proposal. Give the member and the task, from the same household,
     * with `by()`.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return ['points' => 12, 'reason' => null];
    }

    public function by(Member $member, Task $task): static
    {
        return $this->state([
            'household_id' => $task->household_id,
            'task_id' => $task->id,
            'member_id' => $member->id,
        ]);
    }
}
