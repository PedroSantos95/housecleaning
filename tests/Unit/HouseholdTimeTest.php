<?php

namespace Tests\Unit;

use App\Models\Household;
use App\Support\HouseholdTime;
use Illuminate\Support\Carbon;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Same cases as `tests/js/dates.test.mjs`.
 */
class HouseholdTimeTest extends TestCase
{
    #[DataProvider('instants')]
    public function test_today_and_this_month_follow_the_household_timezone(string $now, string $timezone, string $day): void
    {
        $this->travelTo(Carbon::parse($now));
        $household = new Household(['timezone' => $timezone]);

        $this->assertSame("{$day} 00:00", HouseholdTime::today($household)->format('Y-m-d H:i'));
        $this->assertSame(substr($day, 0, 7).'-01 00:00', HouseholdTime::thisMonth($household)->format('Y-m-d H:i'));
        $this->assertSame($timezone, HouseholdTime::today($household)->getTimezone()->getName());
    }

    /**
     * @return array<string, array{string, string, string}>
     */
    public static function instants(): array
    {
        return [
            'winter' => ['2027-01-05T09:30:00Z', 'Europe/Lisbon', '2027-01-05'],
            'last second of a summer month' => ['2027-07-31T22:59:59Z', 'Europe/Lisbon', '2027-07-31'],
            'first second of a summer month' => ['2027-07-31T23:00:00Z', 'Europe/Lisbon', '2027-08-01'],
            'last second of the year' => ['2027-12-31T23:59:59Z', 'Europe/Lisbon', '2027-12-31'],
            'after midnight in the Azores' => ['2027-08-01T00:30:00Z', 'Atlantic/Azores', '2027-08-01'],
            'before midnight in the Azores' => ['2027-07-31T23:30:00Z', 'Atlantic/Azores', '2027-07-31'],
        ];
    }

    public function test_the_start_of_a_day_converts_to_stored_time(): void
    {
        $this->travelTo(Carbon::parse('2027-07-15T12:00:00Z'));

        $this->assertSame('2027-07-14 23:00', HouseholdTime::today(new Household)->utc()->format('Y-m-d H:i'));
        $this->assertSame('2027-06-30 23:00', HouseholdTime::thisMonth(new Household)->utc()->format('Y-m-d H:i'));
    }
}
