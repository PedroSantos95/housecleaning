<?php

namespace App\Policies;

use App\Models\HouseholdOwnedModel;
use App\Models\User;
use Illuminate\Auth\Access\Response;

/**
 * Only the admin sees and manages invitations.
 */
class InvitationPolicy extends HouseholdOwnedPolicy
{
    public function viewAny(User $user): bool
    {
        return $this->isAdmin($user);
    }

    public function view(User $user, HouseholdOwnedModel $record): Response
    {
        return $this->administers($user, $record);
    }
}
