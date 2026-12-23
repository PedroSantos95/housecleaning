<?php

namespace App\Http\Controllers;

use App\Http\Requests\CompletionRequest;
use App\Models\Task;
use App\Support\CompletionService;
use App\Support\CurrentHousehold;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;

class CompletionController extends Controller
{
    /**
     * Mark a task as done today by the signed-in member. Any page may hold the
     * button, so this goes back to it.
     */
    public function store(
        CompletionRequest $request,
        Task $task,
        CurrentHousehold $current,
        CompletionService $completions,
    ): RedirectResponse {
        $member = $current->member() ?? abort(404);

        $completion = $completions->record($task, $member, $request->validated('idempotency_key'));

        Inertia::flash('toast', ['type' => 'success', 'message' => __('completion.recorded', [
            'name' => $completion->task_name,
            'points' => $completion->points === 1
                ? __('task.points_one')
                : __('task.points_other', ['count' => $completion->points]),
        ])]);

        return back(fallback: route('tasks'));
    }
}
