<?php

namespace App\Http\Requests;

use App\Enums\TaskFrequency;
use App\Models\Task;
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
    /** One character as a person sees it, which has to be an emoji. */
    private const string ONE_EMOJI = '/^(?=.*[\p{Extended_Pictographic}\x{1F1E6}-\x{1F1FF}\x{20E3}])\X$/su';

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
            'emoji' => ['bail', 'nullable', 'string', 'max:20', 'regex:'.self::ONE_EMOJI],
            'points' => ['bail', 'required', 'integer', 'between:'.Task::MIN_POINTS.','.Task::MAX_POINTS],
            'interval_days' => ['bail', 'required', 'integer', Rule::enum(TaskFrequency::class)],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'emoji.max' => __('task.emoji_invalid'),
            'emoji.regex' => __('task.emoji_invalid'),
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
