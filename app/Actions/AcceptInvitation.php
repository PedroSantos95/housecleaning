<?php

namespace App\Actions;

use App\Enums\MemberRole;
use App\Models\Household;
use App\Models\Invitation;
use App\Models\User;
use App\Support\PendingInvitation;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

class AcceptInvitation
{
    public function __construct(private PendingInvitation $pending) {}

    /**
     * Add the person to the household and use the invitation up. Returns
     * false, with nothing changed, when they cannot join.
     */
    public function handle(Invitation $invitation, User $user): bool
    {
        try {
            $joined = DB::transaction(fn (): bool => $this->join($invitation, $user));
        } catch (UniqueConstraintViolationException) {
            // The same person joined or created a household at the same
            // moment. The rollback leaves the invitation unused.
            $joined = false;
        }

        if ($joined) {
            $this->pending->forget($user);
        }

        return $joined;
    }

    private function join(Invitation $invitation, User $user): bool
    {
        // The locks make a second person with the same link, or with another
        // link for the last free place, wait and then see this result.
        $invitation = Invitation::forLinkHolder()->lockForUpdate()->find($invitation->id);
        $household = $invitation === null
            ? null
            : Household::query()->lockForUpdate()->find($invitation->household_id);

        $user->unsetRelation('member');

        if ($invitation === null || $household === null || $invitation->refusalFor($user) !== null) {
            return false;
        }

        // SQLite has no row locks, so the update checks again.
        $claimed = Invitation::forLinkHolder()
            ->whereKey($invitation->id)
            ->pending()
            ->update(['accepted_at' => now()]);

        if ($claimed !== 1) {
            return false;
        }

        $user->setRelation('member', $household->members()->create([
            'user_id' => $user->id,
            'name' => $user->name,
            'role' => MemberRole::Member,
            'color' => $household->nextColor(),
        ]));

        return true;
    }
}
