<?php

namespace App\Support;

use App\Enums\Badge;
use App\Enums\TaskFrequency;
use App\Models\Household;
use App\Models\Member;
use App\Models\MemberBadge;
use App\Models\MonthResult;

/**
 * The only place that awards badges and announces them. They give no points
 * and nothing about the standings reads them.
 *
 * Every rule looks at the whole past of the member, also at records from
 * before badges existed. Nothing takes a badge away.
 *
 * @phpstan-type EarnedBadge array{key: string, emoji: string, name: string, description: string, earned_on: string}
 */
class Badges
{
    /** How many records of one day earn `TenInADay`. */
    private const int TASKS_IN_A_DAY = 10;

    /**
     * Give a member the badges they earned and do not have yet. Call it inside
     * the lock of the household, after the change that may earn one.
     */
    public static function award(Member $member): void
    {
        $owned = $member->badges()->pluck('badge')->all();

        foreach (Badge::cases() as $badge) {
            if (in_array($badge, $owned, true) || ! self::hasEarned($member, $badge)) {
                continue;
            }

            $member->household->badges()->createOrFirst(['member_id' => $member->id, 'badge' => $badge], [
                'earned_on' => HouseholdTime::today($member->household)->toDateString(),
            ]);
        }
    }

    /**
     * Take the badges that wait for this member and give one celebration for
     * all of them, or null without any. Each badge is taken once, also when
     * two pages open together. The shape is `Celebration` in
     * `resources/js/types/ui.ts`.
     *
     * @return array{color: string, highlight: string, title: string, isBig: bool}|null
     */
    public static function announce(Member $member): ?array
    {
        $badges = $member->badges()
            ->whereNull('announced_at')
            ->orderBy('id')
            ->get()
            ->filter(fn (MemberBadge $earned): bool => $member->badges()
                ->whereKey($earned->id)
                ->whereNull('announced_at')
                ->update(['announced_at' => now()]) === 1)
            ->map(fn (MemberBadge $earned): Badge => $earned->badge);

        if ($badges->isEmpty()) {
            return null;
        }

        return [
            'color' => $member->color->value,
            'highlight' => $badges->map(fn (Badge $badge): string => $badge->emoji())->join(' '),
            'title' => __($badges->count() === 1 ? 'badge.new_one' : 'badge.new_other', [
                'names' => $badges->map(fn (Badge $badge): string => $badge->label())->join(', '),
            ]),
            'isBig' => true,
        ];
    }

    /**
     * What each member has, by member id, in the order they earned them.
     *
     * @return array<int, list<EarnedBadge>>
     */
    public static function byMember(Household $household): array
    {
        $byMember = [];

        foreach ($household->badges()->orderBy('id')->get() as $earned) {
            $byMember[$earned->member_id][] = [
                'key' => $earned->badge->value,
                'emoji' => $earned->badge->emoji(),
                'name' => $earned->badge->label(),
                'description' => $earned->badge->description(),
                'earned_on' => $earned->earned_on,
            ];
        }

        return $byMember;
    }

    private static function hasEarned(Member $member, Badge $badge): bool
    {
        $records = $member->household->completions()->where('member_id', $member->id);

        return match ($badge) {
            Badge::FirstTask => $records->exists(),
            Badge::WeekStreak => Streaks::longest($member) >= 7,
            Badge::MonthStreak => Streaks::longest($member) >= 30,
            Badge::TenInADay => $records
                ->select('done_on')
                ->groupBy('done_on')
                ->havingRaw('count(*) >= ?', [self::TASKS_IN_A_DAY])
                ->exists(),
            // A record does not copy the frequency, so it is the one the task
            // has now.
            Badge::EveryFrequency => array_diff(
                array_column(TaskFrequency::cases(), 'value'),
                $member->household->tasks()
                    ->whereIn('id', $records->select('task_id'))
                    ->distinct()
                    ->pluck('interval_days')
                    ->all(),
            ) === [],
            Badge::MonthWinner => $member->household->monthResults()->get()->contains(
                fn (MonthResult $result): bool => collect($result->standings)->contains(
                    fn (array $standing): bool => $standing['id'] === $member->id && $standing['isLeader'],
                ),
            ),
        };
    }
}
