<?php

namespace App\Support;

use App\Models\Completion;
use App\Models\Household;
use App\Models\Member;
use App\Models\Task;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Validation\ValidationException;
use LogicException;

/**
 * The only place that writes completions. It decides which days take them.
 * `CompletionPolicy` decides who may.
 */
class CompletionService
{
    /** How many days before today can still be recorded. */
    public const int EARLIER_DAYS = 7;

    /** What an overdue task gains for each day, in percent of its points. */
    public const int DAILY_BONUS_PERCENT = 10;

    /** The most it can gain. With 100 it is worth double. */
    public const int MAX_BONUS_PERCENT = 100;

    /**
     * What a task is worth on top of its points when done on a day, rounded up
     * to a whole point. Zero unless the household has the rule on and the task
     * is overdue on that day. The due date follows the latest record, so a
     * day before it has no bonus and each delay pays only once. For a list of
     * tasks, load `household` and `lastCompletion` first.
     *
     * @param  string  $day  A day of the household such as `2027-01-05`.
     */
    public static function bonusOn(Task $task, string $day): int
    {
        if (! $task->household->overdue_bonus || ! $task->active) {
            return 0;
        }

        $daysOverdue = (int) CarbonImmutable::parse(CompletionReport::nextDueOn($task), 'UTC')
            ->diffInDays(CarbonImmutable::parse($day, 'UTC'));
        $percent = min(max($daysOverdue, 0) * self::DAILY_BONUS_PERCENT, self::MAX_BONUS_PERCENT);

        // Whole numbers, because a float could round 3.0000001 up to 4.
        return intdiv($task->points * $percent + 99, 100);
    }

    /**
     * The days before today that take records, latest first.
     *
     * @return list<string>
     */
    public static function earlierDays(Household $household): array
    {
        $today = HouseholdTime::today($household);
        $days = [];
        $isOpen = [];

        foreach (range(1, self::EARLIER_DAYS) as $ago) {
            $day = $today->subDays($ago);

            // Seven days are in two months at most.
            if ($isOpen[$day->format('Y-m')] ??= HouseholdTime::isMonthOpen($household, $day)) {
                $days[] = $day->toDateString();
            }
        }

        return $days;
    }

    /**
     * The people this member can record for: every active member for the
     * admin, with the admin first, and nobody else for the others.
     *
     * @return list<array<string, mixed>>
     */
    public static function membersToChoose(Member $loggedBy): array
    {
        if (! $loggedBy->isAdmin()) {
            return [];
        }

        return array_values($loggedBy->household->activeMembers()
            ->orderBy('id')
            ->get()
            ->sortByDesc(fn (Member $member): bool => $member->is($loggedBy))
            ->map(fn (Member $member): array => $member->only(['id', 'name', 'color']))
            ->all());
    }

    /**
     * Record that a task was done, and give its points and any bonus. It also
     * awards the badges it earns, which `AnnounceBadges` shows.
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

        return $task->household->changeCompletions(function () use ($task, $completions, $key, $member, $doneOn): Completion {
            // Another request may have marked or changed it since.
            $task->refresh();

            if (! $task->active) {
                throw ValidationException::withMessages(['task' => __('completion.task_inactive', ['name' => $task->name])]);
            }

            if ($member->removed_at !== null) {
                throw ValidationException::withMessages(['member_id' => __('completion.member_invalid')]);
            }

            // Today is read here, under the lock. A request that waited past
            // midnight counts for the new day.
            $doneOn ??= HouseholdTime::today($task->household);
            $this->ensureDayIsOpen($task->household, $doneOn);

            $day = $doneOn->toDateString();
            $bonus = self::bonusOn($task, $day);

            // When two equal requests arrive together, the unique index refuses
            // the second and this returns the record of the first.
            $completion = $completions->createOrFirst($key, [
                'member_id' => $member->id,
                'task_name' => $task->name,
                'points' => $task->points + $bonus,
                'bonus_points' => $bonus,
                'done_on' => $day,
            ]);

            Badges::award($member);

            return $completion;
        });
    }

    /**
     * Take back a record of an open month. It then counts nowhere, and cannot
     * be restored. Removing it again changes nothing. Badges it earned stay.
     *
     * @throws ValidationException
     */
    public function remove(Completion $completion): void
    {
        $completion->household->changeCompletions(function () use ($completion): void {
            // Another request may have removed it since.
            if ($completion->refresh()->trashed()) {
                return;
            }

            if (! HouseholdTime::isMonthOpen($completion->household, CarbonImmutable::parse($completion->done_on, 'UTC'))) {
                throw ValidationException::withMessages(['completion' => __('completion.remove_month_closed')]);
            }

            $completion->delete();
        });
    }

    /**
     * @throws ValidationException
     */
    private function ensureDayIsOpen(Household $household, CarbonInterface $doneOn): void
    {
        $day = $doneOn->toDateString();
        $today = HouseholdTime::today($household)->toDateString();

        $isRecent = $day === $today || in_array($day, self::earlierDays($household), true);

        if ($isRecent && HouseholdTime::isMonthOpen($household, $doneOn)) {
            return;
        }

        throw ValidationException::withMessages(['done_on' => match (true) {
            $day > $today => __('completion.day_future'),
            ! HouseholdTime::isMonthOpen($household, $doneOn) => __('completion.day_month_closed'),
            default => __('completion.day_too_early', ['count' => self::EARLIER_DAYS]),
        }]);
    }
}
