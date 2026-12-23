<?php

namespace App\Http\Requests;

use App\Models\Completion;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class CompletionRequest extends FormRequest
{
    public function authorize(): bool
    {
        return Gate::allows('create', Completion::class)
            && ($this->isForSelf() || Gate::allows('createForOthers', Completion::class));
    }

    /**
     * Whether the person who asks also earns the points. Anything else in
     * `member_id`, even if it is not a member, counts as somebody else.
     */
    private function isForSelf(): bool
    {
        $id = $this->user()?->member?->id;

        return in_array($this->input('member_id'), [null, $id, (string) $id], true);
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            // Made by `newIdempotencyKey()`, once for each press of the button.
            'idempotency_key' => ['bail', 'required', 'string', 'between:16,64'],
            // Who earns the points: the person who asks when missing.
            // `CompletionService` refuses the ones who were removed.
            'member_id' => [
                'bail', 'nullable', 'integer',
                Rule::exists('members', 'id')->where('household_id', $this->user()?->member?->household_id),
            ],
            // Today when missing. `CompletionService` decides which days are open.
            'done_on' => ['bail', 'nullable', 'string', 'date_format:Y-m-d'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'idempotency_key.*' => __('common.error'),
            'member_id.*' => __('completion.member_invalid'),
            'done_on.*' => __('completion.day_invalid'),
        ];
    }
}
