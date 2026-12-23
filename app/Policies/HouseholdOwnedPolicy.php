<?php

namespace App\Policies;

use App\Models\HouseholdOwnedModel;
use App\Models\User;
use Illuminate\Auth\Access\Response;

/**
 * Base policy for household records. Members read and the admin writes. A
 * policy that lets members write overrides the ability and returns `owns()`.
 *
 * The query scope already hides foreign records. This denies them again, as
 * 404, when one arrives another way.
 */
abstract class HouseholdOwnedPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->member !== null;
    }

    public function view(User $user, HouseholdOwnedModel $record): Response
    {
        return $this->owns($user, $record);
    }

    public function create(User $user): bool
    {
        return $this->isAdmin($user);
    }

    public function update(User $user, HouseholdOwnedModel $record): Response
    {
        return $this->administers($user, $record);
    }

    public function delete(User $user, HouseholdOwnedModel $record): Response
    {
        return $this->administers($user, $record);
    }

    protected function isAdmin(User $user): bool
    {
        return $user->member?->isAdmin() ?? false;
    }

    protected function owns(User $user, HouseholdOwnedModel $record): Response
    {
        return $record->household_id === $user->member?->household_id
            ? Response::allow()
            : Response::denyAsNotFound();
    }

    protected function administers(User $user, HouseholdOwnedModel $record): Response
    {
        $owns = $this->owns($user, $record);

        return $owns->allowed() && ! $this->isAdmin($user) ? Response::deny() : $owns;
    }
}
