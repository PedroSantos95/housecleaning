<?php

namespace App\Http\Controllers;

use App\Models\MonthlyPrize;
use App\Models\MonthResult;
use App\Models\Task;
use App\Support\CompletionReport;
use App\Support\CompletionService;
use App\Support\CurrentHousehold;
use App\Support\HouseholdTime;
use App\Support\Leaderboard;
use App\Support\Streaks;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class DashboardController extends Controller
{
    /**
     * Show Hoje, the home screen, with what needs doing now.
     */
    public function __invoke(CurrentHousehold $current): Response
    {
        $member = $current->member() ?? abort(404);
        $household = $member->household;
        $day = HouseholdTime::today($household);
        $today = $day->toDateString();

        return Inertia::render('Dashboard', [
            'groups' => array_map(
                fn (array $tasks): array => array_map(fn (Task $task): array => [
                    ...$task->only(['id', 'name', 'emoji', 'points']),
                    'bonus_points' => CompletionService::bonusOn($task, $today),
                    'next_due_on' => CompletionReport::nextDueOn($task),
                ], $tasks),
                CompletionReport::dueTasks($household),
            ),
            'hasTasks' => $household->tasks()->where('active', true)->exists(),
            'canManage' => Gate::allows('create', Task::class),
            'today' => $today,
            'earlierDays' => CompletionService::earlierDays($household),
            'streak' => Streaks::current($household, $member)[$member->id] ?? 0,
            'lastResult' => MonthResult::toAnnounce($member)?->present(),
            'standings' => Leaderboard::standings($household, $day),
            'prize' => MonthlyPrize::present($household, $day),
            'canSetPrize' => Gate::allows('create', MonthlyPrize::class),
            'members' => CompletionService::membersToChoose($member),
            'activity' => CompletionReport::recentActivity($household),
        ]);
    }
}
