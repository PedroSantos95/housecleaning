<?php

namespace App\Actions;

use App\Enums\MemberRole;
use App\Models\Household;
use App\Models\Invitation;
use App\Models\Member;
use App\Models\User;
use App\Support\PendingInvitation;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

class AcceptInvitation
{
    public function __construct(private PendingInvitation $pending) {}

    /**
     * Add the person to the household, or give them the place of a personal
     * invitation, and use the invitation up. Returns false, with nothing
     * changed, when they cannot join.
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
        // link for the same or the last free place, wait and then see this
        // result. The household comes first, as in every change to members.
        $household = Household::query()->lockForUpdate()->find($invitation->household_id);
        $invitation = Invitation::forLinkHolder()->lockForUpdate()->find($invitation->id);

        $user->unsetRelation('member');

        if ($invitation === null || $household === null || $invitation->refusalFor($user) !== null) {
            return false;
        }

        // SQLite has no row locks, so the update checks again.
        $claimed = Invitation::forLinkHolder()
            ->whereKey($invitation->id)
            ->pending()
            ->when($invitation->member_id !== null, fn ($query) => $query->whereIn(
                'member_id',
                $household->activeMembers()->whereNull('user_id')->select('id'),
            ))
            ->update(['accepted_at' => now()]);

        if ($claimed !== 1) {
            return false;
        }

        $user->setRelation('member', $invitation->member_id === null
            ? $this->addMember($household, $user)
            : $this->handOver($household->activeMembers()->findOrFail($invitation->member_id), $user));

        return true;
    }

    private function addMember(Household $household, User $user): Member
    {
        return $household->members()->create([
            'user_id' => $user->id,
            'name' => $household->freeMemberName($user->name),
            'role' => MemberRole::Member,
            'color' => $household->nextColor(),
        ]);
    }

    /**
     * The member keeps its name, colour and records.
     */
    private function handOver(Member $member, User $user): Member
    {
        $member->update(['user_id' => $user->id]);
        Invitation::revokeForPlace($member);

        return $member;
    }
}
