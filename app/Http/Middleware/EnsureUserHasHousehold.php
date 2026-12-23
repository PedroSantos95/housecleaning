<?php

namespace App\Http\Middleware;

use App\Support\PendingInvitation;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureUserHasHousehold
{
    public function __construct(private PendingInvitation $pending) {}

    /**
     * Send a person without a household to the invitation they opened, or to
     * the welcome screen.
     *
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        if ($request->user()?->member !== null) {
            return $next($request);
        }

        return $this->pending->get($request->user()) === null
            ? to_route('household.create')
            : to_route('invitation.show');
    }
}
