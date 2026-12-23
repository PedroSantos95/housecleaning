<?php

namespace App\Support;

use App\Models\Household;
use App\Models\MonthlyPrize;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;

/**
 * Days and months as the household lives them. Both start at local midnight,
 * so call `utc()` on them, or on the start of the next one, to compare with
 * stored times. Keep in step with `resources/js/lib/dates.ts`.
 */
class HouseholdTime
{
    /** The start of today. `toDateString()` gives the calendar day. */
    public static function today(Household $household): CarbonImmutable
    {
        return CarbonImmutable::now($household->timezone)->startOfDay();
    }

    /** The start of the day of an instant, for example a stored UTC time. */
    public static function dayOf(Household $household, CarbonInterface $instant): CarbonImmutable
    {
        return $instant->toImmutable()->setTimezone($household->timezone)->startOfDay();
    }

    /**
     * Whether an hour of today, from 0 to 23, is the current one. Each hour
     * comes once a day, also when the clocks change. One that is skipped is
     * the next one, and one that repeats is the first of the two.
     */
    public static function isHourNow(Household $household, int $hour): bool
    {
        $start = self::today($household)->setTime($hour, 0)->getTimestamp();
        $now = CarbonImmutable::now()->getTimestamp();

        return $start <= $now && $now < $start + 3600;
    }

    /** The start of the first day of this month. */
    public static function thisMonth(Household $household): CarbonImmutable
    {
        return CarbonImmutable::now($household->timezone)->startOfMonth();
    }

    /** The start of the first month of the household, the one it was created in. */
    public static function firstMonth(Household $household): CarbonImmutable
    {
        return self::dayOf($household, $household->created_at ?? CarbonImmutable::now())->startOfMonth();
    }

    /** The start of the first day of the month after this one. */
    public static function nextMonth(Household $household): CarbonImmutable
    {
        return self::thisMonth($household)->addMonth();
    }

    /**
     * Whether the month of a day still takes changes, such as adding and
     * removing records. Only the current one does, and not when it already
     * has a result, which a server with a slow clock could find. A month that
     * ended is not open, also before `MonthCloser` gets to it. Every rule
     * about closed months asks here.
     *
     * Before a write, ask inside the lock of the household. Otherwise the
     * month can close between the answer and the write.
     *
     * @param  CarbonInterface  $day  A day in the timezone of the household.
     */
    public static function isMonthOpen(Household $household, CarbonInterface $day): bool
    {
        return $day->format('Y-m') === self::thisMonth($household)->format('Y-m')
            && $household->monthResults()->where('month', MonthlyPrize::monthKey($day))->doesntExist();
    }
}
