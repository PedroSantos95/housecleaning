<?php

namespace App\Http\Controllers;

use App\Models\MonthResult;
use App\Support\CurrentHousehold;
use App\Support\MonthRecap;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class MonthResultController extends Controller
{
    /**
     * Show the months that closed, newest first, with how each one ended.
     */
    public function index(): Response
    {
        Gate::authorize('viewAny', MonthResult::class);

        return Inertia::render('leaderboard/Months', [
            'results' => MonthResult::query()
                ->orderByDesc('month')
                ->get()
                ->map(fn (MonthResult $result): array => $result->present()),
        ]);
    }

    /**
     * Show the recap of a closed month, with the numbers of the signed-in
     * member in the month before.
     */
    public function show(MonthResult $result, CurrentHousehold $current): Response
    {
        Gate::authorize('view', $result);

        return Inertia::render('leaderboard/Recap', MonthRecap::present($result, $current->member()));
    }

    /**
     * Stop showing a result on Hoje to the signed-in member. The others still
     * see it. Doing it again changes nothing.
     */
    public function dismiss(MonthResult $result, CurrentHousehold $current): RedirectResponse
    {
        Gate::authorize('view', $result);

        $member = $current->member() ?? abort(404);
        // An old page can dismiss an older month. That does not bring the
        // latest one back.
        $member->update(['dismissed_month' => max($member->dismissed_month, $result->month)]);

        return back(fallback: route('dashboard'));
    }
}
