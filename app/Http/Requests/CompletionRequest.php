<?php

namespace App\Http\Requests;

use App\Models\Completion;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;

class CompletionRequest extends FormRequest
{
    public function authorize(): bool
    {
        return Gate::allows('create', Completion::class);
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            // Made by `newIdempotencyKey()`, once for each press of the button.
            'idempotency_key' => ['bail', 'required', 'string', 'between:16,64'],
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
            'done_on.*' => __('completion.day_invalid'),
        ];
    }
}
