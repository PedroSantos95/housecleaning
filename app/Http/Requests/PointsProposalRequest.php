<?php

namespace App\Http\Requests;

use App\Models\PointsProposal;
use App\Models\Task;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;

/**
 * Other points for a task. `PointsProposalController` compares them with the
 * current ones, under the lock.
 */
class PointsProposalRequest extends FormRequest
{
    public function authorize(): bool
    {
        return Gate::allows('create', PointsProposal::class);
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'points' => ['bail', 'required', 'integer', 'between:'.Task::MIN_POINTS.','.Task::MAX_POINTS],
            'reason' => ['nullable', 'string', 'max:'.PointsProposal::MAX_REASON_LENGTH],
        ];
    }

    /**
     * @return array{points: int, reason: string|null}
     */
    public function proposal(): array
    {
        $reason = Str::squish($this->validated('reason') ?? '');

        return [
            'points' => (int) $this->validated('points'),
            'reason' => $reason === '' ? null : $reason,
        ];
    }
}
