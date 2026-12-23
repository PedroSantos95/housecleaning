<?php

namespace App\Http\Controllers;

use App\Support\CalendarMonth;
use App\Support\CurrentHousehold;
use App\Support\HouseholdTime;
use Carbon\CarbonImmutable;
use Inertia\Inertia;
use Inertia\Response;

class CalendarController extends Controller
{
    /**
     * Show who led each day of a month, this one when none is given. Months
     * before the household and after this one do not exist.
     *
     * @param  string|null  $month  For example `2027-01`. The route checks the format.
     */
    public function __invoke(CurrentHousehold $current, ?string $month = null): Response
    {
        $household = $current->get() ?? abort(404);
        $start = $month === null
            ? HouseholdTime::thisMonth($household)
            : CarbonImmutable::parse("{$month}-01", $household->timezone);

        abort_unless(CalendarMonth::exists($household, $start), 404);

        return Inertia::render('calendar/Index', CalendarMonth::present($household, $start));
    }
}
