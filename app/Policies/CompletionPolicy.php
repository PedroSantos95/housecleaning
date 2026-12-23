<?php

namespace App\Policies;

use App\Models\Completion;
use App\Models\HouseholdOwnedModel;
use App\Models\User;
use Illuminate\Auth\Access\Response;

/**
 * Every member records what was done. Nobody approves it. Members remove the
 * records of their own points, and the admin removes any.
 */
class CompletionPolicy extends HouseholdOwnedPolicy
{
    public function create(User $user): bool
    {
        return $user->member !== null;
    }

    public function delete(User $user, HouseholdOwnedModel $record): Response
    {
        return $record instanceof Completion && $record->member_id === $user->member?->id
            ? $this->owns($user, $record)
            : $this->administers($user, $record);
    }
}
