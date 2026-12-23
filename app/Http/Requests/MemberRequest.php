<?php

namespace App\Http\Requests;

use App\Enums\MemberColor;
use App\Models\Member;
use App\Rules\SingleEmoji;
use Illuminate\Auth\Access\Response;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/**
 * The name of a member, when adding one without an account, and also the
 * colour and the emoji, when editing one. `MemberController` checks that the
 * name and the colour are free, under the lock.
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
        $rules = ['name' => ['required', 'string', 'max:'.Member::MAX_NAME_LENGTH]];

        // A new member gets the first free colour. When editing, what is left
        // out stays as it is.
        return $this->route('member') === null ? $rules : [
            ...$rules,
            'color' => ['bail', 'sometimes', 'required', 'string', Rule::enum(MemberColor::class)],
            'emoji' => ['sometimes', 'nullable', new SingleEmoji],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return ['color' => __('member.color_invalid')];
    }

    public function memberName(): string
    {
        return Str::squish($this->validated('name'));
    }

    /**
     * What to change in a member. An empty emoji removes it.
     *
     * @return array{name: string, color?: MemberColor, emoji?: string|null}
     */
    public function changes(): array
    {
        $changes = ['name' => $this->memberName()];

        if ($this->has('color')) {
            $changes['color'] = MemberColor::from($this->validated('color'));
        }

        if ($this->has('emoji')) {
            $changes['emoji'] = $this->validated('emoji');
        }

        return $changes;
    }
}
