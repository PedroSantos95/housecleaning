<?php

namespace App\Http\Requests;

use App\Models\Household;
use Illuminate\Auth\Access\Response;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;

/**
 * The household name, when creating one and when renaming it.
 */
class HouseholdRequest extends FormRequest
{
    public function authorize(): Response
    {
        $household = $this->route('household');

        return $household instanceof Household
            ? Gate::inspect('update', $household)
            : Gate::inspect('create', Household::class);
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:'.Household::MAX_NAME_LENGTH],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return ['name' => __('validation.attributes.household_name')];
    }
}
