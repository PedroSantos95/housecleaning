<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureUserHasHousehold
{
    /**
     * Send a person without a household to the welcome screen.
     *
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        return $request->user()?->member === null
            ? to_route('household.create')
            : $next($request);
    }
}
