<?php

namespace App\Listeners;

use App\Actions\AcceptInvitation;
use App\Models\User;
use App\Support\PendingInvitation;
use Illuminate\Auth\Events\Login;
use Illuminate\Auth\Events\Verified;

/**
 * Finish joining for a person who opened an invitation while signed out. They
 * join when they sign in, or when they verify the email of a new account. If
 * they can no longer join, the invitation stays pending and its page says why.
 */
class JoinInvitedHousehold
{
    public function __construct(
        private PendingInvitation $pending,
        private AcceptInvitation $acceptInvitation,
    ) {}

    /**
     * Registering also signs the person in.
     */
    public function handleLogin(Login $event): void
    {
        if ($event->user instanceof User && $event->user->member === null) {
            $this->pending->attachTo($event->user);
            $this->join($event->user);
        }
    }

    public function handleVerified(Verified $event): void
    {
        if ($event->user instanceof User) {
            $this->join($event->user);
        }
    }

    /**
     * Only for an invitation kept on the account, which was open at sign-in.
     */
    private function join(User $user): void
    {
        if ($user->invitation_id === null || ! $user->hasVerifiedEmail()) {
            return;
        }

        $invitation = $this->pending->get($user);

        if ($invitation !== null) {
            $this->acceptInvitation->handle($invitation, $user);
        }
    }
}
