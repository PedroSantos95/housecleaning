<?php

namespace App\Support;

use App\Models\Household;
use App\Models\Task;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Support\Str;

/**
 * What the completions of a household add up to. Every screen with due dates
 * or points reads them here. Undone completions never count.
 *
 * Days are days of the household, from `HouseholdTime`, and both ends of a
 * period count.
 */
class CompletionReport
{
    /** How many days after today still count as coming up. */
    public const int UPCOMING_DAYS = 7;

    /**
     * The day a task is due again: its interval after the last day it was done,
     * or the day it was created when it never was. For a list of tasks, load
     * `lastCompletion` first.
     */
    public static function nextDueOn(Task $task): string
    {
        $last = $task->lastCompletion;

        return $last === null
            ? HouseholdTime::dayOf($task->household, $task->created_at ?? CarbonImmutable::now())->toDateString()
            : CarbonImmutable::parse($last->done_on, 'UTC')->addDays($task->interval_days)->toDateString();
    }

    /**
     * The active tasks that are due today, before it or in the next days. Each
     * group has the oldest due date first, then the most points.
     *
     * @return array{overdue: list<Task>, today: list<Task>, upcoming: list<Task>}
     */
    public static function dueTasks(Household $household): array
    {
        $today = HouseholdTime::today($household);
        $firstDay = $today->toDateString();
        $lastDay = $today->addDays(self::UPCOMING_DAYS)->toDateString();
        $groups = ['overdue' => [], 'today' => [], 'upcoming' => []];

        $tasks = $household->tasks()
            ->where('active', true)
            ->with(['household', 'lastCompletion'])
            ->get()
            ->sortBy(fn (Task $task): array => [
                self::nextDueOn($task),
                -$task->points,
                Str::lower(Str::ascii($task->name)),
            ]);

        foreach ($tasks as $task) {
            $day = self::nextDueOn($task);

            if ($day <= $lastDay) {
                $groups[match (true) {
                    $day < $firstDay => 'overdue',
                    $day === $firstDay => 'today',
                    default => 'upcoming',
                }][] = $task;
            }
        }

        return $groups;
    }

    /**
     * The points each member earned in a period, by member id. A member
     * without completions is left out, and a removed one with them is not.
     *
     * @return array<int, int>
     */
    public static function pointsByMember(Household $household, CarbonInterface $from, CarbonInterface $to): array
    {
        $points = [];

        foreach (self::pointsByDay($household, $from, $to) as $members) {
            foreach ($members as $memberId => $earned) {
                $points[$memberId] = ($points[$memberId] ?? 0) + $earned;
            }
        }

        return $points;
    }

    /**
     * The points each member earned on each day of a period, by day and then
     * by member id. A day without completions is left out.
     *
     * @return array<string, array<int, int>>
     */
    public static function pointsByDay(Household $household, CarbonInterface $from, CarbonInterface $to): array
    {
        $rows = $household->completions()
            ->whereBetween('done_on', [$from->toDateString(), $to->toDateString()])
            ->groupBy('done_on', 'member_id')
            ->orderBy('done_on')
            ->orderBy('member_id')
            ->selectRaw('done_on, member_id, sum(points) as points')
            ->get();

        $points = [];

        foreach ($rows as $row) {
            $points[$row->done_on][$row->member_id] = $row->points;
        }

        return $points;
    }
}
