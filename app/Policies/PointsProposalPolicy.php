<?php

namespace App\Policies;

use App\Models\User;

/**
 * Every member proposes and reads the proposals of the household. Only the
 * admin decides, which is the `update` ability.
 */
class PointsProposalPolicy extends HouseholdOwnedPolicy
{
    public function create(User $user): bool
    {
        return $user->member !== null;
    }
}
