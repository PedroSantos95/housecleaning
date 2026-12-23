<?php

namespace App\Http\Controllers;

use App\Actions\AddStarterTasks;
use App\Enums\ProposalStatus;
use App\Http\Requests\TaskRequest;
use App\Models\Household;
use App\Models\PointsProposal;
use App\Models\Task;
use App\Support\CompletionReport;
use App\Support\CompletionService;
use App\Support\CurrentHousehold;
use App\Support\HouseholdTime;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\QueryException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class TaskController extends Controller
{
    /**
     * Show the tasks of the household. Only the admin gets the deactivated
     * ones.
     */
    public function index(CurrentHousehold $current): Response
    {
        $member = $current->member() ?? abort(404);
        $household = $member->household;
        $today = HouseholdTime::today($household)->toDateString();
        $canManage = Gate::allows('create', Task::class);
        $tasks = Task::query()
            ->with(['household', 'lastCompletion.member'])
            ->get()
            ->sortBy(fn (Task $task): string => Str::lower(Str::ascii($task->name)));

        $proposals = PointsProposal::query()->open()->get();
        $own = $proposals->where('member_id', $member->id)->keyBy('task_id');

        return Inertia::render('tasks/Index', [
            'tasks' => array_map(fn (array $task): array => [
                ...$task,
                'own_proposal' => $own->get($task['id'])?->only(['points', 'reason']),
            ], $this->present($tasks->where('active', true), $today)),
            'inactiveTasks' => $canManage ? $this->present($tasks->where('active', false), $today) : [],
            'canManage' => $canManage,
            'openProposals' => $proposals->count(),
            'today' => $today,
            'earlierDays' => CompletionService::earlierDays($household),
            'members' => CompletionService::membersToChoose($member),
        ]);
    }

    public function create(): Response
    {
        Gate::authorize('create', Task::class);

        return Inertia::render('tasks/Create');
    }

    public function store(TaskRequest $request, CurrentHousehold $current): RedirectResponse
    {
        $household = $this->household($current);
        $values = $request->task();

        $household->changeTasks(function () use ($household, $values): void {
            $this->ensureNameIsFree($household, $values['name']);

            $household->tasks()->create($values);
        });

        return $this->done('success', __('task.created', ['name' => $values['name']]));
    }

    /**
     * Add the starter set. A second tap finds the tasks of the first and adds
     * nothing.
     */
    public function storeStarters(CurrentHousehold $current, AddStarterTasks $addStarterTasks): RedirectResponse
    {
        Gate::authorize('create', Task::class);

        return $addStarterTasks->handle($this->household($current))
            ? $this->done('success', __('task.starters_added'))
            : $this->done('error', __('task.starters_refused'));
    }

    public function edit(Task $task): Response
    {
        Gate::authorize('update', $task);

        return Inertia::render('tasks/Edit', [
            'task' => $task->only(['id', 'name', 'emoji', 'points', 'interval_days']),
        ]);
    }

    public function update(TaskRequest $request, Task $task): RedirectResponse
    {
        $values = $request->task();

        $task->household->changeTasks(function () use ($task, $values): void {
            // A deactivated task holds no name. Reactivating it checks.
            if ($task->refresh()->active) {
                $this->ensureNameIsFree($task->household, $values['name'], $task);
            }

            $task->update($values);
        });

        return $this->done('success', __('task.updated'));
    }

    /**
     * Take a task off the lists. Its open proposals are closed with it.
     */
    public function deactivate(Task $task, CurrentHousehold $current): RedirectResponse
    {
        Gate::authorize('update', $task);

        $task->household->changeTasks(function () use ($task, $current): void {
            $task->update(['active' => false]);

            PointsProposal::query()->open()
                ->where('task_id', $task->id)
                ->update(PointsProposal::decision(ProposalStatus::Closed, $current->member()));
        });

        return $this->done('success', __('task.deactivated', ['name' => $task->name]));
    }

    public function reactivate(Task $task): RedirectResponse
    {
        Gate::authorize('update', $task);

        $reactivated = $task->household->changeTasks(function () use ($task): bool {
            if ($task->household->hasTaskNamed($task->refresh()->name, $task)) {
                return false;
            }

            return $task->update(['active' => true]);
        });

        return $reactivated
            ? $this->done('success', __('task.reactivated', ['name' => $task->name]))
            : $this->done('error', __('task.reactivate_name_taken', ['name' => $task->name]));
    }

    /**
     * Delete a task nobody has a record of. The foreign key of the records
     * refuses the others, also when one is made at the same moment. Proposals
     * for its points are not records, so they go with it.
     */
    public function destroy(Task $task): RedirectResponse
    {
        Gate::authorize('delete', $task);

        try {
            $task->household->changeTasks(function () use ($task): void {
                PointsProposal::query()->where('task_id', $task->id)->delete();

                $task->delete();
            });
        } catch (QueryException $exception) {
            // SQLSTATE class 23 is an integrity constraint violation.
            throw_unless(str_starts_with((string) $exception->getCode(), '23'), $exception);

            return $this->done('error', __('task.has_records', ['name' => $task->name]));
        }

        return $this->done('success', __('task.deleted', ['name' => $task->name]));
    }

    private function household(CurrentHousehold $current): Household
    {
        return $current->get() ?? abort(404);
    }

    private function ensureNameIsFree(Household $household, string $name, ?Task $except = null): void
    {
        if ($household->hasTaskNamed($name, $except)) {
            throw ValidationException::withMessages(['name' => __('task.name_taken')]);
        }
    }

    /**
     * @param  Collection<int, Task>  $tasks
     * @return list<array{id: int, ...<string, mixed>}>
     */
    private function present(Collection $tasks, string $today): array
    {
        return array_values($tasks->map(
            fn (Task $task): array => [
                ...$task->only(['id', 'name', 'emoji', 'points', 'interval_days']),
                'bonus_points' => CompletionService::bonusOn($task, $today),
                'last_done_on' => $task->lastCompletion?->done_on,
                'last_done_by' => $task->lastCompletion?->member->name,
                'next_due_on' => CompletionReport::nextDueOn($task),
            ],
        )->all());
    }

    private function done(string $type, string $message): RedirectResponse
    {
        Inertia::flash('toast', ['type' => $type, 'message' => $message]);

        return to_route('tasks');
    }
}
