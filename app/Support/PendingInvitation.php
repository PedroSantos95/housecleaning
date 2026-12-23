<?php

namespace App\Support;

use App\Models\Invitation;
use App\Models\User;
use Illuminate\Support\Facades\Session;

/**
 * The invitation a person opened and has not accepted yet. The session keeps
 * it while they register or sign in. The account keeps it until the email is
 * verified, which often happens in another browser.
 */
class PendingInvitation
{
    private const string SESSION_KEY = 'invitation_id';

    public function remember(Invitation $invitation): void
    {
        Session::put(self::SESSION_KEY, $invitation->id);
    }

    public function get(?User $user): ?Invitation
    {
        $id = Session::get(self::SESSION_KEY) ?? $user?->invitation_id;

        return $id === null ? null : Invitation::forLinkHolder()->where('id', $id)->first();
    }

    /**
     * Move the invitation from the session to the account that signed in.
     */
    public function attachTo(User $user): void
    {
        if (Session::has(self::SESSION_KEY)) {
            $user->forceFill(['invitation_id' => Session::get(self::SESSION_KEY)])->save();
        }
    }

    public function forget(?User $user): void
    {
        Session::forget(self::SESSION_KEY);

        if ($user?->invitation_id !== null) {
            $user->forceFill(['invitation_id' => null])->save();
        }
    }
}
