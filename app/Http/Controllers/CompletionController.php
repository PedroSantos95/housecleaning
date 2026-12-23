<?php

namespace App\Http\Controllers;

use App\Http\Requests\CompletionRequest;
use App\Models\Completion;
use App\Models\Task;
use App\Support\CompletionService;
use App\Support\CurrentHousehold;
use App\Support\HouseholdTime;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class CompletionController extends Controller
{
    /**
     * Show the records of this month that the signed-in member can remove:
     * their own, or everyone's for the admin.
     */
    public function index(CurrentHousehold $current): Response
    {
        $member = $current->member() ?? abort(404);
        $today = HouseholdTime::today($member->household);

        $completions = $member->household->completions()
            ->where('done_on', '>=', $today->startOfMonth()->toDateString())
            ->when(! $member->isAdmin(), fn ($query) => $query->where('member_id', $member->id))
            ->with(['task', 'member'])
            ->orderByDesc('done_on')
            ->orderByDesc('id')
            ->get();

        return Inertia::render('completions/Index', [
            'completions' => $completions->map(fn (Completion $completion): array => [
                ...$completion->only(['id', 'points', 'done_on']),
                'name' => $completion->task_name,
                'emoji' => $completion->task->emoji,
                'member_name' => $completion->member->name,
            ]),
            'showsEveryone' => $member->isAdmin(),
            'today' => $today->toDateString(),
        ]);
    }

    /**
     * Mark a task as done by the signed-in member, today or on an earlier day.
     * Any page may hold the button, so this goes back to it.
     */
    public function store(
        CompletionRequest $request,
        Task $task,
        CurrentHousehold $current,
        CompletionService $completions,
    ): RedirectResponse {
        $member = $current->member() ?? abort(404);
        $doneOn = $request->validated('done_on');

        $completion = $completions->record(
            $task,
            $member,
            $request->validated('idempotency_key'),
            doneOn: $doneOn === null ? null : CarbonImmutable::parse($doneOn, $task->household->timezone),
        );

        $isToday = $completion->done_on === HouseholdTime::today($task->household)->toDateString();

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => __($isToday ? 'completion.recorded' : 'completion.recorded_on', [
                'name' => $completion->task_name,
                'points' => $completion->points === 1
                    ? __('task.points_one')
                    : __('task.points_other', ['count' => $completion->points]),
                'day' => CarbonImmutable::parse($completion->done_on, 'UTC')->format('d/m/Y'),
            ]),
            // The record that «Anular» removes. A repeated request may find
            // one that was removed since.
            'undo' => $completion->trashed() ? null : $completion->id,
        ]);

        return back(fallback: route('tasks'));
    }

    /**
     * Remove a record. A repeated request finds it removed and succeeds too.
     */
    public function destroy(Completion $completion, CompletionService $completions): RedirectResponse
    {
        Gate::authorize('delete', $completion);

        $completions->remove($completion);

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => __('completion.removed', ['name' => $completion->task_name]),
        ]);

        return back(fallback: route('completions'));
    }
}
