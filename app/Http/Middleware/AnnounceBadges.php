<?php

namespace App\Http\Middleware;

use App\Support\Badges;
use App\Support\CurrentHousehold;
use Closure;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;

class AnnounceBadges
{
    public function __construct(private CurrentHousehold $current) {}

    /**
     * Flash the badges the signed-in member earned since the last page. This
     * is the one way to announce them: a badge from a record of their own
     * comes with the page after it, and one from the admin or from a month
     * that closed waits for them. A page that fails keeps the flash for the
     * next one.
     *
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $member = $this->current->member();

        if ($member !== null && $request->isMethod('GET') && ! $request->prefetch()) {
            $celebration = Badges::announce($member);

            if ($celebration !== null) {
                Inertia::flash('badges', $celebration);
            }
        }

        return $next($request);
    }
}
