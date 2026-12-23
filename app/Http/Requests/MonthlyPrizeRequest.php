<?php

namespace App\Http\Requests;

use App\Models\MonthlyPrize;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;

/**
 * The prize of a month. `MonthlyPrizeController` checks that the month takes
 * one.
 */
class MonthlyPrizeRequest extends FormRequest
{
    public function authorize(): bool
    {
        return Gate::allows('create', MonthlyPrize::class);
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return ['description' => ['required', 'string', 'max:'.MonthlyPrize::MAX_DESCRIPTION_LENGTH]];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return ['description' => Str::lower(__('prize.field'))];
    }

    public function description(): string
    {
        return Str::squish($this->validated('description'));
    }
}
