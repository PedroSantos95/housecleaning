<?php

namespace App\Support;

use App\Models\Completion;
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
 *
 * @phpstan-type LedDay array{day: string, leaders: list<int>}
 * @phpstan-type ActivityRecord array{id: int, name: string, emoji: string|null, points: int, bonus_points: int, member_name: string, member_color: string, member_emoji: string|null, logged_by_name: string|null, for_day: string|null, minutes_ago: int}
 */
class CompletionReport
{
    /** How many days after today still count as coming up. */
    public const int UPCOMING_DAYS = 7;

    /** How many records the recent activity shows. */
    public const int RECENT_RECORDS = 20;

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
     * The latest records of the household, of any month and member, in the
     * order they were entered and not of the days they are for. `for_day` is
     * only there when a record was entered after the day it is for.
     *
     * @return list<ActivityRecord>
     */
    public static function recentActivity(Household $household): array
    {
        return array_values($household->completions()
            ->with(['task', 'member', 'loggedBy'])
            ->orderByDesc('id')
            ->limit(self::RECENT_RECORDS)
            ->get()
            ->map(function (Completion $record) use ($household): array {
                $enteredAt = $record->created_at ?? CarbonImmutable::now();

                return [
                    'id' => $record->id,
                    'name' => $record->task_name,
                    'emoji' => $record->task->emoji,
                    'points' => $record->points,
                    'bonus_points' => $record->bonus_points,
                    'member_name' => $record->member->name,
                    'member_color' => $record->member->color->value,
                    'member_emoji' => $record->member->emoji,
                    // Only when somebody else entered it.
                    'logged_by_name' => $record->logged_by_member_id === $record->member_id
                        ? null
                        : $record->loggedBy->name,
                    'for_day' => $record->done_on === HouseholdTime::dayOf($household, $enteredAt)->toDateString()
                        ? null
                        : $record->done_on,
                    'minutes_ago' => max(0, (int) $enteredAt->diffInMinutes(CarbonImmutable::now())),
                ];
            })
            ->all());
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
     * What each member did in a period, by member id: each task with how many
     * times and the points it brought, bonus included, with the most points
     * first. A task has the name of its latest record. Members without
     * completions are left out.
     *
     * @return array<int, list<array{id: int, name: string, emoji: string|null, count: int, points: int}>>
     */
    public static function tasksByMember(Household $household, CarbonInterface $from, CarbonInterface $to): array
    {
        $rows = $household->completions()
            ->whereBetween('done_on', [$from->toDateString(), $to->toDateString()])
            ->groupBy('member_id', 'task_id')
            ->selectRaw('member_id, task_id, count(*) as times, sum(points) as points, max(id) as last_id')
            ->toBase()
            ->get();

        $names = $household->completions()->whereKey($rows->pluck('last_id'))->pluck('task_name', 'id');
        $emojis = $household->tasks()->whereKey($rows->pluck('task_id'))->pluck('emoji', 'id');

        $tasks = $rows
            ->map(fn (object $row): array => [
                'member_id' => (int) $row->member_id,
                'id' => (int) $row->task_id,
                'name' => (string) $names[$row->last_id],
                'emoji' => $emojis[$row->task_id],
                'count' => (int) $row->times,
                'points' => (int) $row->points,
            ])
            ->sortBy(fn (array $task): array => [-$task['points'], Str::lower(Str::ascii($task['name'])), $task['id']]);

        $byMember = [];

        foreach ($tasks as ['member_id' => $memberId, 'id' => $id, 'name' => $name, 'emoji' => $emoji, 'count' => $count, 'points' => $points]) {
            $byMember[$memberId][] = compact('id', 'name', 'emoji', 'count', 'points');
        }

        return $byMember;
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

    /**
     * Who led each day: the ids of the members with the most points on it, all
     * of them when tied, in a fixed order. A tie shares the day in equal parts.
     * A day without points has no leader and is left out.
     *
     * It takes what `pointsByDay()` gives, so a month is still one query. Every
     * calendar reads the leaders here.
     *
     * @param  array<string, array<int, int>>  $pointsByDay
     * @return list<LedDay>
     */
    public static function dayLeaders(array $pointsByDay): array
    {
        $days = [];

        foreach ($pointsByDay as $day => $members) {
            $top = max([0, ...array_values($members)]);

            if ($top > 0) {
                $days[] = ['day' => $day, 'leaders' => array_keys($members, $top, true)];
            }
        }

        return $days;
    }
}
