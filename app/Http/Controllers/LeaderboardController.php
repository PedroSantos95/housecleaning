<?php

namespace App\Http\Controllers;

use App\Models\MonthlyPrize;
use App\Support\Badges;
use App\Support\CompletionReport;
use App\Support\CurrentHousehold;
use App\Support\HouseholdTime;
use App\Support\Leaderboard;
use App\Support\Streaks;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class LeaderboardController extends Controller
{
    /**
     * Show the standings of this month, with what each member did in it, their
     * streak and badges, and the prize. Only the admin sees the one set for
     * next month.
     */
    public function __invoke(CurrentHousehold $current): Response
    {
        $household = $current->get() ?? abort(404);
        $today = HouseholdTime::today($household);
        $canSetPrize = Gate::allows('create', MonthlyPrize::class);
        $tasks = CompletionReport::tasksByMember($household, $today->startOfMonth(), $today->endOfMonth());
        $streaks = Streaks::current($household);
        $badges = Badges::byMember($household);

        return Inertia::render('leaderboard/Index', [
            'standings' => array_map(fn (array $standing): array => [
                ...$standing,
                'tasks' => $tasks[$standing['id']] ?? [],
                'streak' => $streaks[$standing['id']] ?? 0,
                'badges' => $badges[$standing['id']] ?? [],
            ], Leaderboard::standings($household, $today)),
            'prize' => MonthlyPrize::present($household, $today),
            'nextPrize' => $canSetPrize
                ? MonthlyPrize::present($household, HouseholdTime::nextMonth($household))
                : null,
            'canSetPrize' => $canSetPrize,
            'today' => $today->toDateString(),
        ]);
    }
}
