<?php

namespace App\Http\Requests\Settings;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

/**
 * The hour of the daily reminder, or null to turn it off.
 */
class ReminderRequest extends FormRequest
{
    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return ['hour' => ['present', 'nullable', 'integer', 'between:0,23']];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return ['hour.*' => __('reminder.hour_invalid')];
    }
}
