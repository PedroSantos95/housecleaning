<?php

namespace App\Policies;

use App\Models\HouseholdOwnedModel;
use App\Models\Member;
use App\Models\User;
use Illuminate\Auth\Access\Response;

class MemberPolicy extends HouseholdOwnedPolicy
{
    public function update(User $user, HouseholdOwnedModel $record): Response
    {
        return $record instanceof Member && $record->removed_at !== null
            ? Response::denyAsNotFound()
            : $this->administers($user, $record);
    }

    /**
     * The admin removes anyone but themselves, so the household always keeps
     * an admin.
     */
    public function delete(User $user, HouseholdOwnedModel $record): Response
    {
        $administers = $this->update($user, $record);

        return $administers->allowed() && $record->is($user->member)
            ? Response::deny()
            : $administers;
    }
}
