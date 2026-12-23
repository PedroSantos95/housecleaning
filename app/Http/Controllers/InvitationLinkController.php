<?php

namespace App\Http\Controllers;

use App\Actions\AcceptInvitation;
use App\Enums\InvitationRefusal;
use App\Models\Invitation;
use App\Support\PendingInvitation;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use SensitiveParameter;

/**
 * What a person does with an invitation link they received.
 */
class InvitationLinkController extends Controller
{
    public function __construct(private PendingInvitation $pending) {}

    /**
     * Remember the invitation and move to an address without the token, which
     * keeps the token out of the browser history and later requests.
     */
    public function open(Request $request, #[SensitiveParameter] string $token): RedirectResponse|Response
    {
        $invitation = Invitation::findByToken($token);

        if ($invitation === null) {
            return $this->page(null, InvitationRefusal::Unknown);
        }

        $this->pending->remember($invitation);

        if ($request->user() === null) {
            redirect()->setIntendedUrl(route('invitation.show'));
        }

        return to_route('invitation.show');
    }

    public function show(Request $request): RedirectResponse|Response
    {
        $user = $request->user();
        $invitation = $this->pending->get($user);

        if ($invitation === null) {
            return to_route('home');
        }

        if ($user !== null && ! $user->hasVerifiedEmail()) {
            return to_route('verification.notice');
        }

        return $this->page($invitation, $invitation->refusalFor($user));
    }

    public function accept(Request $request, AcceptInvitation $acceptInvitation): RedirectResponse
    {
        $invitation = $this->pending->get($request->user());

        if ($invitation !== null && ! $acceptInvitation->handle($invitation, $request->user())) {
            // The page works out the reason again and explains it.
            return to_route('invitation.show');
        }

        return to_route('dashboard');
    }

    /**
     * Leave the invitation unused and carry on.
     */
    public function dismiss(Request $request): RedirectResponse
    {
        $this->pending->forget($request->user());

        return to_route('home');
    }

    private function page(?Invitation $invitation, ?InvitationRefusal $refusal): Response
    {
        return Inertia::render('invitation/Show', [
            'householdName' => $refusal === null ? $invitation?->household->name : null,
            'memberName' => $refusal === null ? $invitation?->freePlace()?->name : null,
            'refusal' => $refusal,
        ]);
    }
}
