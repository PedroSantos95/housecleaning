<?php

namespace App\Support;

use App\Models\Completion;
use App\Models\Household;
use App\Models\Member;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Support\Str;

/**
 * Who is ahead in a month of the household. Every screen that needs positions
 * or the members with the most points reads them here. Nothing is stored: the
 * points are sums over the records of the month. `MonthCloser` copies them
 * when the month ends, so read a past month from its `MonthResult`.
 *
 * @phpstan-type Standing array{id: int, name: string, color: string, emoji: string|null, points: int, position: int, isLeader: bool, isRemoved: bool}
 */
class Leaderboard
{
    /**
     * Every active member, and the removed ones with records in the month, with
     * the most points first and then by name. Members with the same points share
     * a position, and the next one skips the places they take: 1, 2, 2, 4. All
     * members tied at the top lead. Nobody leads a month without points.
     *
     * A month that ended has the members it ended with. Who joined or left
     * after it makes no difference, however late it is asked for.
     *
     * @param  CarbonInterface  $month  Any day of the month, in the timezone of the household.
     * @return list<Standing>
     */
    public static function standings(Household $household, CarbonInterface $month): array
    {
        // An instant to compare with stored times.
        $end = $month->toImmutable()->shiftTimezone($household->timezone)->startOfMonth()->addMonth();
        $wasRemoved = fn (Member $member): bool => $member->removed_at?->lessThan($end) ?? false;

        $points = CompletionReport::pointsByMember(
            $household,
            $month->toImmutable()->startOfMonth(),
            $month->toImmutable()->endOfMonth(),
        );

        $members = $household->members()->get()
            ->filter(fn (Member $member): bool => isset($points[$member->id])
                || (! $wasRemoved($member) && ! $member->created_at?->greaterThanOrEqualTo($end)))
            ->sortBy(fn (Member $member): array => [
                -($points[$member->id] ?? 0),
                Str::lower(Str::ascii($member->name)),
                $member->id,
            ]);

        $top = max([0, ...array_values($points)]);
        $standings = [];

        foreach ($members as $member) {
            $earned = $points[$member->id] ?? 0;
            $previous = end($standings);

            $standings[] = [
                'id' => $member->id,
                'name' => $member->name,
                'color' => $member->color->value,
                'emoji' => $member->emoji,
                'points' => $earned,
                'position' => $previous !== false && $previous['points'] === $earned
                    ? $previous['position']
                    : count($standings) + 1,
                'isLeader' => $earned > 0 && $earned === $top,
                'isRemoved' => $wasRemoved($member),
            ];
        }

        return $standings;
    }

    /**
     * Whether a record that was just made put its member ahead of whoever led
     * the month: they are now alone at the top, and without its points they
     * would not be. Reaching a tie is not enough, and neither is the first
     * record of a month, because nobody led it before.
     */
    public static function tookLead(Completion $completion): bool
    {
        $standings = self::standings($completion->household, CarbonImmutable::parse($completion->done_on, 'UTC'));
        $first = $standings[0] ?? null;
        $rival = $standings[1]['points'] ?? 0;

        return $first !== null
            && $first['id'] === $completion->member_id
            && $rival > 0
            && $first['points'] > $rival
            && $rival >= $first['points'] - $completion->points;
    }
}
