<?php

namespace App\Http\Controllers;

use App\Http\Requests\CompletionRequest;
use App\Models\Completion;
use App\Models\Member;
use App\Models\Task;
use App\Support\CompletionService;
use App\Support\CurrentHousehold;
use App\Support\HouseholdTime;
use App\Support\Leaderboard;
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
            ->with(['task', 'member', 'loggedBy'])
            ->orderByDesc('done_on')
            ->orderByDesc('id')
            ->get();

        return Inertia::render('completions/Index', [
            'completions' => $completions->map(fn (Completion $completion): array => [
                ...$completion->only(['id', 'points', 'bonus_points', 'done_on']),
                'name' => $completion->task_name,
                'emoji' => $completion->task->emoji,
                'member_name' => $completion->member->name,
                // Only when somebody else entered it.
                'logged_by_name' => $completion->logged_by_member_id === $completion->member_id
                    ? null
                    : $completion->loggedBy->name,
            ]),
            'showsEveryone' => $member->isAdmin(),
            'today' => $today->toDateString(),
        ]);
    }

    /**
     * Mark a task as done, today or on an earlier day, by the signed-in member
     * or by the one the admin chose.
     * Any page may hold the button, so this goes back to it.
     */
    public function store(
        CompletionRequest $request,
        Task $task,
        CurrentHousehold $current,
        CompletionService $completions,
    ): RedirectResponse {
        $loggedBy = $current->member() ?? abort(404);
        $memberId = $request->validated('member_id');
        $doneOn = $request->validated('done_on');

        $completion = $completions->record(
            $task,
            $loggedBy,
            $request->validated('idempotency_key'),
            member: $memberId === null ? null : Member::query()->findOrFail((int) $memberId),
            doneOn: $doneOn === null ? null : CarbonImmutable::parse($doneOn, $task->household->timezone),
        );

        $isToday = $completion->done_on === HouseholdTime::today($task->household)->toDateString();
        $isOwn = $completion->member_id === $loggedBy->id;

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => __(match (true) {
                $isOwn => $isToday ? 'completion.recorded' : 'completion.recorded_on',
                default => $isToday ? 'completion.recorded_for' : 'completion.recorded_for_on',
            }, [
                'member' => $completion->member->name,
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

        if (! $completion->trashed()) {
            Inertia::flash('celebration', $this->celebrationOf($completion, $isOwn));
        }

        return back(fallback: route('tasks'));
    }

    /**
     * What the person who tapped sees for a moment. The colour is of the
     * member who earned the points, and their name shows when it is not the
     * same person. The shape is `Celebration` in `resources/js/types/ui.ts`.
     *
     * @return array<string, mixed>
     */
    private function celebrationOf(Completion $completion, bool $isOwn): array
    {
        $member = $completion->member;
        $tookLead = Leaderboard::tookLead($completion);

        return [
            'color' => $member->color->value,
            'highlight' => "+{$completion->points}",
            'title' => match (true) {
                $tookLead && $isOwn => __('completion.took_lead'),
                $tookLead => __('completion.took_lead_for', ['member' => $member->name]),
                $isOwn => null,
                default => $member->name,
            },
            'isBig' => $tookLead,
        ];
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
