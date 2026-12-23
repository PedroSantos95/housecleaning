<?php

namespace App\Support;

use App\Models\Completion;
use App\Models\Member;
use App\Models\Task;
use Carbon\CarbonInterface;
use Illuminate\Validation\ValidationException;
use LogicException;

/**
 * The only place that writes completions.
 */
class CompletionService
{
    /**
     * Record that a task was done, and give its points.
     *
     * The key names one press of the button. A repeated request with the same
     * key returns the record of the first one, even if it was undone since, so
     * a retry never gives the points twice.
     *
     * @param  Member  $loggedBy  Who enters the record.
     * @param  Member|null  $member  Who earns the points. The same person by default.
     * @param  CarbonInterface|null  $doneOn  A day in the timezone of the household. Today by default.
     *
     * @throws ValidationException
     */
    public function record(
        Task $task,
        Member $loggedBy,
        string $idempotencyKey,
        ?Member $member = null,
        ?CarbonInterface $doneOn = null,
    ): Completion {
        $member ??= $loggedBy;

        if ($loggedBy->household_id !== $task->household_id || $member->household_id !== $task->household_id) {
            throw new LogicException('A completion cannot mix households.');
        }

        $completions = $task->household->completions()->withTrashed();
        $key = [
            'logged_by_member_id' => $loggedBy->id,
            'task_id' => $task->id,
            'idempotency_key' => $idempotencyKey,
        ];

        // Before the checks below, so a retry gets the answer of the first try.
        $existing = (clone $completions)->where($key)->first();

        if ($existing !== null) {
            return $existing;
        }

        if (! $task->active) {
            throw ValidationException::withMessages(['task' => __('completion.task_inactive', ['name' => $task->name])]);
        }

        // When two equal requests arrive together, the unique index refuses
        // the second and this returns the record of the first.
        return $completions->createOrFirst($key, [
            'member_id' => $member->id,
            'task_name' => $task->name,
            'points' => $task->points,
            'done_on' => ($doneOn ?? HouseholdTime::today($task->household))->toDateString(),
        ]);
    }
}
