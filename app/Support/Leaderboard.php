<?php

namespace App\Support;

use App\Models\Household;
use App\Models\Member;
use Carbon\CarbonInterface;
use Illuminate\Support\Str;

/**
 * Who is ahead in a month of the household. Every screen that needs positions
 * or the members with the most points reads them here. Nothing is stored: the
 * points are sums over the records of the month.
 */
class Leaderboard
{
    /**
     * Every active member, and the removed ones with records in the month, with
     * the most points first and then by name. Members with the same points share
     * a position, and the next one skips the places they take: 1, 2, 2, 4. All
     * members tied at the top lead. Nobody leads a month without points.
     *
     * @param  CarbonInterface  $month  Any day of the month, in the timezone of the household.
     * @return list<array{id: int, name: string, color: string, emoji: string|null, points: int, position: int, isLeader: bool, isRemoved: bool}>
     */
    public static function standings(Household $household, CarbonInterface $month): array
    {
        $points = CompletionReport::pointsByMember(
            $household,
            $month->toImmutable()->startOfMonth(),
            $month->toImmutable()->endOfMonth(),
        );

        $members = $household->members()->get()
            ->filter(fn (Member $member): bool => $member->removed_at === null || isset($points[$member->id]))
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
                'isRemoved' => $member->removed_at !== null,
            ];
        }

        return $standings;
    }
}
