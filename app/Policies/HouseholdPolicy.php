<?php

namespace App\Policies;

use App\Models\Household;
use App\Models\User;
use Illuminate\Auth\Access\Response;

class HouseholdPolicy
{
    /**
     * A person belongs to one household at most.
     */
    public function create(User $user): bool
    {
        return $user->member === null;
    }

    public function update(User $user, Household $household): Response
    {
        if ($user->member?->household_id !== $household->id) {
            return Response::denyAsNotFound();
        }

        return $user->member->isAdmin() ? Response::allow() : Response::deny();
    }
}
