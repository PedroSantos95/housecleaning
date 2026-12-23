<?php

namespace App\Http\Controllers;

use App\Models\Task;
use App\Support\CompletionReport;
use App\Support\CompletionService;
use App\Support\CurrentHousehold;
use App\Support\HouseholdTime;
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

        return Inertia::render('Dashboard', [
            'groups' => array_map(
                fn (array $tasks): array => array_map(fn (Task $task): array => [
                    ...$task->only(['id', 'name', 'emoji', 'points']),
                    'next_due_on' => CompletionReport::nextDueOn($task),
                ], $tasks),
                CompletionReport::dueTasks($household),
            ),
            'hasTasks' => $household->tasks()->where('active', true)->exists(),
            'canManage' => Gate::allows('create', Task::class),
            'today' => HouseholdTime::today($household)->toDateString(),
            'earlierDays' => CompletionService::earlierDays($household),
            'members' => CompletionService::membersToChoose($member),
        ]);
    }
}
