<?php

namespace App\Http\Controllers;

use App\Support\CompletionReport;
use App\Support\CurrentHousehold;
use App\Support\HouseholdTime;
use App\Support\Leaderboard;
use Inertia\Inertia;
use Inertia\Response;

class LeaderboardController extends Controller
{
    /**
     * Show the standings of this month, with what each member did in it.
     */
    public function __invoke(CurrentHousehold $current): Response
    {
        $household = $current->get() ?? abort(404);
        $today = HouseholdTime::today($household);
        $tasks = CompletionReport::tasksByMember($household, $today->startOfMonth(), $today->endOfMonth());

        return Inertia::render('leaderboard/Index', [
            'standings' => array_map(fn (array $standing): array => [
                ...$standing,
                'tasks' => $tasks[$standing['id']] ?? [],
            ], Leaderboard::standings($household, $today)),
            'today' => $today->toDateString(),
        ]);
    }
}
