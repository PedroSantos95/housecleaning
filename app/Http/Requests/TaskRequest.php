<?php

namespace App\Http\Requests;

use App\Enums\TaskFrequency;
use App\Models\Task;
use App\Rules\SingleEmoji;
use Illuminate\Auth\Access\Response;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/**
 * A task, when creating one and when editing it. `TaskController` checks that
 * the name is free, under the lock.
 */
class TaskRequest extends FormRequest
{
    public function authorize(): Response
    {
        $task = $this->route('task');

        return $task instanceof Task
            ? Gate::inspect('update', $task)
            : Gate::inspect('create', Task::class);
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:'.Task::MAX_NAME_LENGTH],
            'emoji' => ['nullable', new SingleEmoji],
            'points' => ['bail', 'required', 'integer', 'between:'.Task::MIN_POINTS.','.Task::MAX_POINTS],
            'interval_days' => ['bail', 'required', 'integer', Rule::enum(TaskFrequency::class)],
        ];
    }

    /**
     * @return array{name: string, emoji: string|null, points: int, interval_days: int}
     */
    public function task(): array
    {
        return [
            'name' => Str::squish($this->validated('name')),
            'emoji' => $this->validated('emoji'),
            'points' => (int) $this->validated('points'),
            'interval_days' => (int) $this->validated('interval_days'),
        ];
    }
}
