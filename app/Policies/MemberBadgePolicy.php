<?php

namespace App\Policies;

use App\Models\HouseholdOwnedModel;
use App\Models\User;
use Illuminate\Auth\Access\Response;

/**
 * Members read everyone's badges. Nobody writes them, not even the admin,
 * because only the work of a member earns one.
 */
class MemberBadgePolicy extends HouseholdOwnedPolicy
{
    public function create(User $user): bool
    {
        return false;
    }

    protected function administers(User $user, HouseholdOwnedModel $record): Response
    {
        $owns = $this->owns($user, $record);

        return $owns->allowed() ? Response::deny() : $owns;
    }
}
