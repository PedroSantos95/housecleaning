<?php

namespace App\Policies;

use App\Models\HouseholdOwnedModel;
use App\Models\Member;
use App\Models\User;
use Illuminate\Auth\Access\Response;

class MemberPolicy extends HouseholdOwnedPolicy
{
    /**
     * The admin removes anyone but themselves, so the household always keeps
     * an admin.
     */
    public function delete(User $user, HouseholdOwnedModel $record): Response
    {
        if ($record instanceof Member && $record->removed_at !== null) {
            return Response::denyAsNotFound();
        }

        $administers = $this->administers($user, $record);

        return $administers->allowed() && $record->is($user->member)
            ? Response::deny()
            : $administers;
    }
}
