<?php

namespace App\Policies;

use App\Models\HouseholdOwnedModel;
use App\Models\User;
use Illuminate\Auth\Access\Response;

/**
 * Members read the results. Nobody writes them, not even the admin, because
 * a closed month never changes.
 */
class MonthResultPolicy extends HouseholdOwnedPolicy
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
