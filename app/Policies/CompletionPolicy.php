<?php

namespace App\Policies;

use App\Models\User;

/**
 * Every member records what was done. Nobody approves it.
 */
class CompletionPolicy extends HouseholdOwnedPolicy
{
    public function create(User $user): bool
    {
        return $user->member !== null;
    }
}
