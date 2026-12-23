<?php

namespace App\Support;

use App\Models\Household;
use App\Models\Member;
use Carbon\CarbonImmutable;

/**
 * Consecutive days on which a member has at least one record. They are worked
 * out from the `done_on` days each time and never stored, so an undone or an
 * earlier record counts at once.
 */
class Streaks
{
    /**
     * The streak of each member, by member id: how many days in a row up to
     * today, or up to yesterday while today has no record yet. A member
     * without a streak is left out.
     *
     * @param  Member|null  $only  Work out only the one of this member.
     * @return array<int, int>
     */
    public static function current(Household $household, ?Member $only = null): array
    {
        $today = HouseholdTime::today($household);
        $streaks = [];

        foreach (self::daysByMember($household, $only) as $memberId => $days) {
            $has = array_flip($days);
            $day = isset($has[$today->toDateString()]) ? $today : $today->subDay();

            for ($length = 0; isset($has[$day->toDateString()]); $day = $day->subDay()) {
                $length++;
            }

            if ($length > 0) {
                $streaks[$memberId] = $length;
            }
        }

        return $streaks;
    }

    /**
     * The longest one a member ever had. A record for an earlier day that
     * fills a gap joins the days around it, whenever it is entered.
     */
    public static function longest(Member $member): int
    {
        $longest = 0;
        $length = 0;
        $next = null;

        foreach (self::daysByMember($member->household, $member)[$member->id] ?? [] as $day) {
            $length = $day === $next ? $length + 1 : 1;
            $longest = max($longest, $length);
            $next = CarbonImmutable::parse($day, 'UTC')->addDay()->toDateString();
        }

        return $longest;
    }

    /**
     * @return array<int, list<string>> The days with records, oldest first, by member id.
     */
    private static function daysByMember(Household $household, ?Member $only): array
    {
        $rows = $household->completions()
            ->when($only !== null, fn ($query) => $query->where('member_id', $only?->id))
            ->select(['member_id', 'done_on'])
            ->distinct()
            ->orderBy('done_on')
            ->toBase()
            ->get();

        $days = [];

        foreach ($rows as $row) {
            $days[(int) $row->member_id][] = (string) $row->done_on;
        }

        return $days;
    }
}
