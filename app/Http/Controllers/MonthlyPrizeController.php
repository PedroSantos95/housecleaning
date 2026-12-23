<?php

namespace App\Http\Controllers;

use App\Http\Requests\MonthlyPrizeRequest;
use App\Models\MonthlyPrize;
use App\Support\CurrentHousehold;
use App\Support\HouseholdTime;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;

class MonthlyPrizeController extends Controller
{
    /**
     * Set or change the prize of this month or of the next one. The month is
     * in the address, so a page left open past midnight on the 1st cannot
     * change the prize of another month by mistake.
     *
     * Hoje and Classificação both have the button, so this goes back.
     */
    public function update(MonthlyPrizeRequest $request, string $month, CurrentHousehold $current): RedirectResponse
    {
        $member = $current->member() ?? abort(404);
        $household = $member->household;
        $day = CarbonImmutable::parse("{$month}-01", $household->timezone);

        $household->changeMonth(function () use ($request, $member, $household, $day): void {
            if (! HouseholdTime::isMonthOpen($household, $day) && ! $day->equalTo(HouseholdTime::nextMonth($household))) {
                throw ValidationException::withMessages(['description' => __('prize.month_not_open')]);
            }

            // The unique index settles two requests that arrive together: the
            // second one finds the prize of the first and changes it.
            MonthlyPrize::query()->updateOrCreate(
                ['month' => MonthlyPrize::monthKey($day)],
                ['description' => $request->description(), 'updated_by_member_id' => $member->id],
            );
        });

        Inertia::flash('toast', ['type' => 'success', 'message' => __('prize.saved')]);

        return back(fallback: route('leaderboard'));
    }
}
