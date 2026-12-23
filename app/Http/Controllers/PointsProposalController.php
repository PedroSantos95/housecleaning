<?php

namespace App\Http\Controllers;

use App\Enums\ProposalStatus;
use App\Http\Requests\PointsProposalRequest;
use App\Models\PointsProposal;
use App\Models\Task;
use App\Support\CurrentHousehold;
use App\Support\HouseholdTime;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class PointsProposalController extends Controller
{
    /** How many decided proposals the list shows. */
    private const int DECIDED_SHOWN = 50;

    /**
     * Show the open proposals, oldest first, and the latest decided ones. The
     * whole household sees both.
     */
    public function index(): Response
    {
        Gate::authorize('viewAny', PointsProposal::class);

        $with = ['household', 'task', 'member', 'decidedBy'];

        return Inertia::render('proposals/Index', [
            'open' => $this->present(PointsProposal::query()->open()->with($with)->orderBy('id')->get()),
            'decided' => $this->present(
                PointsProposal::query()
                    ->whereNotIn('status', [ProposalStatus::Open, ProposalStatus::Replaced])
                    ->with($with)
                    ->orderByDesc('decided_at')
                    ->orderByDesc('id')
                    ->limit(self::DECIDED_SHOWN)
                    ->get(),
            ),
            'canDecide' => Gate::allows('create', Task::class),
        ]);
    }

    /**
     * Propose other points for a task. It takes the place of an open proposal
     * by the same member. That one is not edited, so the admin never accepts
     * points they did not see.
     */
    public function store(PointsProposalRequest $request, Task $task, CurrentHousehold $current): RedirectResponse
    {
        $member = $current->member() ?? abort(404);
        $values = $request->proposal();

        $task->household->changeTasks(function () use ($task, $member, $values): void {
            $task->refresh();

            if (! $task->active) {
                throw ValidationException::withMessages(['points' => __('proposal.task_inactive')]);
            }

            if ($task->points === $values['points']) {
                throw ValidationException::withMessages(['points' => __('proposal.same_points')]);
            }

            PointsProposal::query()->open()
                ->where('task_id', $task->id)
                ->where('member_id', $member->id)
                ->update(PointsProposal::decision(ProposalStatus::Replaced, $member));

            PointsProposal::query()->create([...$values, 'task_id' => $task->id, 'member_id' => $member->id]);
        });

        $this->toast('success', __('proposal.sent', ['name' => $task->name]));

        return to_route('tasks');
    }

    /**
     * Give the task the proposed points from now on. Records already made keep
     * the ones they copied.
     */
    public function accept(PointsProposal $proposal): RedirectResponse
    {
        return $this->decide($proposal, ProposalStatus::Accepted);
    }

    public function decline(PointsProposal $proposal): RedirectResponse
    {
        return $this->decide($proposal, ProposalStatus::Declined);
    }

    private function decide(PointsProposal $proposal, ProposalStatus $status): RedirectResponse
    {
        Gate::authorize('update', $proposal);

        $admin = app(CurrentHousehold::class)->member();

        $decided = $proposal->household->changeTasks(function () use ($proposal, $status, $admin): bool {
            // A second tap, or a proposal replaced or closed in the meantime.
            if ($proposal->refresh()->status !== ProposalStatus::Open) {
                return false;
            }

            if ($status === ProposalStatus::Accepted) {
                $proposal->task->update(['points' => $proposal->points]);
            }

            return $proposal->update(PointsProposal::decision($status, $admin));
        });

        $points = $proposal->task->points;

        $decided
            ? $this->toast('success', __($status === ProposalStatus::Accepted ? 'proposal.accepted_toast' : 'proposal.declined_toast', [
                'name' => $proposal->task->name,
                'points' => $points === 1 ? __('task.points_one') : __('task.points_other', ['count' => $points]),
            ]))
            : $this->toast('error', __('proposal.not_open'));

        return to_route('proposals');
    }

    /**
     * @param  Collection<int, PointsProposal>  $proposals
     * @return list<array<string, mixed>>
     */
    private function present(Collection $proposals): array
    {
        return array_values($proposals->map(fn (PointsProposal $proposal): array => [
            ...$proposal->only(['id', 'points', 'reason', 'status']),
            'task_name' => $proposal->task->name,
            'task_emoji' => $proposal->task->emoji,
            'task_points' => $proposal->task->points,
            'member_name' => $proposal->member->name,
            'decided_by_name' => $proposal->decidedBy?->name,
            'decided_on' => $proposal->decided_at === null
                ? null
                : HouseholdTime::dayOf($proposal->household, $proposal->decided_at)->toDateString(),
        ])->all());
    }

    private function toast(string $type, string $message): void
    {
        Inertia::flash('toast', ['type' => $type, 'message' => $message]);
    }
}
