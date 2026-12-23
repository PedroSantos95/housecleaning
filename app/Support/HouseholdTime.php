<?php

namespace App\Support;

use App\Models\Household;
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

    /** The start of the first day of this month. */
    public static function thisMonth(Household $household): CarbonImmutable
    {
        return CarbonImmutable::now($household->timezone)->startOfMonth();
    }

    /**
     * Whether the month of a day still takes changes, such as adding and
     * removing records. Only the current one does. Every rule about closed
     * months asks here.
     *
     * @param  CarbonInterface  $day  A day in the timezone of the household.
     */
    public static function isMonthOpen(Household $household, CarbonInterface $day): bool
    {
        return $day->format('Y-m') === self::thisMonth($household)->format('Y-m');
    }
}
