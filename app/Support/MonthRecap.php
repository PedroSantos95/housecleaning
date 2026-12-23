<?php

namespace App\Support;

use App\Models\Completion;
use App\Models\Member;
use App\Models\MonthlyPrize;
use App\Models\MonthResult;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * The story of a closed month. Nothing is stored: it is worked out from the
 * `MonthResult` and the records of the month, which cannot change any more.
 * So every month with a result has a recap, however old.
 *
 * Names of members, colours and emojis come from the result and names of tasks
 * from the records, never from the current members and tasks.
 *
 * Everything that ties for a highlight is in it, in a fixed order.
 *
 * @phpstan-import-type FinalStanding from MonthResult
 * @phpstan-import-type LedDay from CompletionReport
 *
 * @phpstan-type RecapStanding array{id: int, name: string, color: string, emoji: string|null, points: int, position: int, isLeader: bool, isRemoved: bool, taskCount: int, bestDay: array{day: string, points: int}|null}
 * @phpstan-type MemberDay array{memberId: int, day: string}
 * @phpstan-type RecapTask array{id: int, name: string, emoji: string|null}
 * @phpstan-type ValuableTask array{id: int, name: string, emoji: string|null, memberIds: list<int>}
 * @phpstan-type Highlights array{
 *     mostDone: array{count: int, tasks: list<RecapTask>},
 *     bestDay: array{points: int, days: list<MemberDay>},
 *     mostValuable: array{points: int, tasks: list<ValuableTask>},
 *     busiestDay: array{count: int, points: int, days: list<string>},
 * }
 */
class MonthRecap
{
    /**
     * The highlights are null in a month without records.
     *
     * @return array{
     *     result: array{id: int, month: string, prize: string|null, standings: list<RecapStanding>},
     *     taskCount: int,
     *     highlights: Highlights|null,
     *     days: list<LedDay>,
     *     previous: array{month: string, points: int, taskCount: int}|null,
     * }
     */
    public static function present(MonthResult $result, ?Member $viewer): array
    {
        $month = CarbonImmutable::parse($result->month, 'UTC');
        $pointsByDay = CompletionReport::pointsByDay($result->household, $month, $month->endOfMonth());
        $records = $result->household->completions()
            ->whereBetween('done_on', [$month->toDateString(), $month->endOfMonth()->toDateString()])
            ->orderBy('id')
            ->get(['id', 'task_id', 'member_id', 'task_name', 'points', 'done_on']);
        $standings = array_map(function (array $standing) use ($pointsByDay): array {
            $standing['taskCount'] = self::taskCount($standing);
            $standing['bestDay'] = self::bestDay($standing['id'], $pointsByDay);
            unset($standing['tasks']);

            return $standing;
        }, $result->standings);

        return [
            'result' => [...$result->present(), 'standings' => $standings],
            'taskCount' => array_sum(array_column($standings, 'taskCount')),
            'highlights' => $records->isEmpty() ? null : self::highlights($result, $records, $pointsByDay),
            'days' => CompletionReport::dayLeaders($pointsByDay),
            'previous' => $viewer === null ? null : self::previous($result, $month, $viewer),
        ];
    }

    /**
     * How many tasks a member did.
     *
     * @param  FinalStanding  $standing
     */
    private static function taskCount(array $standing): int
    {
        return array_sum(array_column($standing['tasks'], 'count'));
    }

    /**
     * The day a member made the most points, the first one when several tie.
     *
     * @param  array<string, array<int, int>>  $pointsByDay
     * @return array{day: string, points: int}|null
     */
    private static function bestDay(int $memberId, array $pointsByDay): ?array
    {
        $best = null;

        foreach ($pointsByDay as $day => $members) {
            if (($members[$memberId] ?? 0) > ($best['points'] ?? 0)) {
                $best = ['day' => $day, 'points' => $members[$memberId]];
            }
        }

        return $best;
    }

    /**
     * What a member did in the month before, or null when it has no result or
     * the member was not in it.
     *
     * @return array{month: string, points: int, taskCount: int}|null
     */
    private static function previous(MonthResult $result, CarbonImmutable $month, Member $viewer): ?array
    {
        $previous = $result->household->monthResults()
            ->where('month', MonthlyPrize::monthKey($month->subMonth()))
            ->first();
        $standing = array_find(
            $previous->standings ?? [],
            fn (array $standing): bool => $standing['id'] === $viewer->id,
        );

        return $previous === null || $standing === null ? null : [
            'month' => substr($previous->month, 0, 7),
            'points' => $standing['points'],
            'taskCount' => self::taskCount($standing),
        ];
    }

    /**
     * @param  Collection<int, Completion>  $records  At least one, oldest entry first.
     * @param  array<string, array<int, int>>  $pointsByDay
     * @return Highlights
     */
    private static function highlights(MonthResult $result, Collection $records, array $pointsByDay): array
    {
        // The result keeps the emojis, because the records do not have them.
        $emojis = array_column(array_merge(...array_column($result->standings, 'tasks')), 'emoji', 'id');
        $names = [];
        $times = [];
        $valuable = [];
        $tasksOnDay = [];
        $topPoints = (int) $records->max('points');

        foreach ($records as $record) {
            // A task renamed during the month has the name of its latest record.
            $names[$record->task_id] = $record->task_name;
            $times[$record->task_id] = ($times[$record->task_id] ?? 0) + 1;
            $tasksOnDay[$record->done_on] = ($tasksOnDay[$record->done_on] ?? 0) + 1;

            if ($record->points === $topPoints) {
                $valuable[$record->task_id][$record->member_id] = $record->member_id;
            }
        }

        asort($names);
        ksort($tasksOnDay);

        $mostTimes = max([0, ...array_values($times)]);
        $mostDone = [];
        $mostValuable = [];

        foreach ($names as $id => $name) {
            $task = ['id' => $id, 'name' => $name, 'emoji' => $emojis[$id] ?? null];

            if ($times[$id] === $mostTimes) {
                $mostDone[] = $task;
            }

            if (isset($valuable[$id])) {
                $mostValuable[] = [...$task, 'memberIds' => array_values($valuable[$id])];
            }
        }

        $bestPoints = max([0, ...array_map(fn (array $members): int => max([0, ...array_values($members)]), array_values($pointsByDay))]);
        $bestDays = [];

        foreach ($pointsByDay as $day => $members) {
            foreach (array_keys($members, $bestPoints, true) as $memberId) {
                $bestDays[] = ['memberId' => $memberId, 'day' => $day];
            }
        }

        // The day with the most tasks. Points settle a tie.
        $busiest = ['count' => 0, 'points' => 0, 'days' => []];

        foreach ($tasksOnDay as $day => $count) {
            $points = array_sum($pointsByDay[$day]);
            $order = [$count, $points] <=> [$busiest['count'], $busiest['points']];

            if ($order > 0) {
                $busiest = ['count' => $count, 'points' => $points, 'days' => [$day]];
            } elseif ($order === 0) {
                $busiest['days'][] = $day;
            }
        }

        return [
            'mostDone' => ['count' => $mostTimes, 'tasks' => $mostDone],
            'bestDay' => ['points' => $bestPoints, 'days' => $bestDays],
            'mostValuable' => ['points' => $topPoints, 'tasks' => $mostValuable],
            'busiestDay' => $busiest,
        ];
    }
}
