<?php

namespace App\Http\Requests;

use App\Models\Member;
use Illuminate\Auth\Access\Response;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;

/**
 * The name of a member, when adding one without an account and when renaming
 * one. `MemberController` checks that the name is free, under the lock.
 */
class MemberRequest extends FormRequest
{
    public function authorize(): Response
    {
        $member = $this->route('member');

        return $member instanceof Member
            ? Gate::inspect('update', $member)
            : Gate::inspect('create', Member::class);
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:'.Member::MAX_NAME_LENGTH],
        ];
    }

    public function memberName(): string
    {
        return Str::squish($this->validated('name'));
    }
}
