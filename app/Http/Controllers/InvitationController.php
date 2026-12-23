<?php

namespace App\Http\Controllers;

use App\Models\Invitation;
use App\Models\Member;
use App\Support\CurrentHousehold;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;

/**
 * The admin's side of invitations. `InvitationLinkController` is the side of
 * the person who opens the link.
 */
class InvitationController extends Controller
{
    /**
     * Create an invitation and show its link, this one time.
     */
    public function store(CurrentHousehold $current): RedirectResponse
    {
        Gate::authorize('create', Invitation::class);

        return $this->createFor($current, null);
    }

    /**
     * Create a personal invitation, which hands over the place of a member
     * without an account.
     */
    public function storeForMember(CurrentHousehold $current, Member $member): RedirectResponse
    {
        Gate::authorize('create', Invitation::class);
        Gate::authorize('update', $member);

        if ($member->hasAccount()) {
            Inertia::flash('toast', [
                'type' => 'error',
                'message' => __('invitation.member_has_account', ['name' => $member->name]),
            ]);

            return to_route('household.show');
        }

        return $this->createFor($current, $member);
    }

    private function createFor(CurrentHousehold $current, ?Member $member): RedirectResponse
    {
        $token = Invitation::newToken();

        Invitation::create([
            'created_by_id' => $current->member()?->id,
            'member_id' => $member?->id,
            'token_hash' => Invitation::hashToken($token),
            'expires_at' => now()->addDays(Invitation::VALID_DAYS),
        ]);

        Inertia::flash('invitationUrl', route('invitation.open', $token));
        Inertia::flash('invitationFor', $member?->name);

        return to_route('household.show');
    }

    /**
     * Revoke an invitation, unless someone has just used it.
     */
    public function destroy(Invitation $invitation): RedirectResponse
    {
        Gate::authorize('delete', $invitation);

        $revoked = Invitation::query()
            ->whereKey($invitation->id)
            ->pending()
            ->update(['revoked_at' => now()]);

        Inertia::flash('toast', $revoked === 1
            ? ['type' => 'success', 'message' => __('invitation.revoked')]
            : ['type' => 'error', 'message' => __('invitation.not_pending')]);

        return to_route('household.show');
    }
}
