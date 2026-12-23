<?php

namespace App\Policies;

use App\Models\Completion;
use App\Models\HouseholdOwnedModel;
use App\Models\User;
use Illuminate\Auth\Access\Response;

/**
 * Every member records what they did. Nobody approves it. Members remove the
 * records of their own points. The admin records for anyone and removes any.
 */
class CompletionPolicy extends HouseholdOwnedPolicy
{
    public function create(User $user): bool
    {
        return $user->member !== null;
    }

    /**
     * Give the points of a record to somebody else.
     */
    public function createForOthers(User $user): bool
    {
        return $user->member?->isAdmin() ?? false;
    }

    public function delete(User $user, HouseholdOwnedModel $record): Response
    {
        return $record instanceof Completion && $record->member_id === $user->member?->id
            ? $this->owns($user, $record)
            : $this->administers($user, $record);
    }
}
