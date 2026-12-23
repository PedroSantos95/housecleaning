<?php

namespace App\Policies;

use App\Models\HouseholdOwnedModel;
use App\Models\Member;
use App\Models\User;
use Illuminate\Auth\Access\Response;

class MemberPolicy extends HouseholdOwnedPolicy
{
    /**
     * Change the name, the colour and the emoji. The admin does it for anyone
     * and the others only for themselves.
     */
    public function update(User $user, HouseholdOwnedModel $record): Response
    {
        return match (true) {
            $this->isRemoved($record) => Response::denyAsNotFound(),
            $record->is($user->member) => Response::allow(),
            default => $this->administers($user, $record),
        };
    }

    /**
     * The admin removes anyone but themselves, so the household always keeps
     * an admin.
     */
    public function delete(User $user, HouseholdOwnedModel $record): Response
    {
        return match (true) {
            $this->isRemoved($record) => Response::denyAsNotFound(),
            $record->is($user->member) => Response::deny(),
            default => $this->administers($user, $record),
        };
    }

    private function isRemoved(HouseholdOwnedModel $record): bool
    {
        return $record instanceof Member && $record->removed_at !== null;
    }
}
