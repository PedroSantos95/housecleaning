<?php

namespace App\Support;

use App\Models\Completion;
use App\Models\Household;
use App\Models\MonthlyPrize;
use Carbon\CarbonImmutable;
use Illuminate\Support\Str;

/**
 * A month of the Calendário page: who led each day and who did what on it.
 * The whole month comes at once, so opening a day asks for nothing more.
 *
 * A closed month has the names, colours and emojis of its `MonthResult`. The
 * open one has the current ones, with the removed members who have records.
 *
 * @phpstan-import-type Standing from Leaderboard
 *
 * @phpstan-type CalendarRecord array{id: int, name: string, emoji: string|null, points: int, bonus_points: int, logged_by_name: string|null}
 * @phpstan-type MemberDay array{id: int, points: int, records: list<CalendarRecord>}
 * @phpstan-type CalendarDay array{day: string, leaders: list<int>, members: list<MemberDay>}
 */
class CalendarMonth
{
    /**
     * Whether the calendar has a month: from the one the household was created
     * in to this one.
     *
     * @param  CarbonImmutable  $month  The start of the month, in the timezone of the household.
     */
    public static function exists(Household $household, CarbonImmutable $month): bool
    {
        return $month->betweenIncluded(HouseholdTime::firstMonth($household), HouseholdTime::thisMonth($household));
    }

    /**
     * Days without records are left out. The members of a day have the most
     * points first and then follow their names.
     *
     * @param  CarbonImmutable  $month  The start of the month, in the timezone of the household.
     * @return array{
     *     month: string,
     *     previousMonth: string|null,
     *     nextMonth: string|null,
     *     today: string,
     *     members: list<Standing>,
     *     days: list<CalendarDay>,
     * }
     */
    public static function present(Household $household, CarbonImmutable $month): array
    {
        $result = $household->monthResults()->where('month', MonthlyPrize::monthKey($month))->first();
        $members = $result?->present()['standings'] ?? Leaderboard::standings($household, $month);
        $names = array_column($members, 'name', 'id');
        $emojis = $result === null
            ? null
            : array_column(array_merge(...array_column($result->standings, 'tasks')), 'emoji', 'id');

        $records = $household->completions()
            ->whereBetween('done_on', [$month->toDateString(), $month->endOfMonth()->toDateString()])
            ->with(['task', 'loggedBy'])
            ->orderBy('id')
            ->get()
            ->groupBy(['done_on', 'member_id']);
        $pointsByDay = CompletionReport::pointsByDay($household, $month, $month->endOfMonth());

        $days = array_map(function (array $led) use ($pointsByDay, $records, $names, $emojis): array {
            $points = $pointsByDay[$led['day']];
            $ids = array_keys($points);
            usort($ids, fn (int $one, int $other): int => [-$points[$one], self::sortKey($names[$one] ?? ''), $one]
                <=> [-$points[$other], self::sortKey($names[$other] ?? ''), $other]);

            return [
                ...$led,
                'members' => array_map(fn (int $id): array => [
                    'id' => $id,
                    'points' => $points[$id],
                    'records' => array_values($records[$led['day']][$id]->map(fn (Completion $record): array => [
                        ...$record->only(['id', 'points', 'bonus_points']),
                        'name' => $record->task_name,
                        'emoji' => $emojis === null ? $record->task->emoji : $emojis[$record->task_id] ?? null,
                        // Only when somebody else entered it.
                        'logged_by_name' => $record->logged_by_member_id === $id
                            ? null
                            : $names[$record->logged_by_member_id] ?? $record->loggedBy->name,
                    ])->all()),
                ], $ids),
            ];
        }, CompletionReport::dayLeaders($pointsByDay));

        return [
            'month' => $month->format('Y-m'),
            'previousMonth' => self::keyIfExists($household, $month->subMonth()),
            'nextMonth' => self::keyIfExists($household, $month->addMonth()),
            'today' => HouseholdTime::today($household)->toDateString(),
            'members' => $members,
            'days' => $days,
        ];
    }

    private static function keyIfExists(Household $household, CarbonImmutable $month): ?string
    {
        return self::exists($household, $month) ? $month->format('Y-m') : null;
    }

    private static function sortKey(string $name): string
    {
        return Str::lower(Str::ascii($name));
    }
}
